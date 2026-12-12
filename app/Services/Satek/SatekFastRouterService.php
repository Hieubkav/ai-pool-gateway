<?php

namespace App\Services\Satek;

use App\Services\LocalAi\LeadAndSummaryExtractor;
use App\Services\LocalAi\VietnameseTextHelper;

class SatekFastRouterService
{
    /** Bilingual intent archetypes optimized for @cf/baai/bge-reranker-base */
    private const INTENT_DESCRIPTORS = [
        'greeting' => 'Chào hỏi mở đầu cuộc trò chuyện, xin chào shop, alo tư vấn / greeting hello hi start conversation',
        'thanks_bye' => 'Cảm ơn đã hỗ trợ, tạm biệt, kết thúc trò chuyện / thank you thanks goodbye end chat',
        'offtopic_abuse' => 'Hỏi ngoài lề không liên quan sản phẩm dịch vụ, viết code lập trình, làm bài tập toán, làm thơ, chính trị / off-topic write code homework math poem politics unrelated',
        'human_handoff' => 'Khiếu nại tức giận, rất không hài lòng, yêu cầu gặp nhân viên thật hoặc quản lý hỗ trợ trực tiếp / angry complaint dissatisfied escalate to human agent manager',
        'business_inquiry' => 'Hỏi thông tin sản phẩm, bảng giá, gói dịch vụ, mua hàng, chính sách, hướng dẫn hỗ trợ kỹ thuật / product pricing service package inquiry purchase policy support',
    ];

    public function __construct(
        private readonly CloudflareRerankerService $reranker,
        private readonly SatekChatGuardService $guard,
        private readonly SatekCloudRagService $cloudRag,
        private readonly VietnameseTextHelper $text,
        private readonly LeadAndSummaryExtractor $lead,
    ) {}

