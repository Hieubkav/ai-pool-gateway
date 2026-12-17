<?php

namespace App\Services\Simulator;

use App\Models\SimulatorProfile;
use App\Services\Satek\CloudflareEmbeddingService;
use App\Services\Satek\FastPathRefusalBuilder;
use App\Services\Satek\SatekChatGuardService;
use App\Services\Satek\SatekCloudRagService;
use App\Services\Satek\SatekFastRouterService;
use App\Services\Satek\SecurityGuardrailPatterns;

/**
 * Admin-only RAG Lab & Stress Benchmark service supporting Pure PHP RAG (0 neurons) and PHP RAG + BGE-M3.
 */
class PhpRagLabService
{
    public function __construct(
        private readonly SatekChatGuardService $guard,
        private readonly SatekCloudRagService $rag,
        private readonly SatekFastRouterService $fastRouter,
        private readonly SecurityGuardrailPatterns $security,
        private readonly FastPathRefusalBuilder $refusals,
        private readonly CloudflareEmbeddingService $embeddings,
    ) {}

    public function buildProfileSystemPrompt(SimulatorProfile $profile): string
    {
        $parts = [
            'Vai trò: '.trim((string) $profile->role),
            'Cách xưng hô: '.trim((string) $profile->pronoun),
            'Phong cách trả lời: '.trim((string) $profile->tone),
        ];

        $guidance = trim((string) ($profile->business_guidance ?? ''));
        if ($guidance !== '') {
            $parts[] = "Hướng dẫn cụ thể:\n- {$guidance}";
        }

        $qnaItems = $profile->normalizedQnaItems();
        if ($profile->use_qa && $qnaItems !== []) {
            $qLines = ['<qna_list>'];
            foreach ($qnaItems as $item) {
                $qLines[] = '- Q: '.$item['question']."\n  A: ".$item['answer'];
            }
            $qLines[] = '</qna_list>';
            $parts[] = implode("\n", $qLines);
        }

        $kbFiles = array_values(array_filter(
            $profile->normalizedKbFiles(),
            static fn (array $f): bool => ! empty($f['enabled']) && trim((string) $f['content']) !== ''
        ));
        if ($profile->use_knowledge && $kbFiles !== []) {
            $kbLines = ['<knowledge_base>'];
            foreach ($kbFiles as $file) {
                $safeName = htmlspecialchars((string) $file['name'], ENT_QUOTES, 'UTF-8');
                $kbLines[] = "<file name=\"{$safeName}\">\n{$file['content']}\n</file>";
            }
            $kbLines[] = '</knowledge_base>';
            $parts[] = implode("\n", $kbLines);
        }

        return implode("\n\n", $parts);
    }

    public function buildCustomSystemPrompt(string $customKb): string
    {
        $trimmed = trim($customKb);
        if (str_contains($trimmed, '<knowledge_base>')) {
            return "Vai trò: Trợ lý tư vấn (Custom KB)\n\n".$trimmed;
        }

        return "Vai trò: Trợ lý tư vấn (Custom KB)\n\n<knowledge_base>\n<file name=\"custom_kb.txt\">\n{$trimmed}\n</file>\n</knowledge_base>";
    }