    /**
     * Evaluate a Satek request via:
     *  - Stage A (0ms PHP, 0 neurons): unmistakable greeting, thanks/bye, or pure lead drop.
     *  - Stage B (1 batched @cf/baai/bge-reranker-base call): simultaneously scores Intent Labels,
     *    KB File Descriptors (for File-Level Pruning), and Tenant Q&A items (for Direct Q&A Exit).
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $ctx
     * @return array{
     *     handled: bool,
     *     route_key: ?string,
     *     body: ?array<string, mixed>,
     *     reason: ?string,
     *     neurons: float,
     *     reranker_key: ?string,
     *     file_scores: array<string, float>,
     *     qna_scores: array<int, float>
     * }
     */
    public function evaluate(array $payload, array $ctx): array
    {
        $pass = [
            'handled' => false,
            'route_key' => null,
            'body' => null,
            'reason' => null,
            'neurons' => 0.0,
            'reranker_key' => null,
            'file_scores' => [],
            'qna_scores' => [],
        ];

        if (! config('cloudflare.fast_router_enabled', true) || ! ($ctx['is_satek'] ?? false)) {
            return $pass;
        }

        if (! empty($ctx['has_media']) || ! empty($ctx['is_prompt_injection'])) {
            return $pass;
        }

        $latest = trim((string) ($ctx['latest_user_message'] ?? ''));
        if ($latest === '') {
            return $pass;
        }

        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $chunks = is_array($parsed['knowledge_chunks'] ?? null) ? $parsed['knowledge_chunks'] : [];
        $qnaItems = is_array($parsed['qna_items'] ?? null) ? $parsed['qna_items'] : [];
        $kbEntities = $this->cloudRag->extractHighIdfEntities($latest, $ctx);
        $hasKbOverlap = $kbEntities !== [] || $this->hasKbVocabularyOverlap($latest, $chunks);
        $hasComplexClause = $this->hasComplexOrCorrectionClause($latest);
        $subQueries = $this->cloudRag->decomposeQuery($latest);
        $isMultiTopic = count($subQueries) >= 2;
        $historyCount = is_array($parsed['history_user_messages'] ?? null)
            ? count($parsed['history_user_messages'])
            : 1;
        $isFollowUp = $historyCount > 1 && $this->isContextDependentFollowUp($latest);

        // Stage A: 0ms Pure-PHP Fast-Path (0 Neurons, 0 LLM tokens)
        if (! $hasComplexClause && ! $isMultiTopic && $kbEntities === []) {
            $stageA = $this->tryDeterministicFastPath($latest, $ctx, $payload);
            if ($stageA !== null) {
                return array_merge($pass, $stageA);
            }
        }

        if (! $this->reranker->isEnabled()) {
            return $pass;
        }

        // Stage B: Unified 1-Call Batch Gatekeeper (Intents + File Descriptors + Q&A Questions)
        $hasHandoffCue = $this->hasComplaintOrHandoffCue($latest);
        $hasClearBusinessCue = $this->hasClearBusinessInquiryCue($latest) || $hasKbOverlap;

        // Skip Intent Rerank on obvious business queries unless a complaint/handoff cue is present (saves +150ms!)
        // Allow commas inside angry complaint/handoff sentences so "Dịch vụ tệ, cho gặp quản lý" still routes fast
        $canFastRouteIntent = mb_strlen($latest, 'UTF-8') <= 140
            && ! $hasComplexClause
            && (! $isMultiTopic || $hasHandoffCue)
            && ! $isFollowUp
            && (! $hasClearBusinessCue || $hasHandoffCue);

        $canFastRouteQna = (bool) config('cloudflare.fast_router_qna_direct_enabled', true)
            && mb_strlen($latest, 'UTF-8') <= 180
            && ! $hasComplexClause
            && ! $isMultiTopic
            && ! $isFollowUp;

        $fileDescriptors = $this->buildFileDescriptors($chunks, $latest);
        $qnaCandidates = $this->selectBatchQnaCandidates($qnaItems, $latest, (string) ($ctx['language'] ?? 'vi'));

        $baseMaxFiles = max(2, (int) config('cloudflare.rag_file_pruning_max_files', 3));
        $pruneTriggerFiles = $isMultiTopic ? ($baseMaxFiles + 1) : $baseMaxFiles;
        $wantFileBatch = (bool) config('cloudflare.rag_file_pruning_enabled', true)
            && count($fileDescriptors) > $pruneTriggerFiles;
        $wantQnaBatch = $qnaCandidates !== [];

        if (! $canFastRouteIntent && ! $wantFileBatch && ! $wantQnaBatch) {
            return $pass;
        }

        $batchContexts = [];
        $slots = [];

        if ($canFastRouteIntent) {
            foreach (self::INTENT_DESCRIPTORS as $intentName => $desc) {
                $slots[] = ['kind' => 'intent', 'key' => $intentName];
                $batchContexts[] = $desc;
            }
        }

        if ($wantFileBatch) {
            foreach ($fileDescriptors as $sourceName => $desc) {
                $slots[] = ['kind' => 'file', 'key' => $sourceName];
                $batchContexts[] = $desc;
            }
        }

        if ($wantQnaBatch) {
            foreach ($qnaCandidates as $qnaIdx => $questionText) {
                $slots[] = ['kind' => 'qna', 'key' => $qnaIdx];
                $batchContexts[] = $questionText;
            }
        }

        if ($batchContexts === []) {
            return $pass;
        }

        $rerank = $this->reranker->rerank($latest, $batchContexts);
        if ($rerank['results'] === []) {
            return $pass;
        }

        $intentScores = [];
        $fileScores = [];
        $qnaScores = [];

        foreach ($rerank['results'] as $row) {
            $slot = $slots[$row['id']] ?? null;
            if (! is_array($slot)) {
                continue;
            }

            match ($slot['kind']) {
                'intent' => $intentScores[(string) $slot['key']] = $row['score'],
                'file' => $fileScores[(string) $slot['key']] = $row['score'],
                'qna' => $qnaScores[(int) $slot['key']] = $row['score'],
                default => null,
            };
        }

        arsort($intentScores);
        arsort($fileScores);
        arsort($qnaScores);

        $pass['neurons'] = $rerank['neurons'];
        $pass['reranker_key'] = $rerank['key_name'];
        $pass['file_scores'] = $fileScores;
        $pass['qna_scores'] = $qnaScores;

        // 1. Direct Q&A Match (router:qna_direct) — highest ROI, 0% hallucination
        if ($canFastRouteQna && $qnaScores !== []) {
            $qnaThreshold = max(0.5, min(1.0, (float) config('cloudflare.fast_router_qna_threshold', 0.88)));
            $qnaMargin = max(0.0, (float) config('cloudflare.fast_router_qna_margin', 0.12));

            $qnaKeys = array_keys($qnaScores);
            $topQnaIdx = $qnaKeys[0];
            $topQnaScore = $qnaScores[$topQnaIdx];
            $secondQnaScore = isset($qnaKeys[1]) ? $qnaScores[$qnaKeys[1]] : 0.0;

            if ($topQnaScore >= $qnaThreshold && (count($qnaScores) === 1 || ($topQnaScore - $secondQnaScore) >= $qnaMargin)) {
                $matchedQna = $qnaItems[$topQnaIdx] ?? null;
                $answer = is_array($matchedQna) ? trim((string) ($matchedQna['answer'] ?? '')) : '';

                if ($answer !== '') {
                    if (! empty($ctx['effective_phone'])) {
                        $answer = $this->guard->stripContactAskCta($answer);
                    }
                    $answer .= $this->buildLeadAckSuffix($ctx);

                    return array_merge($pass, [
                        'handled' => true,
                        'route_key' => 'router:qna_direct',
                        'body' => $this->buildRoutedBody($ctx, $payload, $answer, 'qna_direct', (string) ($matchedQna['question'] ?? $latest), $rerank['neurons']),
                        'reason' => sprintf(
                            '[FastRouter router:qna_direct score=%.3f margin=%.3f · %.4f neurons · 0 LLM tokens]',
                            $topQnaScore,
                            $topQnaScore - $secondQnaScore,
                            $rerank['neurons']
                        ),
                    ]);
                }
            }
        }

        // 2. Semantic Intent Fast-Paths (Strict score + margin vs business_inquiry + 0 KB entity guard)
        if ($canFastRouteIntent && $intentScores !== []) {
            $intentThreshold = max(0.5, min(1.0, (float) config('cloudflare.fast_router_intent_threshold', 0.86)));
            $intentMargin = max(0.05, (float) config('cloudflare.fast_router_intent_margin', 0.25));
            $businessScore = $intentScores['business_inquiry'] ?? 0.0;
            $topFileScore = $fileScores !== [] ? reset($fileScores) : 0.0;
            $topQnaScore = $qnaScores !== [] ? reset($qnaScores) : 0.0;

            $topIntent = array_key_first($intentScores);
            $topIntentScore = $intentScores[$topIntent];
            $marginVsBiz = $topIntentScore - $businessScore;

            // 2a. Semantic Greeting / Thanks
            if (
                config('cloudflare.fast_router_chitchat_enabled', true)
                && in_array($topIntent, ['greeting', 'thanks_bye'], true)
                && mb_strlen($latest, 'UTF-8') <= 65
                && ! str_contains($latest, '?')
                && $kbEntities === []
                && empty($ctx['extracted_name'])
                && empty($ctx['extracted_phone'])
                && $topIntentScore >= $intentThreshold
                && $marginVsBiz >= $intentMargin
            ) {
                $isThanks = $topIntent === 'thanks_bye';
                $routeKey = $isThanks ? 'router:thanks' : 'router:greeting';
                $reply = $isThanks ? $this->buildThanksReply($ctx) : $this->buildGreetingReply($ctx);
                $topic = $isThanks ? 'Cảm ơn / Kết thúc trao đổi' : 'Chào hỏi khách hàng';

                return array_merge($pass, [
                    'handled' => true,
                    'route_key' => $routeKey,
                    'body' => $this->buildRoutedBody($ctx, $payload, $reply, $isThanks ? 'thanks' : 'greeting', $topic, $rerank['neurons']),
                    'reason' => sprintf(
                        '[FastRouter %s score=%.3f vs biz=%.3f · %.4f neurons · 0 LLM tokens]',
                        $routeKey,
                        $topIntentScore,
                        $businessScore,
                        $rerank['neurons']
                    ),
                ]);
            }

            // 2b. Semantic Off-Topic Refusal (requires 0 KB entities + 0 KB vocabulary overlap + no relevant file/Q&A)
            if (
                config('cloudflare.fast_router_offtopic_enabled', true)
                && $topIntent === 'offtopic_abuse'
                && ! $hasKbOverlap
                && $topFileScore < 0.55
                && $topQnaScore < 0.55
                && $topIntentScore >= max($intentThreshold, 0.88)
                && $marginVsBiz >= $intentMargin
            ) {
                $reply = $this->buildOfftopicReply($ctx);

                return array_merge($pass, [
                    'handled' => true,
                    'route_key' => 'router:offtopic',
                    'body' => $this->buildRoutedBody($ctx, $payload, $reply, 'offtopic', 'Từ chối yêu cầu ngoài phạm vi', $rerank['neurons']),
                    'reason' => sprintf(
                        '[FastRouter router:offtopic score=%.3f vs biz=%.3f · %.4f neurons · 0 LLM tokens]',
                        $topIntentScore,
                        $businessScore,
                        $rerank['neurons']
                    ),
                ]);
            }

            // 2c. Angry Complaint / Direct Human Handoff
            if (
                config('cloudflare.fast_router_handoff_enabled', true)
                && $topIntent === 'human_handoff'
                && $topIntentScore >= max($intentThreshold, 0.88)
                && $marginVsBiz >= $intentMargin
            ) {
                $reply = $this->buildHandoffReply($ctx);

                return array_merge($pass, [
                    'handled' => true,
                    'route_key' => 'router:handoff',
                    'body' => $this->buildRoutedBody($ctx, $payload, $reply, 'handoff', 'Chuyển nhân viên hỗ trợ trực tiếp', $rerank['neurons']),
                    'reason' => sprintf(
                        '[FastRouter router:handoff score=%.3f vs biz=%.3f · %.4f neurons · 0 LLM tokens]',
                        $topIntentScore,
                        $businessScore,
                        $rerank['neurons']
                    ),
                ]);
            }
        }

        // Not handled directly -> pass pre-computed file_scores & qna_scores straight into CloudRAG!
        return $pass;
    }

    /**
     * Stage A: 0ms Pure-PHP deterministic fast-path for unambiguous greeting, thanks/bye, or pure lead drop.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     * @return array{handled: bool, route_key: string, body: array<string, mixed>, reason: string}|null
     */
    private function tryDeterministicFastPath(string $latest, array $ctx, array $payload): ?array
    {
        $norm = $this->text->normalizeForSearch($latest);
        if ($norm === '') {
            return null;
        }

        $hasQuestionMark = str_contains($latest, '?');
        $hasExtractedLead = ! empty($ctx['extracted_name']) || ! empty($ctx['extracted_phone']);

        // 1. Pure Greeting (<= 35 chars, no question mark, no extracted lead)
        if (
            config('cloudflare.fast_router_chitchat_enabled', true)
            && ! $hasQuestionMark
            && ! $hasExtractedLead
            && mb_strlen($latest, 'UTF-8') <= 35
            && preg_match('/^(?:xin chao|chao(?:\s+(?:ban|shop|ad|em|anh|chi|moi nguoi|ban nhe))?|hello|hi|hey|alo|ad oi|shop oi|cho hoi)(?:\s+(?:a|nha|nhe|oi|ad|shop|ban))?$/u', $norm)
        ) {
            return [
                'handled' => true,
                'route_key' => 'router:greeting',
                'body' => $this->buildRoutedBody($ctx, $payload, $this->buildGreetingReply($ctx), 'greeting', 'Chào hỏi khách hàng', 0.0),
                'reason' => '[FastRouter router:greeting deterministic 0ms · 0 neurons · 0 LLM tokens]',
            ];
        }

        // 2. Pure Thanks / Goodbye (<= 40 chars, no question mark, no extracted lead)
        if (
            config('cloudflare.fast_router_chitchat_enabled', true)
            && ! $hasQuestionMark
            && ! $hasExtractedLead
            && mb_strlen($latest, 'UTF-8') <= 40
            && preg_match('/^(?:ok\s+)?(?:cam on|thank(?:s| you)?|tam biet|bye(?:\s+bye)?)(?:\s+(?:ban|shop|ad|em|anh|chi|rat|nhieu|lam|so|much|a|lot|very|nha|nhe|oi)){0,4}$/u', $norm)
        ) {
            return [
                'handled' => true,
                'route_key' => 'router:thanks',
                'body' => $this->buildRoutedBody($ctx, $payload, $this->buildThanksReply($ctx), 'thanks', 'Cảm ơn / Kết thúc trao đổi', 0.0),
                'reason' => '[FastRouter router:thanks deterministic 0ms · 0 neurons · 0 LLM tokens]',
            ];
        }

        // 3. Pure Lead-Only Drop (customer sent only name and/or phone with no product question)
        if (
            config('cloudflare.fast_router_lead_only_enabled', true)
            && $hasExtractedLead
            && ! $hasQuestionMark
            && mb_strlen($latest, 'UTF-8') <= 70
            && ! preg_match('/\b(?:gia|bao nhieu|goi|dich vu|san pham|tu van|mua|dang ky|thue|web|website|vps|hosting|domain|ten mien|email|ssl|bao hanh|ho tro|loi|khieu nai|price|cost|service|package|buy|support)\b/u', $norm)
        ) {
            return [
                'handled' => true,
                'route_key' => 'router:lead',
                'body' => $this->buildRoutedBody($ctx, $payload, $this->buildLeadOnlyReply($ctx), 'lead', 'Ghi nhận thông tin liên hệ', 0.0),
                'reason' => '[FastRouter router:lead deterministic 0ms · 0 neurons · 0 LLM tokens]',
            ];
        }

        return null;
    }