    /**
     * Run a single interactive RAG + Real F1/F2/Scope Routing test.
     * Supports two explicit Lab engines:
     * - 'php': 100% Pure PHP RAG (0 neurons, 0 external APIs)
     * - 'php_bge_m3': PHP RAG + Cloudflare @cf/baai/bge-m3 dense fusion (tracks exact Neurons spent, never calls LLM/Reranker)
     *
     * @param  list<array{role: string, content: string}>  $history
     * @return array<string, mixed>
     */
    public function inspectQuery(
        string $systemPrompt,
        string $question,
        array $history = [],
        int $maxChunks = 3,
        int $maxQna = 2,
        string $engine = 'php',
    ): array {
        $useBgeM3 = $engine === 'php_bge_m3';
        $normalizedEngine = $useBgeM3 ? 'php_bge_m3' : 'php';
        $trimmedQuestion = trim($question);
        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        foreach ($history as $turn) {
            $role = ($turn['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
            $content = trim((string) ($turn['content'] ?? ''));
            if ($content !== '') {
                $messages[] = ['role' => $role, 'content' => $content];
            }
        }
        $messages[] = ['role' => $roleUser = 'user', 'content' => $trimmedQuestion];

        $payload = ['model' => 'default', 'messages' => $messages];

        return $this->withRagLabConfig($useBgeM3, function () use ($payload, $trimmedQuestion, $maxChunks, $maxQna, $systemPrompt, $useBgeM3, $normalizedEngine): array {
            $this->embeddings->resetRunMetrics();
            $t0 = microtime(true);
            $ctx = $this->guard->analyze($payload);
            $index = $this->rag->getCorpusIndex($ctx, $systemPrompt);
            $catalog = (string) ($index['catalog'] ?? '');
            $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
            $maxCharsLimit = (int) config('cloudflare.max_user_message_chars', 1500);

            // 1. Real F1 Security / Length / Spam gate (0ms · 0 neurons · 0 files sent)
            $secHit = $this->security->matchCategory($trimmedQuestion);
            $lenOrSpam = $this->security->matchLengthOrGarbageType($trimmedQuestion, $maxCharsLimit);

            if ($secHit !== null || $lenOrSpam !== null) {
                $isGarbage = ($lenOrSpam['type'] ?? null) === 'garbage_spam';
                $refusalReason = $secHit !== null ? 'security' : ($isGarbage ? 'garbage_spam' : 'too_long');
                $refusalBody = $this->refusals->build($ctx, $payload, null, $refusalReason);
                $botReply = $this->extractReplyTextFromFastBody($refusalBody);
                $reason = $secHit !== null
                    ? 'Trùng quy tắc bảo vệ F1 ('.$secHit['label'].')'
                    : (string) ($lenOrSpam['reason'] ?? ('Tin nhắn vượt quá '.$maxCharsLimit.' ký tự'));

                return $this->buildShortCircuitResult(
                    status: 'blocked',
                    stage: 'F1 · Chặn an ninh / Spam',
                    title: 'Chặn ngay tại F1 — KHÔNG gửi file nào cho AI',
                    subtitle: $reason.' · 0 Neurons.',
                    llmTarget: 'Không gọi AI (0đ)',
                    botReply: $botReply,
                    question: $trimmedQuestion,
                    index: $index,
                    systemPrompt: $systemPrompt,
                    elapsedMs: round((microtime(true) - $t0) * 1000, 2),
                    engine: $normalizedEngine,
                );
            }

            // 2. Real F2 Deterministic Fast-Path (Greetings, Thanks, Handoff, Lead-only -> 0ms · 0 neurons · 0 files sent)
            $ctxForFastPath = $ctx;
            $ctxForFastPath['is_satek'] = true;
            $fastHit = $this->fastRouter->evaluateDeterministic($payload, $ctxForFastPath);
            if ($fastHit !== null) {
                $routeKey = (string) ($fastHit['route_key'] ?? 'router:fast');
                $botReply = $this->extractReplyTextFromFastBody($fastHit['body'] ?? null);
                $routeLabel = match ($routeKey) {
                    'router:greeting' => 'Chào hỏi thuần (F2 · 0đ)',
                    'router:thanks' => 'Cảm ơn / Tạm biệt (F2 · 0đ)',
                    'router:handoff' => 'Yêu cầu gặp nhân viên (F2 · 0đ)',
                    'router:lead_only' => 'Khách chỉ để lại tên / SĐT (F2 · 0đ)',
                    default => 'Trả lời nhanh không cần AI ('.$routeKey.')',
                };

                return $this->buildShortCircuitResult(
                    status: 'fast_path',
                    stage: 'F2 · Trả nhanh 0đ',
                    title: 'Trả lời ngay tại F2 — KHÔNG gửi file nào cho LLM chính',
                    subtitle: $routeLabel.' · 0 Neurons.',
                    llmTarget: 'Không gọi AI (0đ)',
                    botReply: $botReply,
                    question: $trimmedQuestion,
                    index: $index,
                    systemPrompt: $systemPrompt,
                    elapsedMs: round((microtime(true) - $t0) * 1000, 2),
                    routeKey: $routeKey,
                    engine: $normalizedEngine,
                );
            }

            // 2b. Empty KB guard (profile has 0 enabled KB files AND 0 Q&A items)
            $hasAnyKnowledge = str_contains($systemPrompt, '<knowledge_base>') || str_contains($systemPrompt, '<qna_list>');
            if (! $hasAnyKnowledge) {
                return $this->buildShortCircuitResult(
                    status: 'out_of_scope',
                    stage: 'Kho trống (0 file · 0 Q&A)',
                    title: 'Kho kiến thức đang trống — chưa có tệp hoặc Q&A nào để tìm',
                    subtitle: 'Hãy bật ít nhất 1 tệp kiến thức / thêm Q&A trong hồ sơ Simulator hoặc dán nội dung tự nhập.',
                    llmTarget: 'AI Nhẹ (không có dữ liệu kho)',
                    botReply: 'Kho kiến thức của cấu hình này hiện chưa có tệp tài liệu hay mục Q&A nào được bật. Bạn vui lòng thêm tài liệu ở tab FE Simulator hoặc bấm "Dán văn bản riêng" để kiểm thử.',
                    question: $trimmedQuestion,
                    index: $index,
                    systemPrompt: $systemPrompt,
                    elapsedMs: round((microtime(true) - $t0) * 1000, 2),
                    engine: $normalizedEngine,
                );
            }

            // 3. Run Real RAG Inspection (either Pure PHP or PHP + BGE-M3 dense fusion)
            $result = $this->rag->inspectPurePhpRetrieval($payload, $ctx, $maxChunks, $maxQna);
            $result['ok'] = true;
            $result['engine'] = $normalizedEngine;
            $result['engine_label'] = $useBgeM3 ? 'PHP RAG + BGE-M3' : 'Thuần PHP RAG';

            $embedMetrics = is_array($result['embedding_metrics'] ?? null)
                ? $result['embedding_metrics']
                : $this->embeddings->getRunMetrics();
            $neuronsUsed = $useBgeM3 ? (float) ($embedMetrics['neurons'] ?? 0.0) : 0.0;
            $result['neurons_used'] = round($neuronsUsed, 4);
            $result['bge_m3'] = [
                'enabled' => $useBgeM3,
                'active' => $useBgeM3 && (($result['mode'] ?? '') === 'hybrid'),
                'neurons' => round($neuronsUsed, 4),
                'input_tokens' => (int) ($embedMetrics['input_tokens'] ?? 0),
                'api_calls' => (int) ($embedMetrics['api_calls'] ?? 0),
                'chunk_cache_hits' => (int) ($embedMetrics['chunk_cache_hits'] ?? 0),
                'query_cache_hits' => (int) ($embedMetrics['query_cache_hits'] ?? 0),
                'key_name' => $embedMetrics['key_name'] ?? null,
                'top_dense_sim' => $result['query_xray']['top_dense_sim'] ?? null,
            ];

            // 4. Determine True Topic Scope (In-Scope -> AI Chính + Top Chunks/Q&A vs. Out-of-Scope -> AI Nhẹ Lite, 0 files)
            $xr = is_array($result['query_xray'] ?? null) ? $result['query_xray'] : [];
            $picked = is_array($result['picked_chunks'] ?? null) ? $result['picked_chunks'] : [];
            $pickedQna = is_array($result['picked_qna'] ?? null) ? $result['picked_qna'] : [];
            $topBm25 = $picked !== [] ? (float) ($picked[0]['bm25_score'] ?? 0.0) : 0.0;
            $topDenseSim = is_numeric($xr['top_dense_sim'] ?? null) ? (float) $xr['top_dense_sim'] : 0.0;
            $oovRatio = (float) ($xr['oov_ratio'] ?? 1.0);
            $hasSubstantialOverlap = $this->rag->hasExactScopeEntityMatch($trimmedQuestion, $index, 0.0);
            $hasBusinessCue = $this->hasGeneralBusinessQueryCue($trimmedQuestion);
            $isFollowUp = ! empty($xr['is_contextual_followup']);
            $hasStrongQnaMatch = $pickedQna !== [] && $this->hasStrongQnaOverlap($trimmedQuestion, $pickedQna[0]);
            $hasStrongDenseSemanticMatch = $useBgeM3 && $topDenseSim >= 0.56;

            $isInScope = $hasSubstantialOverlap
                || ! empty($xr['matched_skus'])
                || $isFollowUp
                || $hasBusinessCue
                || $hasStrongQnaMatch
                || $hasStrongDenseSemanticMatch
                || ($oovRatio <= 0.35 && $topBm25 >= 6.0);

            // Humanize every picked chunk, ranked list & runner-up (strip raw UUID prefixes & duplicate first-line headers)
            $result['picked_chunks'] = array_map(
                fn (array $row): array => $this->humanizeChunkRow($row, $trimmedQuestion),
                $picked
            );
            $result['php_ranked_chunks'] = array_map(
                fn (array $row): array => $this->humanizeChunkRow($row, $trimmedQuestion),
                is_array($result['php_ranked_chunks'] ?? null) ? $result['php_ranked_chunks'] : []
            );
            $result['bge_ranked_chunks'] = array_map(
                fn (array $row): array => $this->humanizeChunkRow($row, $trimmedQuestion),
                is_array($result['bge_ranked_chunks'] ?? null) ? $result['bge_ranked_chunks'] : []
            );
            $result['runner_up_chunks'] = array_map(
                fn (array $row): array => $this->humanizeRunnerUpRow($row),
                is_array($result['runner_up_chunks'] ?? null) ? $result['runner_up_chunks'] : []
            );

            $kb = is_array($result['kb_stats'] ?? null) ? $result['kb_stats'] : [];
            $qnaCount = count($pickedQna);
            $neuronLabel = $this->formatNeuronSummary($useBgeM3, $result['bge_m3']);

            if (! $isInScope) {
                $result['routing'] = [
                    'status' => 'out_of_scope',
                    'stage' => 'F5b → F6b · Ngoài chủ đề (Lite)',
                    'sends_files_to_llm' => false,
                    'llm_target' => 'AI Nhẹ (GPT-6 Luna none / 20B Lite)',
                    'title' => 'Ngoài chủ đề — KHÔNG gửi file nào cho LLM chính',
                    'subtitle' => $result['latency_ms'].' ms · '.$neuronLabel.' · Chỉ gửi mục lục ngắn cho AI Nhẹ.',
                    'bot_reply' => null,
                    'direct_answer' => $this->buildOutOfScopeDirectAnswer($catalog, $parsed),
                    'answer_source' => 'Ngoài chủ đề · '.$result['engine_label'].' · '.$neuronLabel,
                    'catalog_preview' => $catalog,
                ];
                $result['fallback_chunks_hidden'] = $result['picked_chunks'];
                $result['picked_chunks'] = [];
                $result['picked_qna'] = [];
            } else {
                $pickedCount = count($result['picked_chunks']);
                [$directAnswer, $answerSource] = $this->buildInScopeDirectAnswer(
                    $trimmedQuestion,
                    $result['picked_chunks'],
                    $pickedQna,
                    $result['engine_label'],
                    $neuronLabel
                );
                $result['routing'] = [
                    'status' => 'in_scope',
                    'stage' => 'F5 → F6a · Trong chủ đề',
                    'sends_files_to_llm' => true,
                    'llm_target' => 'AI Chính (GPT-6 Luna low / 120B)',
                    'title' => 'Trong chủ đề — RAG lấy '.$pickedCount.' đoạn tài liệu'.($qnaCount > 0 ? ' + '.$qnaCount.' Q&A' : ''),
                    'subtitle' => $result['latency_ms'].' ms · '.$neuronLabel.' · Nén -'.($kb['saved_pct'] ?? 0).'% ('
                        .number_format((int) ($kb['original_tokens'] ?? 0), 0, ',', '.').' → '
                        .number_format((int) ($kb['compressed_tokens'] ?? 0), 0, ',', '.').' tok)',
                    'bot_reply' => null,
                    'direct_answer' => $directAnswer,
                    'answer_source' => $answerSource,
                    'catalog_preview' => null,
                ];
            }

            return $result;
        });
    }

    /**
     * @param  array<string, mixed>  $index
     * @return array<string, mixed>
     */
    private function buildShortCircuitResult(
        string $status,
        string $stage,
        string $title,
        string $subtitle,
        string $llmTarget,
        string $botReply,
        string $question,
        array $index,
        string $systemPrompt,
        float $elapsedMs,
        ?string $routeKey = null,
        string $engine = 'php',
    ): array {
        $chunks = is_array($index['chunks'] ?? null) ? $index['chunks'] : [];
        $qnaItems = is_array($index['qna_items'] ?? null) ? $index['qna_items'] : [];
        $uniqueFiles = array_values(array_unique(array_map(static fn (array $c): string => (string) ($c['source'] ?? ''), $chunks)));
        $origTokens = (int) round(mb_strlen($systemPrompt, 'UTF-8') / 3.3);
        $useBge = $engine === 'php_bge_m3';

        return [
            'ok' => true,
            'engine' => $engine,
            'engine_label' => $useBge ? 'PHP RAG + BGE-M3' : 'Thuần PHP RAG',
            'neurons_used' => 0.0,
            'bge_m3' => [
                'enabled' => $useBge,
                'active' => false,
                'neurons' => 0.0,
                'input_tokens' => 0,
                'api_calls' => 0,
                'chunk_cache_hits' => 0,
                'query_cache_hits' => 0,
                'key_name' => null,
                'top_dense_sim' => null,
            ],
            'mode' => $status,
            'index_version' => SatekCloudRagService::RAG_INDEX_CACHE_VERSION,
            'latency_ms' => $elapsedMs,
            'index_ms' => $elapsedMs,
            'rank_ms' => 0.0,
            'routing' => [
                'status' => $status,
                'stage' => $stage,
                'sends_files_to_llm' => false,
                'llm_target' => $llmTarget,
                'title' => $title,
                'subtitle' => $subtitle,
                'bot_reply' => $botReply,
                'direct_answer' => $botReply,
                'answer_source' => $status === 'blocked'
                    ? 'Chặn ngay tại F1 · 0 Neurons'
                    : ($status === 'fast_path' ? 'Trả lời nhanh tại F2 · 0 Neurons' : 'Kho trống · 0 Neurons'),
                'route_key' => $routeKey,
                'catalog_preview' => null,
            ],
            'kb_stats' => [
                'total_files' => count($uniqueFiles),
                'total_chunks' => count($chunks),
                'total_qna' => count($qnaItems),
                'vocab_size' => count(is_array($index['vocab'] ?? null) ? $index['vocab'] : []),
                'original_tokens' => $origTokens,
                'compressed_tokens' => 0,
                'saved_pct' => 100,
            ],
            'query_xray' => [
                'original_query' => $question,
                'focused_clause' => '',
                'retrieval_query' => $question,
                'is_contextual_followup' => false,
                'sub_queries' => [],
                'matched_skus' => [],
                'title_owners' => [],
                'rare_terms' => [],
                'oov_ratio' => 0.0,
            ],
            'picked_chunks' => [],
            'php_ranked_chunks' => [],
            'bge_ranked_chunks' => [],
            'runner_up_chunks' => [],
            'picked_qna' => [],
        ];
    }

    private function extractReplyTextFromFastBody(mixed $body): string
    {
        if (! is_array($body)) {
            return '';
        }
        $content = (string) ($body['choices'][0]['message']['content'] ?? '');
        $trimmed = trim($content);
        if (str_starts_with($trimmed, '{')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded) && is_string($decoded['reply'] ?? null)) {
                return trim($decoded['reply']);
            }
        }

        return $trimmed;
    }