    /**
     * Build concise per-file descriptors (name + section headings + short preview) for batch reranking.
     * Pre-narrows via 0ms BM25 when a tenant has more files than `fast_router_max_batch_files`.
     *
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     * @return array<string, string> Map of [exact source name => concise descriptor]
     */
    private function buildFileDescriptors(array $chunks, string $query): array
    {
        if ($chunks === []) {
            return [];
        }

        $grouped = [];
        foreach ($chunks as $chunk) {
            $source = trim((string) ($chunk['source'] ?? ''));
            if ($source === '' || in_array($source, ['System Prompt', 'Kho kiến thức', 'Kiến thức mặc định'], true)) {
                continue;
            }
            $grouped[$source] ??= ['titles' => [], 'preview' => ''];
            $title = trim((string) ($chunk['title'] ?? ''));
            if ($title !== '' && $title !== $source && ! in_array($title, $grouped[$source]['titles'], true)) {
                $grouped[$source]['titles'][] = $title;
            }
            if ($grouped[$source]['preview'] === '' && trim((string) ($chunk['content'] ?? '')) !== '') {
                $grouped[$source]['preview'] = mb_substr(
                    trim(preg_replace('/\s+/u', ' ', (string) $chunk['content']) ?? (string) $chunk['content']),
                    0,
                    120,
                    'UTF-8'
                );
            }
        }

        if ($grouped === []) {
            return [];
        }

        $descriptors = [];
        foreach ($grouped as $source => $meta) {
            $cleanStem = trim(preg_replace('/[_-]+/u', ' ', pathinfo($source, PATHINFO_FILENAME) ?: $source) ?? $source);
            $titlesText = $meta['titles'] !== [] ? implode('; ', array_slice($meta['titles'], 0, 6)) : '';
            $line = "File: {$cleanStem}";
            if ($titlesText !== '') {
                $line .= " — {$titlesText}";
            }
            if ($meta['preview'] !== '') {
                $line .= ". {$meta['preview']}";
            }
            $descriptors[$source] = mb_substr($line, 0, 320, 'UTF-8');
        }

        $maxFiles = max(5, (int) config('cloudflare.fast_router_max_batch_files', 25));
        if (count($descriptors) <= $maxFiles) {
            return $descriptors;
        }

        // Pre-narrow huge file catalogs (> maxFiles) using 0ms BM25
        $scored = [];
        foreach ($descriptors as $source => $desc) {
            $scored[] = [
                'source' => $source,
                'desc' => $desc,
                'score' => $this->text->scoreDocument($query, $desc, $source),
            ];
        }
        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $narrowed = [];
        foreach (array_slice($scored, 0, $maxFiles) as $row) {
            $narrowed[$row['source']] = $row['desc'];
        }

        return $narrowed;
    }

    /**
     * Select up to `fast_router_max_batch_qna` Q&A questions matching the user's language for 1-call batch scoring.
     *
     * @param  list<array{question: string, answer: string}>  $qnaItems
     * @return array<int, string> Map of [original qna index => question text]
     */
    private function selectBatchQnaCandidates(array $qnaItems, string $query, string $expectedLang = 'vi'): array
    {
        if ($qnaItems === []) {
            return [];
        }

        $eligible = [];
        foreach ($qnaItems as $idx => $item) {
            $q = trim((string) ($item['question'] ?? ''));
            $a = trim((string) ($item['answer'] ?? ''));
            if ($q === '' || $a === '') {
                continue;
            }
            // Never short-circuit a Vietnamese Q&A answer to an English customer (or vice versa)
            if ($this->guard->detectLanguage($a) !== $expectedLang) {
                continue;
            }
            $eligible[$idx] = [
                'question' => mb_substr($q, 0, 260, 'UTF-8'),
                'answer' => $a,
            ];
        }

        if ($eligible === []) {
            return [];
        }

        $maxQna = max(3, (int) config('cloudflare.fast_router_max_batch_qna', 18));
        if (count($eligible) <= $maxQna) {
            return array_map(static fn (array $row): string => $row['question'], $eligible);
        }

        $scored = [];
        foreach ($eligible as $idx => $row) {
            $scored[] = [
                'idx' => $idx,
                'question' => $row['question'],
                'score' => $this->text->scoreDocument($query, $row['answer'], $row['question']),
            ];
        }
        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $top = [];
        foreach (array_slice($scored, 0, $maxQna) as $row) {
            $top[$row['idx']] = $row['question'];
        }

        return $top;
    }