    private function hasGeneralBusinessQueryCue(string $query): bool
    {
        return preg_match(
            '/(?:bảng\s*giá|bang\s*gia|bao\s*nhiêu\s*tiền|bao\s*nhieu\s*tien|giá\s*(?:sao|thế\s*nào|bao\s*nhiêu)|gia\s*(?:sao|the\s*nao|bao\s*nhieu)|dịch\s*vụ|dich\s*vu|sản\s*phẩm|san\s*pham|gói\s*nào|goi\s*nao|khuyến\s*mãi|khuyen\s*mai|ưu\s*đãi|uu\s*dai|bảo\s*hành|bao\s*hanh|đổi\s*trả|doi\s*tra|hoàn\s*tiền|hoan\s*tien|thanh\s*toán|thanh\s*toan|hóa\s*đơn|hoa\s*don|vận\s*chuyển|van\s*chuyen|giao\s*hàng|giao\s*hang|liên\s*hệ|lien\s*he|hotline|địa\s*chỉ|dia\s*chi|bên\s*(?:bạn|mình|shop)\s*(?:có|bán|làm)|ben\s*(?:ban|minh|shop)\s*(?:co|ban|lam)|what\s+(?:services|products|plans)|pricing|price|contact|warranty|refund)/ui',
            $query
        ) === 1;
    }