    /**
     * Check whether any substantive query token (>= 3 chars) directly appears in the tenant's KB chunks.
     * Protects small 1-2 chunk KBs where corpus IDF cannot mathematically isolate rare domain terms.
     *
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     */
    private function hasKbVocabularyOverlap(string $query, array $chunks): bool
    {
        if ($chunks === [] || trim($query) === '') {
            return false;
        }

        $queryTokens = array_values(array_filter(
            $this->text->tokenize($query, true),
            static fn (string $t): bool => strlen($t) >= 3 && ! in_array($t, ['ben', 'nha', 'nhe', 'nhieu', 'hay', 'nao', 'mot', 'hai', 'cau', 'bai', 'lam', 'viet', 'giup', 'voi'], true)
        ));

        if ($queryTokens === []) {
            return false;
        }

        $kbTokenSet = [];
        foreach (array_slice($chunks, 0, 20) as $chunk) {
            $blob = ($chunk['title'] ?? '').' '.($chunk['content'] ?? '');
            foreach ($this->text->tokenize($blob, true) as $tok) {
                $kbTokenSet[$tok] = true;
            }
        }

        foreach ($queryTokens as $qTok) {
            if (isset($kbTokenSet[$qTok])) {
                return true;
            }
        }

        return false;
    }

    private function hasClearBusinessInquiryCue(string $text): bool
    {
        $norm = $this->text->normalizeForSearch($text);

        return (bool) preg_match(
            '/\b(?:gia|bang gia|bao gia|chi phi|goi|dich vu|san pham|tu van|mua|dang ky|thue|web|website|vps|hosting|domain|ten mien|email|ssl|bao hanh|ho tro|chinh sach|thanh toan|hoa don|khuyen mai|uu dai|price|pricing|cost|quote|service|services|product|package|plan|build|buy|website|hosting|domain|support)\b/u',
            $norm
        );
    }

    private function hasComplaintOrHandoffCue(string $text): bool
    {
        $norm = $this->text->normalizeForSearch($text);

        return (bool) preg_match(
            '/\b(?:khieu nai|buc minh|tuc gian|qua te|lam an|lua dao|gap nhan vien|gap quan ly|nguoi that|nguoi truc tiep|chuyen nhan vien|hoan tien|that vong|complaint|angry|scam|terrible|human|agent|manager|escalate|refund)\b/u',
            $norm
        );
    }

    private function hasComplexOrCorrectionClause(string $text): bool
    {
        return (bool) preg_match(
            '/(?:\bso\s+sánh\b|\bkhác\s+nhau\b|\bnên\s+chọn\b|\btính\s+giúp\b|\bnhưng\b|\bkhông\s+phải\b|\bnhầm\b|\btại\s+sao\b|\bvì\s+sao\b|\bcompare\b|\bdifference\b|\bwhy\s+did\b|\bnot\s+my\s+name\b)/ui',
            $text
        );
    }