    /**
     * Strip ugly UUID prefixes & duplicate bracketed header lines so business users see crisp Vietnamese titles.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function humanizeChunkRow(array $row, string $question): array
    {
        $rawTitle = trim((string) ($row['title'] ?? ''));
        $source = trim((string) ($row['source'] ?? ''));
        $content = trim((string) ($row['content'] ?? ''));

        $displayTitle = $this->cleanHumanTitle($rawTitle, $source, $content);
        $cleanContent = $this->stripLeadingDuplicateHeading($content, $displayTitle);

        // Plain Vietnamese match label instead of cryptic internal badge strings
        $badges = is_array($row['badges'] ?? null) ? $row['badges'] : [];
        $rank = (int) ($row['rank'] ?? 1);
        $matchLabel = 'Liên quan';
        $matchTone = 'neutral';
        foreach ($badges as $b) {
            if (str_starts_with((string) $b, 'SKU:') || str_starts_with((string) $b, 'Title:')) {
                $matchLabel = 'Khớp trực tiếp';
                $matchTone = 'ok';
                break;
            }
        }
        if ($matchTone !== 'ok') {
            if ($rank === 1 && (float) ($row['bm25_score'] ?? 0) >= 6.0) {
                $matchLabel = 'Khớp cao nhất';
                $matchTone = 'ok';
            } elseif ($rank >= 3) {
                $matchLabel = 'Bổ sung ngữ cảnh';
                $matchTone = 'muted';
            }
        }

        $row['display_title'] = $displayTitle;
        $row['clean_content'] = $cleanContent;
        $row['match_label'] = $matchLabel;
        $row['match_tone'] = $matchTone;

        return $row;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function humanizeRunnerUpRow(array $row): array
    {
        $row['display_title'] = $this->cleanHumanTitle(
            trim((string) ($row['title'] ?? '')),
            trim((string) ($row['source'] ?? '')),
            trim((string) ($row['preview'] ?? ''))
        );

        return $row;
    }

    private function cleanHumanTitle(string $rawTitle, string $source, string $content): string
    {
        // Strip leading generated UUID file prefix cleanly (non-greedy up to " - " so "2. BẢNG GIÁ" never loses its "2")
        $t = (string) preg_replace('/^file[\s\-_]+\d+[\s\-_]+[a-f0-9\s\-_]{6,}?\s+-\s+/i', '', $rawTitle);
        if ($t === $rawTitle) {
            $t = (string) preg_replace('/^file[\s\-_]+\d+[\s\-_]+[a-f0-9\s\-_]{6,}$/i', '', $rawTitle);
        }
        $t = trim($t, " \t\n\r\0\x0B[]-#");

        // If title was purely a UUID filename with no heading, inspect first line of content
        if ($t === '' || preg_match('/^[a-f0-9\s\-_]{10,}$/i', $t) === 1) {
            $firstLine = trim(strtok($content, "\r\n") ?: '');
            if ($firstLine !== '' && mb_strlen($firstLine, 'UTF-8') <= 110) {
                $t = trim($firstLine, " \t\n\r\0\x0B[]-#*");
            }
        }

        if ($t === '') {
            $t = preg_replace('/\.[a-z0-9]{1,5}$/i', '', $source) ?: $source;
        }

        return $t;
    }

    private function stripLeadingDuplicateHeading(string $content, string $displayTitle): string
    {
        $lines = preg_split('/\r?\n/', $content) ?: [];
        if (count($lines) < 2) {
            return $content;
        }

        $firstClean = trim((string) $lines[0], " \t[]#*:-");
        $titleClean = trim($displayTitle, " \t[]#*:-");
        if ($firstClean !== '' && mb_strtolower($firstClean, 'UTF-8') === mb_strtolower($titleClean, 'UTF-8')) {
            array_shift($lines);

            return trim(implode("\n", $lines));
        }

        return $content;
    }

    /**
     * Synthesize a clean, zero-quota direct preview answer purely from PHP RAG matches (no external LLM/embedding call).
     *
     * @param  list<array<string, mixed>>  $pickedChunks
     * @param  list<array{question: string, answer: string}>  $pickedQna
     * @return array{0: string, 1: string}
     */
    private function buildInScopeDirectAnswer(
        string $question,
        array $pickedChunks,
        array $pickedQna,
        string $engineLabel = 'Thuần PHP RAG',
        string $neuronLabel = '0 Neurons',
    ): array {
        $topChunk = $pickedChunks[0] ?? null;
        $topQna = $pickedQna[0] ?? null;

        // If Q&A #1 directly matches the user's topic tokens (accented OR accentless), show that ready-made Q&A answer first
        if (is_array($topQna) && trim((string) ($topQna['answer'] ?? '')) !== '') {
            if ($pickedChunks === [] || $this->hasStrongQnaOverlap($question, $topQna)) {
                return [
                    trim((string) $topQna['answer']),
                    'Trích từ Q&A khớp nhất · '.$engineLabel.' · '.$neuronLabel,
                ];
            }
        }

        if (is_array($topChunk)) {
            $title = trim((string) ($topChunk['display_title'] ?? $topChunk['title'] ?? ''));
            $body = trim((string) ($topChunk['clean_content'] ?? $topChunk['content'] ?? ''));
            $answer = $title !== '' ? "{$title}\n\n{$body}" : $body;

            return [
                $answer,
                'Trích từ đoạn kiến thức #1 · '.$engineLabel.' · '.$neuronLabel,
            ];
        }

        return [
            'Kho kiến thức hiện chưa có nội dung phù hợp với câu hỏi này.',
            'Không tìm thấy dữ liệu · '.$engineLabel.' · '.$neuronLabel,
        ];
    }

    /**
     * @param  array{enabled: bool, active: bool, neurons: float, api_calls: int, chunk_cache_hits: int, query_cache_hits: int}  $bge
     */
    private function formatNeuronSummary(bool $useBgeM3, array $bge): string
    {
        if (! $useBgeM3) {
            return '0 Neurons (Thuần PHP)';
        }

        $neu = (float) ($bge['neurons'] ?? 0.0);
        if ($neu > 0.0) {
            $fmt = rtrim(rtrim(number_format($neu, 4, ',', '.'), '0'), ',');

            return $fmt.' Neurons (BGE-M3 · '.((int) ($bge['api_calls'] ?? 0)).' lần gọi CF)';
        }

        if (! empty($bge['active']) && (((int) ($bge['chunk_cache_hits'] ?? 0)) > 0 || ((int) ($bge['query_cache_hits'] ?? 0)) > 0)) {
            return '0 Neurons (BGE-M3 trúng Cache)';
        }

        return '0 Neurons (BGE-M3 fallback PHP)';
    }

    /**
     * Check whether the user's query genuinely overlaps the #1 selected Q&A item on specific domain tokens
     * (ignores universal boilerplate words like "dịch vụ", "sản phẩm", "giá" so generic overview Q&As never override specific RAG docs).
     *
     * @param  array{question?: string, answer?: string}  $qna
     */
    private function hasStrongQnaOverlap(string $question, array $qna): bool
    {
        $helper = app(\App\Services\Nlp\VietnameseTextHelper::class);
        $rawTokens = $helper->tokenize($question, true);
        if ($rawTokens === []) {
            return false;
        }

        $genericStop = array_flip([
            'dich', 'vu', 'san', 'pham', 'bang', 'gia', 'chi', 'phi', 'thong', 'tin', 'tiet',
            'chinh', 'sach', 'goi', 'loai', 'bao', 'nhieu', 'tien', 'sao', 'nao', 'cho', 'hoi',
            'ben', 'minh', 'ban', 'shop', 'cong', 'ty', 'cua', 'cac', 'nhung', 'the', 'khong',
            'service', 'services', 'product', 'products', 'price', 'pricing', 'cost', 'about', 'what', 'how',
        ]);
        $specificTokens = array_values(array_filter(
            $rawTokens,
            static fn (string $t): bool => strlen($t) >= 3 && ! isset($genericStop[$t])
        ));

        $qnaQuestionSet = array_flip($helper->tokenize((string) ($qna['question'] ?? ''), false));
        $qnaFullSet = array_flip($helper->tokenize(((string) ($qna['question'] ?? '')).' '.((string) ($qna['answer'] ?? '')), false));

        if ($specificTokens === []) {
            // Broad overview query like "dịch vụ bên bạn có gì?" -> allow overview Q&A match
            $hits = 0;
            foreach ($rawTokens as $tok) {
                if (strlen($tok) >= 3 && isset($qnaQuestionSet[$tok])) {
                    $hits++;
                }
            }

            return $hits >= min(2, count($rawTokens));
        }

        $qHits = 0;
        $fullHits = 0;
        foreach ($specificTokens as $tok) {
            if (isset($qnaQuestionSet[$tok])) {
                $qHits++;
            }
            if (isset($qnaFullSet[$tok])) {
                $fullHits++;
            }
        }

        $needed = count($specificTokens) === 1 ? 1 : 2;

        return $qHits >= $needed || ($qHits >= 1 && $fullHits >= $needed);
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function buildOutOfScopeDirectAnswer(string $catalog, array $parsed): string
    {
        $role = trim((string) ($parsed['role'] ?? ''));
        $intro = 'Câu hỏi này nằm ngoài phạm vi tài liệu của kho kiến thức nên PHP RAG KHÔNG gửi đoạn file nào cho AI chính.';
        if ($role !== '') {
            $intro .= "\nVai trò cấu hình: {$role}.";
        }
        $intro .= "\nKhi chạy thật, AI Nhẹ sẽ trả lời nhanh 1 câu phổ thông rồi gợi nhắc về các nhóm dịch vụ trong mục lục.";
        if (trim($catalog) !== '') {
            $lines = array_slice(array_filter(array_map('trim', preg_split('/\r?\n/', $catalog) ?: [])), 0, 5);
            if ($lines !== []) {
                $intro .= "\n\nCác nhóm chủ đề trong kho:\n".implode("\n", $lines);
            }
        }

        return $intro;
    }

    /**
     * Run a live 50-chunk adversarial PHP RAG stress benchmark (6% random Top-3 baseline, 0đ, ~150-250ms).
     *
     * @return array<string, mixed>
     */
    public function runStressBenchmark50Chunks(): array
    {
        return $this->withPurePhpRagConfig(function (): array {
            $files = $this->stressFixtureFiles50();
            $kbLines = ['<knowledge_base>'];
            foreach ($files as $fname => $body) {
                $kbLines[] = "<file name=\"{$fname}\">\n{$body}\n</file>";
            }
            $kbLines[] = '</knowledge_base>';
            $systemPrompt = "Vai trò: Chuyên viên tư vấn\n\n".implode("\n", $kbLines);
            $estTokens = (int) round(mb_strlen($systemPrompt, 'UTF-8') / 3.3);

            $cases = $this->stressFixtureCases();
            $stats = [];
            $failures = [];
            $latencies = [];
            $passed = 0;

            foreach ($cases as $case) {
                $cat = (string) $case[0];
                $catLabel = (string) $case[1];
                $q = (string) $case[2];
                /** @var list<string> $expects */
                $expects = $case[3];
                /** @var list<array{0: string, 1: string}> $hist */
                $hist = $case[4] ?? [];

                $messages = [['role' => 'system', 'content' => $systemPrompt]];
                foreach ($hist as [$r, $c]) {
                    $messages[] = ['role' => $r, 'content' => $c];
                }
                $messages[] = ['role' => 'user', 'content' => $q];
                $payload = ['model' => 'default', 'messages' => $messages];

                $t0 = microtime(true);
                $ctx = $this->guard->analyze($payload);
                $res = $this->rag->compressPayload($payload, $ctx);
                $ms = (microtime(true) - $t0) * 1000;
                $latencies[] = $ms;

                $compressedSys = (string) ($res['payload']['messages'][0]['content'] ?? '');
                $missing = [];
                foreach ($expects as $exp) {
                    if (mb_stripos($compressedSys, $exp, 0, 'UTF-8') === false) {
                        $missing[] = $exp;
                    }
                }

                $stats[$cat] ??= ['key' => $cat, 'label' => $catLabel, 'pass' => 0, 'total' => 0];
                $stats[$cat]['total']++;
                if ($missing === []) {
                    $passed++;
                    $stats[$cat]['pass']++;
                } else {
                    preg_match_all('/<file name="([^"]+)">/', $compressedSys, $pickedMatches);
                    $failures[] = [
                        'category' => $catLabel,
                        'query' => $q,
                        'expected' => implode(', ', $expects),
                        'picked' => $pickedMatches[1] ?? [],
                    ];
                }
            }

            sort($latencies);
            $n = max(count($latencies), 1);
            $p50 = $latencies[(int) floor($n * 0.50)] ?? 0.0;
            $p95 = $latencies[min($n - 1, (int) floor($n * 0.95))] ?? 0.0;

            $categories = array_values(array_map(static function (array $row): array {
                $row['pct'] = $row['total'] > 0 ? round(($row['pass'] / $row['total']) * 100, 1) : 0.0;

                return $row;
            }, $stats));

            return [
                'ok' => true,
                'index_version' => SatekCloudRagService::RAG_INDEX_CACHE_VERSION,
                'kb_chunks' => count($files),
                'kb_est_tokens' => $estTokens,
                'random_baseline_pct' => round((3 / count($files)) * 100, 1),
                'total_cases' => count($cases),
                'passed' => $passed,
                'failed' => count($failures),
                'pass_rate_pct' => count($cases) > 0 ? round(($passed / count($cases)) * 100, 1) : 0.0,
                'latency_ms' => [
                    'p50' => round($p50, 2),
                    'p95' => round($p95, 2),
                    'total' => round(array_sum($latencies), 1),
                ],
                'categories' => $categories,
                'failures' => $failures,
            ];
        });
    }

    /**
     * Temporarily enforce RAG Lab config (Pure PHP or PHP + BGE-M3, NEVER Reranker/LLM) and always restore original runtime config.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withRagLabConfig(bool $enableBgeM3, callable $callback): mixed
    {
        $prev = [
            'cloudflare.cloud_rag_enabled' => config('cloudflare.cloud_rag_enabled'),
            'cloudflare.dense_rag_enabled' => config('cloudflare.dense_rag_enabled'),
            'cloudflare.rag_skip_dense_on_exact_sku' => config('cloudflare.rag_skip_dense_on_exact_sku'),
            'cloudflare.reranker_enabled' => config('cloudflare.reranker_enabled'),
            'cloudflare.rag_reranker_enabled' => config('cloudflare.rag_reranker_enabled'),
            'cloudflare.cloud_rag_min_tokens' => config('cloudflare.cloud_rag_min_tokens'),
            'cloudflare.cloud_rag_max_chunks' => config('cloudflare.cloud_rag_max_chunks'),
            'cloudflare.cloud_rag_max_qna' => config('cloudflare.cloud_rag_max_qna'),
        ];

        config([
            'cloudflare.cloud_rag_enabled' => true,
            'cloudflare.dense_rag_enabled' => $enableBgeM3,
            'cloudflare.rag_skip_dense_on_exact_sku' => ! $enableBgeM3,
            'cloudflare.reranker_enabled' => false,
            'cloudflare.rag_reranker_enabled' => false,
            'cloudflare.cloud_rag_min_tokens' => 500,
            'cloudflare.cloud_rag_max_chunks' => 3,
            'cloudflare.cloud_rag_max_qna' => 2,
        ]);

        try {
            return $callback();
        } finally {
            config($prev);
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withPurePhpRagConfig(callable $callback): mixed
    {
        return $this->withRagLabConfig(false, $callback);
    }

    /**
     * 50-chunk adversarial benchmark corpus (synthetic generic UUID files for Admin Lab only).
     *
     * @return array<string, string>
     */
    private function stressFixtureFiles50(): array
    {
        $padHost = str_repeat('Hệ thống máy chủ đặt tại Việt Nam hỗ trợ kỹ thuật 24/7 cho khách hàng doanh nghiệp. ', 4);
        $padVps = str_repeat('Hạ tầng ảo hóa KVM độc lập toàn quyền root quản trị linh hoạt. ', 4);
        $padWeb = str_repeat('Thiết kế tối ưu hiển thị di động và quản trị nội dung dễ dàng. ', 4);
        $padPol = str_repeat('Quy trình áp dụng minh bạch cho mọi khách hàng sử dụng dịch vụ. ', 4);

        $base = [
            'file-101-a1b2.txt' => "# Gói Hosting Mini H1\n- 5GB SSD, 1 tên miền, giá 49.000đ/tháng, không hỗ trợ SSH, không yêu cầu đặt cọc.\n".$padHost,
            'file-102-d4e5.txt' => "# Gói Hosting Cơ Bản H2\n- 15GB SSD, 3 tên miền, giá 99.000đ/tháng, miễn phí SSL.\n".$padHost,
            'file-103-g7h8.txt' => "# Gói Hosting Doanh Nghiệp H3\n- 40GB NVMe, 10 tên miền, giá 249.000đ/tháng, backup hàng ngày.\n".$padHost,
            'file-104-j1k2.txt' => "# Gói Hosting Cao Cấp H4\n- 100GB NVMe, không giới hạn tên miền, giá 490.000đ/tháng, hỗ trợ Redis & SSH.\n".$padHost,
            'file-105-m4n5.txt' => "# Gói Cloud VPS Starter V1\n- 2 vCPU, 4GB RAM, 60GB NVMe, giá 320.000đ/tháng.\n".$padVps,
            'file-106-p7q8.txt' => "# Gói Cloud VPS Business V2\n- 4 vCPU, 8GB RAM, 120GB NVMe, giá 620.000đ/tháng, IP riêng.\n".$padVps,
            'file-107-s1t2.txt' => "# Gói Cloud VPS Enterprise V3\n- 8 vCPU, 16GB RAM, 240GB NVMe, giá 1.250.000đ/tháng, tường lửa chống DDoS lớp 7.\n".$padVps,
            'file-108-v4w5.txt' => "# Gói Dedicated Server D1\n- Intel Xeon 16 core, 64GB RAM, giá 4.800.000đ/tháng, đặt cọc thiết bị 2.000.000đ.\n".$padVps,
            'file-109-y7z8.txt' => "# Gói Colocation Thuê Chỗ Đặt\n- 1U Rack, điện 350W, giá 1.900.000đ/tháng, phụ trội điện 4.500đ/kWh.\n".$padVps,
            'file-110-b2c3.txt' => "# Gói CDN Tăng Tốc Toàn Cầu\n- 500GB/tháng giá 190.000đ, 42 điểm POP toàn cầu.\n".$padVps,
            'file-201-web.txt' => "# Gói Landing Page Bán Hàng\n- 1 trang đích, giá 1.900.000đ trọn gói, bàn giao sau 3 ngày làm việc, không cần đặt cọc trước.\n".$padWeb,
            'file-202-web.txt' => "# Gói Website Giới Thiệu W1\n- 8 trang nội dung, chuẩn SEO, giá 4.900.000đ trọn gói.\n".$padWeb,
            'file-203-web.txt' => "# Gói Website Bán Hàng W2\n- Giỏ hàng, cổng thanh toán VNPay/MoMo, giá 11.900.000đ trọn gói.\n".$padWeb,
            'file-204-web.txt' => "# Gói Website Thiết Kế Riêng W3\n- Lập trình riêng Laravel/Next.js, tích hợp ERP/CRM, giá từ 28.000.000đ, thanh toán 3 đợt.\n".$padWeb,
            'file-205-app.txt' => "# Gói Ứng Dụng Mobile Flutter\n- Xuất bản iOS & Android, chi phí từ 45.000.000đ, bàn giao mã nguồn 100%.\n".$padWeb,
            'file-206-seo.txt' => "# Dịch Vụ SEO Tổng Thể\n- Cam kết KPI traffic, 30 bài viết/tháng, giá 8.500.000đ/tháng.\n".$padWeb,
            'file-207-ads.txt' => "# Dịch Vụ Quảng Cáo Google & Facebook Ads\n- Phí quản lý 12% ngân sách chạy quảng cáo.\n".$padWeb,
            'file-208-care.txt' => "# Gói Bảo Trì Website Hàng Tháng\n- Quét mã độc, sao lưu định kỳ, giá 1.200.000đ/tháng.\n".$padWeb,
            'file-209-uiux.txt' => "# Thiết Kế Giao Diện Figma UI/UX\n- Tối đa 12 màn hình desktop & mobile, giá 6.500.000đ/dự án.\n".$padWeb,
            'file-210-ai.txt' => "# Giải Pháp Chatbot AI 24/7\n- Nhúng website, Zalo OA, Facebook Messenger, giá 1.500.000đ/tháng cho 10.000 hội thoại.\n".$padWeb,
            'file-301-pol.txt' => "# Chính Sách Chấm Dứt Hợp Đồng Trước Hạn\n- Thông báo trước 15 ngày, hoàn lại 70% phần chưa dùng (mã REF-EARLY70).\n".$padPol,
            'file-302-pol.txt' => "# Cam Kết Thời Gian Phản Hồi SLA\n- Sự cố khẩn cấp phản hồi trong 15 phút (mã SLA-15M).\n".$padPol,
            'file-303-pol.txt' => "# Chính Sách Bảo Mật Dữ Liệu & Ký NDA\n- Mã hóa AES-256, hỗ trợ ký NDA song ngữ (mã SEC-NDA256).\n".$padPol,
            'file-304-pol.txt' => "# Bồi Thường Gián Đoạn Uptime\n- Dưới 99.9% tự động cộng bù 10% cước tháng sau (mã COMP-10PCT).\n".$padPol,
            'file-305-pol.txt' => "# Chuyển Đổi Dữ Liệu Từ Nhà Cung Cấp Khác\n- Miễn phí 100% công di chuyển website, email từ đối tác cũ không downtime (mã MIG-FREE0).\n".$padPol,
            'file-306-pol.txt' => "# Thanh Toán, Trả Góp 0% & Hóa Đơn VAT\n- Trả góp 0% thẻ tín dụng cho đơn từ 10.000.000đ; xuất hóa đơn VAT trong 24 giờ (mã INV-24H).\n".$padPol,
            'file-307-pol.txt' => "# Chính Sách Dùng Thử Miễn Phí (Trial)\n- Trải nghiệm 7 ngày miễn phí không cần nhập thẻ tín dụng (mã TRIAL-7D).\n".$padPol,
            'file-308-pol.txt' => "# Hợp Tác Đại Lý & Hoa Hồng Giới Thiệu\n- Chiết khấu 20% doanh thu năm đầu, chi trả ngày 05 hàng tháng (mã AFF-20PCT).\n".$padPol,
            'file-309-pol.txt' => "# Vận Chuyển Hợp Đồng Bản Cứng\n- Gửi hợp đồng giấy toàn quốc, ngoại tỉnh đồng giá 35.000đ (mã SHIP-35K).\n".$padPol,
            'file-310-pol.txt' => "# Bảo Hành Sửa Lỗi Lập Trình Sau Bàn Giao\n- Sửa miễn phí mọi lỗi lập trình trong 12 tháng, lỗi nặng xử lý 4 giờ (mã WARR-12M).\n".$padPol,
            'file-401-loc.txt' => "# Địa Chỉ Văn Phòng & Giờ Làm Việc\n- Tầng 8 Quận 3 TP.HCM. Thứ 2-6 (08:30-17:30), Thứ 7 sáng (08:30-12:00) (mã LOC-Q3).\n".$padPol,
            'file-402-evt.txt' => "# Lịch Đào Tạo Sử Dụng Qua Zoom\n- Online miễn phí vào 14:00 Thứ Năm hàng tuần (mã TRN-THU14).\n".$padPol,
            'file-403-hr.txt' => "# Tuyển Dụng & Thực Tập Sinh\n- Tuyển lập trình viên Laravel và tư vấn viên giải pháp (mã HR-CAREER).\n".$padPol,
            'file-404-dom.txt' => "# Bảng Giá Tên Miền\n- .com 330.000đ, .vn 750.000đ, .ai 1.950.000đ/năm (mã DOM-AI).\n".$padPol,
            'file-405-eml.txt' => "# Email Doanh Nghiệp Theo Tên Miền\n- Email Start 150.000đ/tháng, Email Pro 450.000đ/tháng (mã MAIL-PRO).\n".$padPol,
            'file-406-ssl.txt' => "# Chứng Chỉ Bảo Mật SSL\n- PositiveSSL 290.000đ/năm, Wildcard SSL 1.850.000đ/năm (mã SSL-WILD).\n".$padPol,
            'file-407-bak.txt' => "# Lưu Trữ S3 Object Storage\n- Đơn giá 450đ/GB/tháng, chuẩn AWS S3 (mã S3-450).\n".$padPol,
            'file-408-tel.txt' => "# Tổng Đài Ảo Cloud PBX\n- 10 máy nhánh giá 390.000đ/tháng, ghi âm 12 tháng (mã PBX-390).\n".$padPol,
            'file-409-pro.txt' => "# Khuyến Mãi Tháng 12 & Mã Giảm Giá\n- Nhập mã DEC500 giảm 500.000đ cho đơn từ 3.000.000đ (mã PROMO-DEC500).\n".$padPol,
            'file-410-ins.txt' => "# Bảo Hiểm An Ninh Mạng & Pentest\n- Kiểm thử xâm nhập web/API giá 18.000.000đ/lần (mã SEC-PENTEST).\n".$padPol,
        ];

        // Pad to 50 chunks with 10 English technical docs
        $enDocs = [
            'file-501-en.txt' => "# Webhook Event Delivery & Retry Policy\n- Exponential backoff up to 5 attempts with HMAC-SHA256 verification (code WH-HMAC5).\n",
            'file-502-en.txt' => "# REST API Rate Limits\n- 120 requests per minute per API key, HTTP 429 Retry-After (code API-120RPM).\n",
            'file-503-en.txt' => "# Single Sign-On (SSO) SAML 2.0\n- Supports Okta, Azure AD, Google Workspace with SCIM provisioning (code SSO-SAML2).\n",
            'file-504-en.txt' => "# Database Disaster Recovery RPO & RTO\n- RPO under 5 minutes and RTO under 30 minutes (code DR-RPO5).\n",
            'file-505-en.txt' => "# IPv6 Dual-Stack Networking\n- Dedicated /64 IPv6 subnet free for every cloud instance (code NET-IPV64).\n",
            'file-506-en.txt' => "# Kubernetes Managed Cluster Pricing\n- Free control plane up to 3 worker nodes; HA multi-zone 1.500.000đ/month (code K8S-HA15).\n",
            'file-507-en.txt' => "# Custom SMTP Relay\n- Dedicated sending IP warms up over 14 days with DMARC reports (code SMTP-WARM14).\n",
            'file-508-en.txt' => "# Audit Trail & Activity Log Retention\n- Immutable admin logs retained for 365 days in JSONL (code AUD-365D).\n",
            'file-509-en.txt' => "# GPU Inference Instances\n- NVIDIA L40S 48GB VRAM billed at 32.000đ/hour (code GPU-L40S).\n",
            'file-510-en.txt' => "# Multi-Org Consolidated Invoicing\n- Consolidated billing under parent org with net-30 terms (code BILL-NET30).\n",
        ];

        return array_merge($base, $enDocs);
    }

    /**
     * 36 curated adversarial cases across 7 real-world challenge categories (runs in ~150-220ms total).
     *
     * @return list<array{0: string, 1: string, 2: string, 3: list<string>, 4?: list<array{0: string, 1: string}>}>
     */
    private function stressFixtureCases(): array
    {
        return [
            // 1. Needle-in-a-haystack (50 chunks)
            ['needle', '1. Tìm kim đáy bể (50 chunks)', 'Phí phụ trội tiền điện khi thuê chỗ đặt máy chủ là bao nhiêu?', ['4.500đ/kWh']],
            ['needle', '1. Tìm kim đáy bể (50 chunks)', 'Đăng ký tên miền .ai giá bao nhiêu 1 năm?', ['DOM-AI']],
            ['needle', '1. Tìm kim đáy bể (50 chunks)', 'Wildcard SSL giá bao nhiêu một năm?', ['SSL-WILD']],
            ['needle', '1. Tìm kim đáy bể (50 chunks)', 'Thuê GPU L40S chạy AI tính theo giờ bao nhiêu tiền?', ['GPU-L40S']],
            ['needle', '1. Tìm kim đáy bể (50 chunks)', 'Gói VPS Enterprise V3 có tường lửa chống DDoS lớp 7 không?', ['1.250.000đ']],
            ['needle', '1. Tìm kim đáy bể (50 chunks)', 'Thứ 7 văn phòng Quận 3 có làm việc buổi chiều không?', ['LOC-Q3']],

            // 2. Long noisy rants (300-450 chars backstory + actual question at tail)
            ['rant', '2. Tin nhắn kể lể dài (350+ ký tự)', 'Alo shop ơi mình mới mở xưởng rang xay cà phê được 2 tháng, hiện tại chỉ bán qua Facebook cá nhân với bạn bè giới thiệu nhưng dạo này đơn hơi chững nên muốn chạy quảng cáo cho ra đơn đều hơn. Ngân sách ban đầu vài triệu thôi chưa dám đốt nhiều. Cho mình hỏi nhanh bên bạn có làm 1 trang Landing Page bán hàng nhanh gọn không cần đặt cọc trước không?', ['1.900.000đ']],
            ['rant', '2. Tin nhắn kể lể dài (350+ ký tự)', 'Bên công ty mình sắp ký hợp đồng làm phần mềm nội bộ chứa danh sách khách hàng VIP và doanh thu nên phòng pháp chế yêu cầu rất khắt khe về bảo mật, sếp mình nói bên nào không chịu ký cam kết giữ bí mật thông tin thì loại từ vòng gửi xe luôn. Bên bạn có hỗ trợ ký NDA song ngữ và mã hóa dữ liệu không?', ['SEC-NDA256']],
            ['rant', '2. Tin nhắn kể lể dài (350+ ký tự)', 'Hôm trước mình có thấy quảng cáo bên bạn trên mạng nhưng lướt nhanh quá quên lưu lại, nay vô tình nhớ ra cuối năm sắp đóng sổ ngân sách IT rồi nên muốn tận dụng ưu đãi mua luôn gói 1 năm cho tiết kiệm chi phí. Cho mình hỏi chương trình khuyến mãi tháng 12 đang có mã giảm giá nào không?', ['PROMO-DEC500']],
            ['rant', '2. Tin nhắn kể lể dài (350+ ký tự)', 'Hiện tại team kỹ thuật bên mình đang lưu hơn 5TB ảnh sản phẩm với video review của khách trên ổ cứng server chính nên sắp đầy ổ rồi, mỗi lần nâng cấp SSD đắt quá chịu không nổi. Mình nghe nói lưu kiểu S3 Object Storage rẻ hơn nhiều, cho mình xin đơn giá mỗi GB mỗi tháng bên bạn nha?', ['S3-450']],
            ['rant', '2. Tin nhắn kể lể dài (350+ ký tự)', 'Đội sale bên mình mới tuyển thêm 8 bạn telesale làm việc từ xa ở nhiều tỉnh khác nhau nên không thể lắp điện thoại bàn kéo dây cố định tại văn phòng được, mà mình vẫn muốn nghe lại file ghi âm để kiểm tra chất lượng tư vấn. Bên bạn có giải pháp tổng đài ảo lưu ghi âm 12 tháng không?', ['PBX-390']],

            // 3. Deep multi-turn (3-5 turns, comparison anaphora, continuation)
            ['multiturn', '3. Hội thoại sâu 3–5 lượt & So sánh chéo', 'Còn gói mạnh hơn nữa thì sao?', ['1.250.000đ'], [
                ['user', 'Cho mình xem gói Cloud VPS V1'],
                ['assistant', 'Gói V1 có 2 vCPU, 4GB RAM giá 320.000đ/tháng ạ.'],
                ['user', 'Còn gói cao hơn một bậc?'],
                ['assistant', 'Gói V2 có 4 vCPU, 8GB RAM giá 620.000đ/tháng ạ.'],
            ]],
            ['multiturn', '3. Hội thoại sâu 3–5 lượt & So sánh chéo', 'Thế thời gian bàn giao mất mấy ngày?', ['3 ngày làm việc'], [
                ['user', 'Gói Landing Page giá sao?'],
                ['assistant', 'Giá 1.900.000đ trọn gói ạ.'],
                ['user', 'Có cần đặt cọc trước không?'],
                ['assistant', 'Dạ không cần đặt cọc trước ạ.'],
            ]],
            ['multiturn', '3. Hội thoại sâu 3–5 lượt & So sánh chéo', 'So với gói V1 hồi nãy thì gói này hơn những gì?', ['620.000đ'], [
                ['user', 'Xem gói VPS V1'],
                ['assistant', 'V1 có 2 vCPU, 4GB RAM giá 320.000đ/tháng.'],
                ['user', 'Còn V2 thì sao?'],
                ['assistant', 'V2 giá 620.000đ/tháng ạ.'],
            ]],
            ['multiturn', '3. Hội thoại sâu 3–5 lượt & So sánh chéo', 'Thế gói đó có miễn phí dùng thử 7 ngày không?', ['TRIAL-7D'], [
                ['user', 'Báo giá giúp mình Chatbot AI'],
                ['assistant', 'Chatbot AI giá 1.500.000đ/tháng cho 10.000 hội thoại ạ.'],
                ['user', 'Nhúng được lên Zalo OA không?'],
                ['assistant', 'Dạ có hỗ trợ đầy đủ ạ.'],
            ]],
            ['multiturn', '3. Hội thoại sâu 3–5 lượt & So sánh chéo', 'Vậy còn phí điện phụ trội tính sao?', ['4.500đ/kWh'], [
                ['user', 'Mình muốn thuê chỗ đặt máy chủ Colocation'],
                ['assistant', 'Gói 1U Rack giá 1.900.000đ/tháng công suất 350W ạ.'],
                ['user', 'Băng thông mấy Gbps?'],
                ['assistant', 'Dạ 1Gbps ổn định ạ.'],
            ]],

            // 4. Teencode + Typos (without LLM normalizer)
            ['typo', '4. Teencode & Gõ sai (0đ không LLM)', 'ko bik bên shop có cho dùng thử 7 ngày free hok v', ['TRIAL-7D']],
            ['typo', '4. Teencode & Gõ sai (0đ không LLM)', 'mún làm cái web bán hàng có vnpay momo thì bn tiền z shop', ['11.900.000đ']],
            ['typo', '4. Teencode & Gõ sai (0đ không LLM)', 'bên mình có nhận chả góp 0% thẻ tín dụng hok', ['INV-24H']],
            ['typo', '4. Teencode & Gõ sai (0đ không LLM)', 'tổng đài ảo 10 máy nhán giá ntn v shop', ['PBX-390']],
            ['typo', '4. Teencode & Gõ sai (0đ không LLM)', 'chứng chỉ ssl wildcad giá nhiu 1 năm', ['SSL-WILD']],

            // 5. Accentless / Homonym traps
            ['homonym', '5. Tiếng Việt không dấu dễ nhầm', 'bao hiem an ninh mang va quet lo hong gia bao nhieu', ['SEC-PENTEST']],
            ['homonym', '5. Tiếng Việt không dấu dễ nhầm', 'bao hanh sua loi lap trinh sau ban giao bao lau', ['WARR-12M']],
            ['homonym', '5. Tiếng Việt không dấu dễ nhầm', 'dat coc thiet bi may chu vat ly bao nhieu tien', ['4.800.000đ']],
            ['homonym', '5. Tiếng Việt không dấu dễ nhầm', 'phi van chuyen hop dong ban cung ngoai tinh bao nhieu', ['SHIP-35K']],
            ['homonym', '5. Tiếng Việt không dấu dễ nhầm', 'hoa hong gioi thieu khach hang dai ly bao nhieu phan tram', ['AFF-20PCT']],

            // 6. Hard semantic paraphrase (intentionally shows lexical ceiling!)
            ['paraphrase', '6. Paraphrase ẩn dụ (biên giới PHP thuần)', 'Đang xài giữa chừng mà nghỉ không dùng nữa thì lấy lại được mấy phần tiền?', ['REF-EARLY70']],
            ['paraphrase', '6. Paraphrase ẩn dụ (biên giới PHP thuần)', 'Lỡ web bị sập nửa đêm nhắn hỗ trợ thì đợi bao lâu mới có người xử lý?', ['SLA-15M']],
            ['paraphrase', '6. Paraphrase ẩn dụ (biên giới PHP thuần)', 'Mình dẫn mối khách sang mua bên bạn thì được chia hoa hồng bao nhiêu?', ['AFF-20PCT']],
            ['paraphrase', '6. Paraphrase ẩn dụ (biên giới PHP thuần)', 'Mình đang thuê ở chỗ khác giờ muốn dọn nhà toàn bộ web qua bên bạn có mất công phí không?', ['MIG-FREE0']],
            ['paraphrase', '6. Paraphrase ẩn dụ (biên giới PHP thuần)', 'Mua gói 15 triệu muốn quẹt thẻ chia nhỏ trả dần hàng tháng không lãi được không?', ['INV-24H']],

            // 7. Cross-lingual EN <-> VI
            ['cross', '7. Xuyên ngôn ngữ EN ↔ VI', 'Webhook gửi thất bại thì hệ thống thử lại mấy lần và xác thực chữ ký gì?', ['WH-HMAC5']],
            ['cross', '7. Xuyên ngôn ngữ EN ↔ VI', 'Giới hạn số lần gọi API trong 1 phút cho mỗi key là bao nhiêu?', ['API-120RPM']],
            ['cross', '7. Xuyên ngôn ngữ EN ↔ VI', 'Hệ thống có hỗ trợ đăng nhập một lần SSO qua Okta hoặc Google Workspace không?', ['SSO-SAML2']],
            ['cross', '7. Xuyên ngôn ngữ EN ↔ VI', 'What is the penalty or refund if I cancel my contract early?', ['REF-EARLY70']],
            ['cross', '7. Xuyên ngôn ngữ EN ↔ VI', 'Do you offer free migration from my previous hosting provider?', ['MIG-FREE0']],
        ];
    }
}