    private function isContextDependentFollowUp(string $text): bool
    {
        return (bool) preg_match(
            '/(?:cái\s+đó|gói\s+(?:đó|này|kia)|thì\s+sao|tiếp\s+đi|nói\s+rõ\s+hơn|như\s+vậy|ở\s+trên|vừa\s+rồi|còn\s+gói\s+(?:rẻ|cao|khác|nào)|\bthat\s+one\b|\bthis\s+one\b|\bwhat\s+about\b)/ui',
            $text
        );
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function buildGreetingReply(array $ctx): string
    {
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $role = (string) ($parsed['role'] ?? 'Trợ lý AI');
        $isEn = ($ctx['language'] ?? 'vi') === 'en';

        if ($isEn) {
            $name = ! empty($ctx['effective_name']) ? ' '.$ctx['effective_name'] : '';

            return "Hello{$name}! I am **{$role}**. How can I help you with our products or services today?";
        }

        $bot = $this->capitalizeUtf8((string) ($parsed['bot_pronoun'] ?? 'mình'));
        $botLow = (string) ($parsed['bot_pronoun'] ?? 'mình');
        $userLow = (string) ($parsed['user_pronoun'] ?? 'bạn');
        $displayUser = ! empty($ctx['effective_name']) ? (string) $ctx['effective_name'] : $userLow;

        return "Chào {$displayUser}! {$bot} là **{$role}**. {$bot} có thể hỗ trợ thông tin, bảng giá hay dịch vụ nào cho {$userLow} hôm nay ạ?";
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function buildThanksReply(array $ctx): string
    {
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $role = (string) ($parsed['role'] ?? 'Trợ lý AI');
        $isEn = ($ctx['language'] ?? 'vi') === 'en';

        if ($isEn) {
            return "You're welcome! If you need any further assistance from **{$role}**, feel free to message anytime.";
        }

        $botLow = (string) ($parsed['bot_pronoun'] ?? 'mình');
        $userLow = (string) ($parsed['user_pronoun'] ?? 'bạn');
        $displayUser = ! empty($ctx['effective_name']) ? (string) $ctx['effective_name'] : $userLow;

        return "Cảm ơn {$displayUser} đã liên hệ! Nếu {$userLow} còn thắc mắc nào khác cần **{$role}** hỗ trợ thêm, cứ nhắn lại cho {$botLow} bất cứ lúc nào nhé ạ.";
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function buildLeadOnlyReply(array $ctx): string
    {
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $isEn = ($ctx['language'] ?? 'vi') === 'en';
        $extractedName = ! empty($ctx['extracted_name']) ? (string) $ctx['extracted_name'] : null;
        $extractedPhone = ! empty($ctx['extracted_phone']) ? (string) $ctx['extracted_phone'] : null;

        if ($isEn) {
            $captured = [];
            if ($extractedName !== null) {
                $captured[] = "your name (**{$extractedName}**)";
            }
            if ($extractedPhone !== null) {
                $captured[] = "phone number (**{$extractedPhone}**)";
            }

            return 'Thank you! I have noted '.implode(' and ', $captured).'. Which product, pricing, or service can I assist you with today?';
        }

        $botLow = (string) ($parsed['bot_pronoun'] ?? 'mình');
        $userLow = (string) ($parsed['user_pronoun'] ?? 'bạn');
        $userCap = $this->capitalizeUtf8($userLow);

        $captured = [];
        if ($extractedName !== null) {
            $captured[] = "tên **{$extractedName}**";
        }
        if ($extractedPhone !== null) {
            $captured[] = "số điện thoại **{$extractedPhone}**";
        }

        return "Dạ {$botLow} đã ghi nhận ".implode(' và ', $captured)." của {$userLow} rồi ạ. {$userCap} đang quan tâm đến sản phẩm, bảng giá hay cần tư vấn dịch vụ nào để {$botLow} hỗ trợ luôn nhé?";
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function buildOfftopicReply(array $ctx): string
    {
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $role = (string) ($parsed['role'] ?? 'Trợ lý AI');
        $isEn = ($ctx['language'] ?? 'vi') === 'en';

        if ($isEn) {
            return "Sorry, as **{$role}**, I can only assist with questions related to our products and services. Please let me know how I can help with our offerings!";
        }

        $bot = $this->capitalizeUtf8((string) ($parsed['bot_pronoun'] ?? 'mình'));
        $botLow = (string) ($parsed['bot_pronoun'] ?? 'mình');
        $userLow = (string) ($parsed['user_pronoun'] ?? 'bạn');
        $userCap = $this->capitalizeUtf8($userLow);

        return "{$bot} xin phép chỉ hỗ trợ các thông tin liên quan đến **{$role}**, sản phẩm và dịch vụ của bên {$botLow} ạ. {$userCap} cần tư vấn nội dung nào có thể nhắn lại để {$botLow} hỗ trợ ngay nhé!";
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function buildHandoffReply(array $ctx): string
    {
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $systemPrompt = (string) ($parsed['system_prompt'] ?? '');
        $contactHint = $this->guard->extractPrimaryContactHint($systemPrompt);
        $hasPhone = ! empty($ctx['effective_phone']);
        $isEn = ($ctx['language'] ?? 'vi') === 'en';

        if ($isEn) {
            $contactPart = $contactHint !== null ? " You may also reach our team directly via {$contactHint}." : '';
            $phonePart = $hasPhone
                ? ' Our specialist has your contact details and will follow up as soon as possible.'
                : ' Please share your **name and phone number** so a specialist can contact you directly right away.';

            return 'We sincerely apologize for the inconvenience and have noted your request to speak with a human specialist.'.$phonePart.$contactPart;
        }

        $botLow = (string) ($parsed['bot_pronoun'] ?? 'mình');
        $userLow = (string) ($parsed['user_pronoun'] ?? 'bạn');
        $userCap = $this->capitalizeUtf8($userLow);
        $contactPart = $contactHint !== null ? " {$userCap} cũng có thể liên hệ trực tiếp qua {$contactHint}." : '';
        $phonePart = $hasPhone
            ? " Nhân viên chuyên trách đã có thông tin liên hệ của {$userLow} và sẽ kết nối hỗ trợ trong thời gian sớm nhất ạ."
            : " {$userCap} vui lòng để lại **họ tên và số điện thoại** để nhân viên chuyên trách liên hệ trực tiếp xử lý giúp mình ngay nhé ạ.";

        return "Dạ {$botLow} rất xin lỗi vì trải nghiệm chưa tốt và đã ghi nhận yêu cầu kết nối nhân viên hỗ trợ trực tiếp.{$phonePart}{$contactPart}";
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function buildLeadAckSuffix(array $ctx): string
    {
        $name = ! empty($ctx['extracted_name']) ? (string) $ctx['extracted_name'] : null;
        $phone = ! empty($ctx['extracted_phone']) ? (string) $ctx['extracted_phone'] : null;
        if ($name === null && $phone === null) {
            return '';
        }

        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $botLow = (string) ($parsed['bot_pronoun'] ?? 'mình');
        $isEn = ($ctx['language'] ?? 'vi') === 'en';

        $parts = [];
        if ($name !== null) {
            $parts[] = $isEn ? "name **{$name}**" : "tên **{$name}**";
        }
        if ($phone !== null) {
            $parts[] = $isEn ? "phone **{$phone}**" : "SĐT **{$phone}**";
        }

        return $isEn
            ? "\n\n*(Noted your ".implode(', ', $parts).'.)*'
            : "\n\n*({$botLow} đã ghi nhận ".implode(', ', $parts).' ạ)*';
    }

    /**
     * Build a schema-compliant OpenAI/Satek completion response for any zero-LLM fast-routed turn.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function buildRoutedBody(
        array $ctx,
        array $payload,
        string $reply,
        string $routeTag,
        string $topic,
        float $neurons,
    ): array {
        $extractedName = ! empty($ctx['extracted_name']) ? (string) $ctx['extracted_name'] : null;
        $extractedPhone = ! empty($ctx['extracted_phone']) ? (string) $ctx['extracted_phone'] : null;

        $summary = $this->lead->buildSummary(
            previousSummary: $ctx['previous_summary'] ?? null,
            knownName: $ctx['known_name'] ?? null,
            knownPhone: $ctx['known_phone'] ?? null,
            extractedName: $extractedName,
            extractedPhone: $extractedPhone,
            latestUserMessage: (string) ($ctx['latest_user_message'] ?? ''),
            replyTopic: $topic,
        );

        $content = $reply;
        if (! empty($ctx['expects_satek_json'])) {
            $props = is_array($payload['response_format'] ?? null)
                ? ($payload['response_format']['json_schema']['schema']['properties'] ?? null)
                : null;

            if (is_array($props) && $props !== []) {
                $structured = [];
                foreach (array_keys($props) as $key) {
                    $structured[(string) $key] = match ((string) $key) {
                        'reply' => $reply,
                        'name' => $extractedName,
                        'phone' => $extractedPhone,
                        'summary' => $summary,
                        default => null,
                    };
                }
                $content = json_encode($structured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
            } else {
                $content = json_encode([
                    'name' => $extractedName,
                    'phone' => $extractedPhone,
                    'summary' => $summary,
                    'reply' => $reply,
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
            }
        }

        return [
            'id' => 'chatcmpl-router-'.$routeTag.'-'.bin2hex(random_bytes(4)),
            'object' => 'chat.completion',
            'created' => time(),
            'model' => (string) ($payload['model'] ?? config('cloudflare.default_model', '@cf/openai/gpt-oss-120b')),
            'choices' => [
                [
                    'index' => 0,
                    'message' => [
                        'role' => 'assistant',
                        'content' => $content,
                    ],
                    'finish_reason' => 'stop',
                ],
            ],
            'usage' => [
                'prompt_tokens' => 0,
                'completion_tokens' => 0,
                'total_tokens' => 0,
                'neurons' => round($neurons, 4),
            ],
        ];
    }

    private function capitalizeUtf8(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return mb_strtoupper(mb_substr($value, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($value, 1, null, 'UTF-8');
    }
}
