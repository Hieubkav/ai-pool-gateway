<?php

namespace App\Services\Satek;

use App\Services\Nlp\SatekPromptParser;
use App\Services\Nlp\VietnameseTextHelper;
use Illuminate\Support\Facades\Cache;

class SatekCloudRagService
{
    private const RRF_K = 60.0;

    public const RAG_INDEX_CACHE_PREFIX = 'satek_cloud_rag';

    public const RAG_INDEX_CACHE_VERSION = 'v20';

    /** @var array<string, array<string, mixed>> Per-request in-memory memo to avoid duplicate Cache::get calls */
    private array $requestIndexMemo = [];

    /** @var array<int, float> Cosine similarity map from the most recent bge-m3 dense fusion run */
    private array $lastDenseSimByIdx = [];

    /** @var array<int, float> Raw BM25 score map from the most recent hybrid retrieval run */
    private array $lastSparseScoresByIdx = [];

    /**
     * Single Source of Truth for universal non-domain Vietnamese/English boilerplate tokens
     * excluded from entity matching, title ownership, and rare-term anchors across all industries.
     *
     * @var list<string>
     */
    private const GENERIC_BOILERPLATE_TOKENS = [
        'dich', 'vu', 'san', 'pham', 'bang', 'gia', 'chi', 'phi', 'tong', 'quan', 'tiet', 'thong', 'tin',
        'chinh', 'sach', 'quy', 'dinh', 'goi', 'loai', 'bao', 'nhieu', 'may', 'tien', 'thang', 'nam',
        'thue', 'mua', 'ban', 'dang', 'ky', 'kem', 'dat', 'tron', 'thap', 'nhat', 're', 'hon', 'khoang', 'moi', 'mot',
        'sao', 'dau', 'nao', 'cho', 'hoi', 'gui', 'xem', 'xac', 'thuc', 'chay', 'lam', 'ben', 'cua', 've',
        'cong', 'ty', 'he', 'thong', 'ho', 'tro', 'can', 'muon', 'tinh', 'theo', 'voi', 'het', 'la', 'co',
        'duoc', 'khong', 'trong', 'ap', 'dung', 'the', 'khi', 'khac', 'them', 'cam', 'on', 'ket', 'chung',
        'nhanh', 'huong', 'dan', 'cau', 'trong', 'su', 'vn', 'com', 'nhom', 'link', 'url', 'trang',
        'what', 'how', 'much', 'your', 'about', 'info', 'detail', 'details', 'service', 'services',
        'product', 'products', 'price', 'pricing', 'cost', 'fee', 'package', 'plan', 'policy',
        'buy', 'rent', 'month', 'year', 'for', 'and', 'the', 'with',
    ];

    private readonly RagPromptRenderer $renderer;

    public function __construct(
        private readonly SatekPromptParser $parser,
        private readonly VietnameseTextHelper $text,
        private readonly CloudflareEmbeddingService $embeddings,
        private readonly CloudflareRerankerService $reranker,
        ?RagPromptRenderer $renderer = null,
    ) {
        $this->renderer = $renderer ?? new RagPromptRenderer;
    }

    /**
     * Compress oversized Satek `<knowledge_base>` and `<qna_list>` blocks via Enterprise Hybrid RAG
     * (File-Level Batch Pruning + Sparse BM25-IDF + Dense @cf/baai/bge-m3 + @cf/baai/bge-reranker-base merged with RRF).
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $gatekeeperHints
     * @return array{
     *     payload: array<string, mixed>,
     *     compressed: bool,
     *     mode: string,
     *     original_tokens: int,
     *     compressed_tokens: int,
     *     selected_chunks: int,
     *     selected_qna: int,
     *     pruned_files: ?string
     * }
     */
    public function compressPayload(array $payload, array $ctx, array $gatekeeperHints = []): array
    {
        $noop = [
            'payload' => $payload,
            'compressed' => false,
            'mode' => 'none',
            'original_tokens' => 0,
            'compressed_tokens' => 0,
            'selected_chunks' => 0,
            'selected_qna' => 0,
            'pruned_files' => null,
            'neurons' => 0.0,
        ];

        if (! config('cloudflare.cloud_rag_enabled', true) || ! ($ctx['is_satek_structured'] ?? false)) {
            return $noop;
        }

        $messages = is_array($payload['messages'] ?? null) ? $payload['messages'] : [];
        $systemIndex = null;
        foreach ($messages as $idx => $message) {
            if (is_array($message) && strtolower((string) ($message['role'] ?? '')) === 'system' && is_string($message['content'] ?? null)) {
                $systemIndex = $idx;
                break;
            }
        }

        if ($systemIndex === null) {
            return $noop;
        }

        $systemPrompt = $messages[$systemIndex]['content'];
        $hasKb = preg_match('/<knowledge_base>.*?<\/knowledge_base>/su', $systemPrompt, $kbMatch) === 1;
        $hasQna = preg_match('/<qna_list>.*?<\/qna_list>/su', $systemPrompt, $qnaMatch) === 1;

        if (! $hasKb && ! $hasQna) {
            return $noop;
        }

        $kbRaw = $hasKb ? $kbMatch[0] : '';
        $qnaRaw = $hasQna ? $qnaMatch[0] : '';
        $combinedChars = mb_strlen($kbRaw, 'UTF-8') + mb_strlen($qnaRaw, 'UTF-8');
        $estimatedBlockTokens = $this->estimateVietnameseTokens($combinedChars);
        $minTokens = max((int) config('cloudflare.cloud_rag_min_tokens', 2800), 500);

        if ($estimatedBlockTokens < $minTokens) {
            return $noop;
        }

        $originalTotalTokens = $this->estimateVietnameseTokens(mb_strlen($systemPrompt, 'UTF-8'));

        // Shared 1h Cached KB Metadata Index (Tier 2: chunks, IDF, vocab, catalog, Q&A stats)
        $index = $this->getCorpusIndex($ctx, $systemPrompt);

        $query = $this->buildRetrievalQuery($ctx, $index);
        $latestUserOnly = trim((string) ($ctx['normalized_user_message'] ?? $ctx['latest_user_message'] ?? ''));
        $maxQna = max((int) config('cloudflare.cloud_rag_max_qna', 2), 1);
        $maxChunks = max((int) config('cloudflare.cloud_rag_max_chunks', 3), 1);
        $baseMaxChars = max((int) config('cloudflare.cloud_rag_max_chars', 2500), 1600);

        // N5: Expand chunk budget cleanly on 3+ distinct sub-topic queries so every topic gets its dedicated chunk
        $primaryForDecompose = $latestUserOnly !== '' ? $latestUserOnly : $query;
        $focusedForDecompose = $this->extractFocusedQuestionClause($primaryForDecompose);
        $subQueryCount = count($this->decomposeQuery($focusedForDecompose !== '' ? $focusedForDecompose : $primaryForDecompose));
        if ($subQueryCount >= 3) {
            $maxChunks = max($maxChunks, 4);
            $baseMaxChars += 750;
        }

        // Adapt context budget when conversation history grows so total real tokens stay lean & well under Groq's 8000 TPM limit
        $historyCount = max(0, count($messages) - 2);
        $maxChars = $historyCount >= 4 ? max(2050, $baseMaxChars - 400) : $baseMaxChars;

        $qnaScoreHints = is_array($gatekeeperHints['qna_scores'] ?? null) ? $gatekeeperHints['qna_scores'] : [];
        $fileScoreHints = is_array($gatekeeperHints['file_scores'] ?? null) ? $gatekeeperHints['file_scores'] : [];

        $selectedQna = $this->selectTopQna(
            $query,
            $index['qna_items'],
            $maxQna,
            $index['qna_idf'],
            $index['qna_vocab'],
            $qnaScoreHints
        );

        $feWantsPromo = $this->feGuidanceMentionsPromo($ctx);

        $this->embeddings->resetRunMetrics();
        [$selectedChunks, $retrievalMode, $prunedFiles, $rerankNeurons] = $this->selectTopChunksHybrid(
            $query,
            $latestUserOnly !== '' ? $latestUserOnly : $query,
            $index,
            $maxChunks,
            $maxChars,
            $fileScoreHints,
            $feWantsPromo
        );
        $embedMetrics = $this->embeddings->getRunMetrics();
        $embedNeurons = (float) ($embedMetrics['neurons'] ?? 0.0);
        $f5Neurons = $rerankNeurons + $embedNeurons;

        $newSystemPrompt = $systemPrompt;

        if ($hasQna) {
            $qnaReplacement = $this->renderQnaSection($selectedQna);
            $newSystemPrompt = preg_replace(
                '/<qna_list>.*?<\/qna_list>/su',
                $this->escapeReplacement($qnaReplacement),
                $newSystemPrompt,
                1
            ) ?? $newSystemPrompt;
        }

        if ($hasKb) {
            $kbReplacement = $this->renderKnowledgeSection($selectedChunks, (string) $index['catalog']);
            $newSystemPrompt = preg_replace(
                '/<knowledge_base>.*?<\/knowledge_base>/su',
                $this->escapeReplacement($kbReplacement),
                $newSystemPrompt,
                1
            ) ?? $newSystemPrompt;
        }

        $messages[$systemIndex]['content'] = $newSystemPrompt;
        $payload['messages'] = $messages;

        $compressedTotalTokens = $this->estimateVietnameseTokens(mb_strlen($newSystemPrompt, 'UTF-8'));

        $contextDebug = $this->buildContextDebugSnapshot(
            $latestUserOnly !== '' ? $latestUserOnly : $query,
            $query,
            $retrievalMode,
            $index,
            $selectedChunks,
            $selectedQna,
            $embedMetrics,
        );

        return [
            'payload' => $payload,
            'compressed' => true,
            'mode' => $retrievalMode,
            'original_tokens' => $originalTotalTokens,
            'compressed_tokens' => $compressedTotalTokens,
            'selected_chunks' => count($selectedChunks),
            'selected_qna' => count($selectedQna),
            'pruned_files' => $prunedFiles,
            'neurons' => round($f5Neurons, 4),
            'context_debug' => $contextDebug,
        ];
    }

    /**
     * Build a shared 1-hour cached KB Metadata Index (Tier 2) keyed by exact KB + Q&A hash
     * so F2/F4/F5 never recompute chunk stats or IDF inside loops (eliminates 201x CPU bomb).
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function getCorpusIndex(array $ctx, ?string $systemPromptOverride = null): array
    {
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $systemPrompt = $systemPromptOverride ?? (string) ($parsed['system_prompt'] ?? '');

        $kbRaw = '';
        if ($systemPrompt !== '' && preg_match('/<knowledge_base>.*?<\/knowledge_base>/su', $systemPrompt, $kbMatch) === 1) {
            $kbRaw = $kbMatch[0];
        }
        $qnaRaw = '';
        if ($systemPrompt !== '' && preg_match('/<qna_list>.*?<\/qna_list>/su', $systemPrompt, $qnaMatch) === 1) {
            $qnaRaw = $qnaMatch[0];
        }

        $fingerprintSource = ($kbRaw !== '' || $qnaRaw !== '')
            ? $kbRaw.'||'.$qnaRaw
            : ($systemPrompt !== '' ? $systemPrompt : json_encode($parsed['knowledge_chunks'] ?? []));
        $cacheKey = self::RAG_INDEX_CACHE_PREFIX.':'.self::RAG_INDEX_CACHE_VERSION.':'.hash('sha256', (string) $fingerprintSource);

        if (isset($this->requestIndexMemo[$cacheKey])) {
            return $this->requestIndexMemo[$cacheKey];
        }

        $cachedRaw = null;
        try {
            $cachedRaw = Cache::get($cacheKey);
        } catch (\Throwable) {
            $cachedRaw = null;
        }

        $index = null;
        if (is_array($cachedRaw)) {
            $index = $cachedRaw;
        } elseif (is_string($cachedRaw) && str_starts_with($cachedRaw, 'gz1:') && function_exists('gzuncompress')) {
            $decoded = base64_decode(substr($cachedRaw, 4), true);
            if ($decoded !== false) {
                $inflated = @gzuncompress($decoded);
                if (is_string($inflated)) {
                    $unpacked = @unserialize($inflated, ['allowed_classes' => false]);
                    if (is_array($unpacked)) {
                        $index = $unpacked;
                    }
                }
            }
        }

        if (! is_array($index)) {
            $effectiveParsed = $parsed !== []
                ? $parsed
                : $this->parser->parse([['role' => 'system', 'content' => $systemPrompt]]);

            $chunks = is_array($effectiveParsed['knowledge_chunks'] ?? null) ? $effectiveParsed['knowledge_chunks'] : [];
            $qnaItems = is_array($effectiveParsed['qna_items'] ?? null) ? $effectiveParsed['qna_items'] : [];
            $stats = $this->text->buildCorpusStats($chunks);

            // Separate IDF stats for Q&A so Q&A-only topics receive true rare-term IDF
            $qnaDocs = array_map(static fn (array $qa): array => [
                'source' => '',
                'title' => $qa['question'],
                'content' => $qa['answer'],
            ], $qnaItems);
            $qnaStats = $this->text->buildCorpusStats($qnaDocs);

            $chunkTokenSets = [];
            $chunkTitleTokenSets = [];
            $chunkCleanTitles = [];
            $chunkDocStats = [];
            $kbVocabSet = [];
            $exactTokenDf = [];
            $exactTitleTokens = [];
            $exactBigrams = [];
            $exactAcronyms = [];

            $indexExactText = static function (string $rawText) use (&$exactTokenDf, &$exactBigrams, &$exactAcronyms): void {
                if (trim($rawText) === '') {
                    return;
                }
                if (preg_match_all('/\b[A-Z][A-Z0-9]{1,7}\b/u', $rawText, $acrMatches)) {
                    foreach ($acrMatches[0] as $acr) {
                        $exactAcronyms[strtolower($acr)] = true;
                    }
                }
                // Preserve technical symbol tokens like C++, C#, F#, .net, .vn, .com.vn
                if (preg_match_all('/(?<![\p{L}\p{N}])(?:[a-z][+#]{1,2}|\.[a-z]{2,6}(?:\.[a-z]{2,4})?)(?![\p{L}\p{N}])/iu', $rawText, $symMatches)) {
                    foreach ($symMatches[0] as $sym) {
                        $exactAcronyms[strtolower($sym)] = true;
                    }
                }
                $lower = mb_strtolower($rawText, 'UTF-8');
                if (preg_match_all('/[\p{L}\p{N}]+/u', $lower, $wordMatches)) {
                    $words = $wordMatches[0];
                    $seenInDoc = [];
                    $count = count($words);
                    for ($i = 0; $i < $count; $i++) {
                        $w = $words[$i];
                        if (mb_strlen($w, 'UTF-8') >= 2 && ! isset($seenInDoc[$w])) {
                            $seenInDoc[$w] = true;
                            $exactTokenDf[$w] = ($exactTokenDf[$w] ?? 0) + 1;
                        }
                        if ($i + 1 < $count) {
                            $next = $words[$i + 1];
                            if (mb_strlen($w, 'UTF-8') >= 2 && mb_strlen($next, 'UTF-8') >= 2) {
                                $exactBigrams[$w.' '.$next] = true;
                            }
                        }
                    }
                }
            };

            foreach ($chunks as $idx => $chunk) {
                $cleanSource = $this->cleanSourceName((string) $chunk['source']);
                $cleanTitle = $chunk['title'] !== '' && $chunk['title'] !== $chunk['source']
                    ? $cleanSource.' - '.$chunk['title']
                    : $cleanSource;
                $chunkCleanTitles[$idx] = $cleanTitle;
                $docStats = $this->text->buildDocumentScoringStats((string) $chunk['content'], $cleanTitle);
                $chunkDocStats[$idx] = $docStats;
                $chunkTitleTokenSets[$idx] = $docStats['title_tf'];
                $chunkTokenSets[$idx] = $docStats['title_tf'] + $docStats['doc_tf'];
                foreach (array_keys($chunkTokenSets[$idx]) as $tok) {
                    $kbVocabSet[$tok] = true;
                }
                $indexExactText($cleanTitle.' '.$chunk['content']);
                if (preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($cleanTitle, 'UTF-8'), $titleMatches)) {
                    foreach ($titleMatches[0] as $tw) {
                        if (mb_strlen($tw, 'UTF-8') >= 3) {
                            $exactTitleTokens[$tw] = true;
                        }
                    }
                }
            }

            foreach ($qnaItems as $qa) {
                $qText = (string) ($qa['question'] ?? '');
                $indexExactText($qText.' '.((string) ($qa['answer'] ?? '')));
                if (preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($qText, 'UTF-8'), $qTitleMatches)) {
                    foreach ($qTitleMatches[0] as $qw) {
                        if (mb_strlen($qw, 'UTF-8') >= 3) {
                            $exactTitleTokens[$qw] = true;
                        }
                    }
                }
            }

            $index = [
                'chunks' => $chunks,
                'qna_items' => $qnaItems,
                'catalog' => $this->buildCatalogIndex($chunks),
                'idf' => $stats['idf'],
                'vocab' => $stats['vocab'],
                'doc_count' => $stats['doc_count'],
                'qna_idf' => $qnaStats['idf'],
                'qna_vocab' => $qnaStats['vocab'],
                'chunk_token_sets' => $chunkTokenSets,
                'chunk_title_token_sets' => $chunkTitleTokenSets,
                'chunk_clean_titles' => $chunkCleanTitles,
                'chunk_doc_stats' => $chunkDocStats,
                'kb_vocab_set' => $kbVocabSet,
                'exact_token_df' => $exactTokenDf,
                'exact_title_tokens' => $exactTitleTokens,
                'exact_bigrams' => $exactBigrams,
                'exact_acronyms' => $exactAcronyms,
                'exact_doc_count' => max(1, count($chunks) + count($qnaItems)),
            ];

            // Compress cached KB index (8-12x smaller) so huge 300+ chunk KBs never exceed MySQL max_allowed_packet
            try {
                if (function_exists('gzcompress')) {
                    $compressed = @gzcompress(serialize($index), 3);
                    Cache::put($cacheKey, is_string($compressed) ? 'gz1:'.base64_encode($compressed) : $index, 3600);
                } else {
                    Cache::put($cacheKey, $index, 3600);
                }
            } catch (\Throwable) {
                // Fail-open: in-memory memo still serves this request safely
            }
        }

        // Prevent unbounded memory growth in long-running test/worker processes
        if (count($this->requestIndexMemo) > 24) {
            $this->requestIndexMemo = [];
        }
        $this->requestIndexMemo[$cacheKey] = $index;

        return $index;
    }

    /**
     * F5b — Build ultra-lean Lite Context (~900 tok, 0 embeddings, 0 heavy KB chunks) for Out-of-Scope / Chitchat turns.
     * Keeps FE Config + compact `<catalog_index>` + recent history + rolling summary so System-1 (20B / Luna fast)
     * responds naturally and gently pivots back to the tenant's configured scope.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $ctx
     * @return array{
     *     payload: array<string, mixed>,
     *     compressed: bool,
     *     mode: string,
     *     original_tokens: int,
     *     compressed_tokens: int,
     *     selected_chunks: int,
     *     selected_qna: int,
     *     pruned_files: ?string
     * }
     */
    public function buildOutOfScopeLitePayload(array $payload, array $ctx): array
    {
        $noop = [
            'payload' => $payload,
            'compressed' => false,
            'mode' => 'lite_oos',
            'original_tokens' => 0,
            'compressed_tokens' => 0,
            'selected_chunks' => 0,
            'selected_qna' => 0,
            'pruned_files' => '0',
            'neurons' => 0.0,
        ];

        $messages = is_array($payload['messages'] ?? null) ? $payload['messages'] : [];
        $systemIndex = null;
        foreach ($messages as $idx => $message) {
            if (is_array($message) && strtolower((string) ($message['role'] ?? '')) === 'system' && is_string($message['content'] ?? null)) {
                $systemIndex = $idx;
                break;
            }
        }

        if ($systemIndex === null) {
            return $noop;
        }

        $systemPrompt = $messages[$systemIndex]['content'];
        $originalTokens = $this->estimateVietnameseTokens(mb_strlen($systemPrompt, 'UTF-8'));
        $index = $this->getCorpusIndex($ctx, $systemPrompt);
        $catalog = (string) ($index['catalog'] ?? '');

        $newSystemPrompt = $systemPrompt;
        // Preserve the static FE Config prefix byte-for-byte so Out-of-Scope turns share the exact
        // same OpenAI Luna Prompt Cache prefix (~2,500+ static tokens) as In-Scope turns; the OOS
        // answer-first directive is injected at the dynamic suffix by GuardPromptDirectiveBuilder.
        if (str_contains($newSystemPrompt, '<qna_list>')) {
            $newSystemPrompt = preg_replace(
                '/<qna_list>.*?<\/qna_list>/su',
                "<qna_list>\n(Không có mục Q&A liên quan — trả lời ngắn gọn bằng kiến thức phổ thông trước rồi gợi nhắc tổng quát danh mục dịch vụ)\n</qna_list>",
                $newSystemPrompt,
                1
            ) ?? $newSystemPrompt;
        }

        if (str_contains($newSystemPrompt, '<knowledge_base>')) {
            $liteParts = [];
            if ($catalog !== '') {
                $liteParts[] = "<catalog_index>\n{$catalog}\n</catalog_index>";
            }
            // If FE instructions explicitly ask to pitch promotions on casual/open turns, include the #1 promo chunk concisely
            if ($this->feGuidanceMentionsPromo($ctx)) {
                $chunks = is_array($index['chunks'] ?? null) ? $index['chunks'] : [];
                $titles = is_array($index['chunk_clean_titles'] ?? null) ? $index['chunk_clean_titles'] : [];
                $openIds = $this->findOpenQueryChunkIds($chunks, $titles, true);
                if (isset($openIds[0], $chunks[$openIds[0]])) {
                    $promoChunk = $chunks[$openIds[0]];
                    $pName = htmlspecialchars((string) $promoChunk['source'], ENT_QUOTES, 'UTF-8');
                    $pBody = mb_substr(trim((string) $promoChunk['content']), 0, 600, 'UTF-8');
                    $liteParts[] = "<file name=\"{$pName}\">\n{$pBody}\n</file>";
                }
            }
            $kbLite = $liteParts !== []
                ? "<knowledge_base>\n".implode("\n\n", $liteParts)."\n</knowledge_base>"
                : "<knowledge_base>\n(Câu hỏi ngoài phạm vi tài liệu)\n</knowledge_base>";
            $newSystemPrompt = preg_replace(
                '/<knowledge_base>.*?<\/knowledge_base>/su',
                $this->escapeReplacement($kbLite),
                $newSystemPrompt,
                1
            ) ?? $newSystemPrompt;
        }

        $messages[$systemIndex]['content'] = $newSystemPrompt;
        $payload['messages'] = $messages;

        return [
            'payload' => $payload,
            'compressed' => true,
            'mode' => 'lite_oos',
            'original_tokens' => $originalTokens,
            'compressed_tokens' => $this->estimateVietnameseTokens(mb_strlen($newSystemPrompt, 'UTF-8')),
            'selected_chunks' => 0,
            'selected_qna' => 0,
            'pruned_files' => '0',
            'neurons' => 0.0,
        ];
    }

    /**
     * Extract high-IDF domain terms for any website KB (used by FAQ Cache for industry-agnostic entity safety).
     * Uses the shared 1h Cached KB Metadata Index (O(query_tokens), zero corpus recomputation).
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>|null  $precomputedIndex
     * @return list<string>
     */
    public function extractHighIdfEntities(string $text, array $ctx, ?array $precomputedIndex = null): array
    {
        $index = $precomputedIndex ?? $this->getCorpusIndex($ctx);
        $idf = is_array($index['idf'] ?? null) ? $index['idf'] : [];
        $vocab = is_array($index['vocab'] ?? null) ? $index['vocab'] : [];
        $docCount = (int) ($index['doc_count'] ?? 0);
        if ($idf === [] || $docCount === 0) {
            return [];
        }

        $tokens = $this->text->tokenize($text, true);
        $entities = [];
        $n = max($docCount, 1);
        // High-IDF threshold: terms appearing in <= ~35% of corpus chunks
        $threshold = log(1.0 + (($n - ($n * 0.35) + 0.5) / (($n * 0.35) + 0.5))) + 0.25;

        foreach ($tokens as $tok) {
            if (in_array($tok, self::GENERIC_BOILERPLATE_TOKENS, true)) {
                continue;
            }
            $resolved = isset($idf[$tok])
                ? $tok
                : (strlen($tok) >= 4 ? ($this->text->fuzzyResolveToken($tok, $vocab) ?? $tok) : $tok);
            if (in_array($resolved, self::GENERIC_BOILERPLATE_TOKENS, true)) {
                continue;
            }
            if (isset($idf[$resolved]) && $idf[$resolved] >= $threshold) {
                $entities[] = $resolved;
            }
        }

        $entities = array_values(array_unique($entities));
        sort($entities);

        return $entities;
    }

    /**
     * High-precision, diacritic-preserving domain-entity match for F6 Scope Routing (0% hardcode, 100% multi-tenant).
     * Never strips Vietnamese diacritics and never applies fuzzy edit-distance, eliminating homograph collisions
     * ("nặng"/"nắng" vs "nâng"/"năng", "phở" vs "phổ", "bò" vs "bộ", "nướng" vs "lượng", "con" vs "còn")
     * while reliably rescuing genuine SKU/technical/product entities hidden inside UUID-filename KBs.
     *
     * @param  array<string, mixed>  $corpusIndex
     */
    public function hasExactScopeEntityMatch(string $query, array $corpusIndex, float $rerankerScore = 0.0): bool
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return false;
        }

        $exactDf = is_array($corpusIndex['exact_token_df'] ?? null) ? $corpusIndex['exact_token_df'] : [];
        $exactTitleTokens = is_array($corpusIndex['exact_title_tokens'] ?? null) ? $corpusIndex['exact_title_tokens'] : [];
        $exactBigrams = is_array($corpusIndex['exact_bigrams'] ?? null) ? $corpusIndex['exact_bigrams'] : [];
        $exactAcronyms = is_array($corpusIndex['exact_acronyms'] ?? null) ? $corpusIndex['exact_acronyms'] : [];
        $docTotal = max(1, (int) ($corpusIndex['exact_doc_count'] ?? ($corpusIndex['doc_count'] ?? 1)));

        if ($exactDf === []) {
            return false;
        }

        $lower = mb_strtolower($trimmed, 'UTF-8');
        // 0. Exact technical symbol tokens like C++, C#, F#, .com.vn, .vn present in KB
        if (preg_match_all('/(?<![\p{L}\p{N}])(?:[a-z][+#]{1,2}|\.[a-z]{2,6}(?:\.[a-z]{2,4})?)(?![\p{L}\p{N}])/iu', $lower, $symQ)) {
            foreach ($symQ[0] as $sym) {
                $symLow = strtolower($sym);
                if (isset($exactAcronyms[$symLow]) && ! in_array($symLow, ['.vn', '.com'], true)) {
                    return true;
                }
            }
        }

        if (! preg_match_all('/[\p{L}\p{N}]+/u', $lower, $m)) {
            return false;
        }

        $words = $m[0];
        $stopExact = [
            'của', 'và', 'cho', 'với', 'thì', 'mà', 'là', 'có', 'được', 'không', 'nhưng', 'hoặc',
            'này', 'kia', 'đó', 'những', 'các', 'một', 'hai', 'ba', 'mấy', 'nhiều', 'rất', 'quá',
            'khi', 'lúc', 'nào', 'đâu', 'sao', 'gì', 'ai', 'như', 'thế', 'vậy', 'đang', 'đã', 'sẽ',
            'tôi', 'mình', 'em', 'anh', 'chị', 'bạn', 'quý', 'khách', 'shop', 'bên', 'hỏi', 'xem',
            'biết', 'cần', 'muốn', 'làm', 'hướng', 'dẫn', 'cách', 'hôm', 'nay', 'ngày', 'mai', 'qua',
            'con', 'cái', 'chiếc', 'bộ', 'món', 'người', 'việc', 'trong', 'ngoài', 'trên', 'dưới',
            'thành', 'phố', 'tỉnh', 'quận', 'huyện', 'phường', 'nước', 'quốc', 'gia', 'thế', 'giới', 'thủ', 'đô', 'năm', 'tháng', 'giờ',
            'hà', 'nội', 'hồ', 'chí', 'minh', 'đà', 'nẵng', 'việt', 'nam', 'sài', 'gòn',
            'the', 'and', 'for', 'with', 'from', 'that', 'this', 'what', 'how', 'much', 'does',
            'your', 'about', 'have', 'need', 'want', 'can', 'you', 'please', 'help', 'info',
            'detail', 'details', 'good', 'best', 'very', 'more', 'most', 'only', 'also', 'hello',
            'thank', 'thanks', 'today', 'tomorrow', 'yesterday', 'weight', 'heavy', 'weather',
        ];
        $stopSet = array_flip($stopExact);

        // 1. Exact SKU / alphanumeric code (e.g. Web2, Pro50, VPS1) OR known KB uppercase acronym (VPS, SSL, CRM, NVMe)
        //    OR exact rare >= 5-char pure-ASCII technical/brand word (e.g. hydrafacial, invisalign, wordpress, hosting)
        foreach ($words as $w) {
            if (isset($stopSet[$w]) || ! isset($exactDf[$w])) {
                continue;
            }
            $dfRatio = $exactDf[$w] / $docTotal;

            $isSku = preg_match('/^(?:[a-z]{2,14}\d{1,4}|\d{1,3}[a-z]{2,8})$/', $w) === 1;
            if ($isSku) {
                return true;
            }

            if (isset($exactAcronyms[$w]) && strlen($w) >= 2 && strlen($w) <= 8 && ! in_array($w, ['vn', 'tp', 'vnđ', 'vnd', 'usd', 'vat', 'ok', 'no', 'ai'], true)) {
                return true;
            }

            // Pure ASCII non-Vietnamese technical/brand/product word (e.g. rust, java, node, yoga, nail, hosting, docker, invisalign):
            // - Length >= 5 OR >= 3 with unmistakable non-Vietnamese syllable phonology (cannot collide with short VI homographs)
            // - Exempt small KBs ($docTotal <= 4) from dfRatio <= 0.45 because a 1-2 file KB naturally has dfRatio >= 0.50!
            $isNonViDomainWord = $this->isNonVietnameseAsciiToken($w);
            if ($isNonViDomainWord && ($docTotal <= 4 || $dfRatio <= 0.45) && ! in_array($w, self::GENERIC_BOILERPLATE_TOKENS, true)) {
                return true;
            }

            // Exact diacritic-preserved single Vietnamese TITLE word (e.g. "phở" in "# Thực đơn Phở", "niềng" in "# Niềng răng"):
            // Restricted to real heading/Q&A title tokens on concise queries (<= 6 words) so stray body adjectives ("chuẩn") never hijack OOS!
            $hasAccent = preg_match('/[^\x00-\x7F]/', $w) === 1;
            if ($hasAccent && mb_strlen($w, 'UTF-8') >= 3 && count($words) <= 6 && isset($exactTitleTokens[$w]) && ($docTotal <= 4 || $dfRatio <= 0.30)) {
                $asciiFold = $this->text->stripAccents($w);
                if (! in_array($asciiFold, self::GENERIC_BOILERPLATE_TOKENS, true)) {
                    return true;
                }
            }
        }

        // 2. Exact diacritic-preserved 2-word domain bigram (e.g. "niềng răng", "tên miền", "căn hộ", "bọc sứ")
        //    Requires both words to be non-stopwords and at least one rare (DF <= 35% of docs or small KB <= 4 docs),
        //    OR any non-stopword exact bigram when Reranker shows non-trivial signal (score >= 0.08).
        $wordCount = count($words);
        for ($i = 0; $i + 1 < $wordCount; $i++) {
            $w1 = $words[$i];
            $w2 = $words[$i + 1];
            $bg = $w1.' '.$w2;
            if (! isset($exactBigrams[$bg])) {
                continue;
            }
            if (isset($stopSet[$w1]) && isset($stopSet[$w2])) {
                continue;
            }
            if ($rerankerScore >= 0.08) {
                return true;
            }
            // At near-zero reranker score (< 0.08), require BOTH words non-stopword AND at least one genuinely rare in KB.
            // When neural Reranker actually ran and was >98% confident OOS (0 < score < 0.02), also require a heading/title term
            // so stray body/address bigrams never override a 0.001 neural rejection.
            if (! isset($stopSet[$w1]) && ! isset($stopSet[$w2])) {
                if ($rerankerScore > 0.0 && $rerankerScore < 0.02 && ! isset($exactTitleTokens[$w1]) && ! isset($exactTitleTokens[$w2])) {
                    continue;
                }
                $r1 = ($exactDf[$w1] ?? $docTotal) / $docTotal;
                $r2 = ($exactDf[$w2] ?? $docTotal) / $docTotal;
                if ($docTotal <= 4 || min($r1, $r2) <= 0.35) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Identify pure-ASCII technical, brand, or foreign domain tokens (3–24 chars) that cannot collide
     * with short native Vietnamese homographs (e.g. "rust", "java", "node", "yoga", "nail", "spa", "hosting", "docker").
     */
    private function isNonVietnameseAsciiToken(string $word): bool
    {
        $len = strlen($word);
        if ($len < 3 || $len > 24 || preg_match('/^[a-z]+$/', $word) !== 1) {
            return false;
        }

        if ($len >= 5) {
            return true;
        }

        // 3–4 char pure-ASCII words: accept only when phonologically impossible as a single native Vietnamese syllable
        // 1. Letters absent from standard Vietnamese alphabet (f, j, w, z)
        if (preg_match('/[fjwz]/', $word) === 1) {
            return true;
        }
        // 2. Multi-syllable structure (vowel -> consonant -> vowel, e.g. node, yoga, visa, ruby, momo, ipad, sofa, api)
        if (preg_match('/[aeiouy][bcdfghklmnpqrstvx]+[aeiouy]/', $word) === 1) {
            return true;
        }
        // 3. Impossible Vietnamese final consonant or consonant cluster (e.g. rust, dart, bash, curl, html, json, spa, sql, app, dev)
        if (preg_match('/[bdflqrsvx]$|(?:st|sk|sp|sc|sh|pr|pl|br|bl|cr|cl|dr|gr|kr|sl|sm|sn|rt|rd|rk|rb|lt|ld|lk|nd|nt|nk|mp|pt|ct|ck|ss|ll|tt|dd|gg|pp|bb|cc|kk|oo|ee)/', $word) === 1) {
            return true;
        }

        return false;
    }

    /**
     * Split multi-topic user questions into focused sub-queries (e.g. "tên miền .com.vn với vps nvme").
     *
     * @return list<string>
     */
    public function decomposeQuery(string $query): array
    {
        $trimmed = trim($query);
        if ($trimmed === '') {
            return [];
        }

        $rawParts = preg_split(
            '/\s+(?:và|với|kèm(?:\s+theo)?|đồng\s+thời|hay|hoặc|cũng\s+như|vs\.?|versus|and|or)\s+|[,;]+/ui',
            $trimmed
        ) ?: [];

        $subQueries = [];
        foreach ($rawParts as $part) {
            $part = trim($part, " \t\n\r\0\x0B?!.");
            if (mb_strlen($part, 'UTF-8') < 4) {
                continue;
            }
            $tokens = $this->text->tokenize($part, true);
            if ($tokens === []) {
                continue;
            }
            $subQueries[] = $part;
        }

        $unique = array_values(array_unique($subQueries));
        if (count($unique) < 2) {
            return [];
        }

        // Preserve tail clauses (where the real question lives in long multi-clause messages) instead of keeping only the first 4
        if (count($unique) > 4) {
            return array_values(array_unique(array_merge(
                array_slice($unique, 0, 1),
                array_slice($unique, -3)
            )));
        }

        return $unique;
    }

    /**
     * For long multi-sentence customer messages (>= 120 chars, e.g. backstory + final question),
     * extract the focused question sentence(s) so story filler never dilutes BM25 or steals anchor slots.
     */
    public function extractFocusedQuestionClause(string $query): string
    {
        $trimmed = trim($query);
        if (mb_strlen($trimmed, 'UTF-8') < 120) {
            return '';
        }

        $sentences = preg_split('/(?<=[.?!])\s+|\r?\n+/u', $trimmed) ?: [];
        $sentences = array_values(array_filter(
            array_map('trim', $sentences),
            static fn (string $s): bool => mb_strlen($s, 'UTF-8') >= 10
        ));

        if (count($sentences) >= 2) {
            $questionSentences = [];
            foreach ($sentences as $sent) {
                $endsWithQ = str_ends_with($sent, '?');
                $hasCue = preg_match('/(?:cho\s+(?:em|mình|anh|chị|tôi)\s+(?:hỏi|xin)|xin\s+hỏi|nhân\s+tiện|bên\s+(?:bạn|mình|shop)\s+có|có\s+(?:hỗ\s+trợ|miễn\s+phí|làm|mở\s+cửa|giải\s+pháp|mã\s+giảm|chính\s+sách)|bao\s+nhiêu|mấy\s+(?:ngày|tiếng|giờ|tháng|năm|phần\s+trăm)|giá\s+(?:sao|thế\s+nào|bao\s+nhiêu)|what\s+is|how\s+much|do\s+you|can\s+i)/ui', $sent) === 1;
                if ($endsWithQ || $hasCue) {
                    $questionSentences[] = $sent;
                }
            }

            if ($questionSentences !== []) {
                $tail = array_slice($questionSentences, -1)[0];
                if (mb_strlen($tail, 'UTF-8') < 25 && count($sentences) >= 2) {
                    $prevSent = $sentences[count($sentences) - 2];

                    return trim($prevSent.' '.$tail);
                }

                return $tail;
            }

            return $sentences[count($sentences) - 1];
        }

        if (preg_match('/(?:cho\s+(?:em|mình|anh|chị|tôi)\s+(?:hỏi|xin)|xin\s+hỏi|nhân\s+tiện|vậy\s+(?:cho\s+hỏi|phí|giá|bên)|bên\s+(?:bạn|mình|shop)\s+có).{15,}$/ui', $trimmed, $m)) {
            return trim($m[0]);
        }

        return '';
    }

    /**
     * Build context-rich retrieval query: keep self-contained questions clean (avoid old summary noise),
     * and only append history/summary for truly incomplete follow-ups ("giá sao?", "còn gói rẻ nhất?").
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $index
     */
    private function buildRetrievalQuery(array $ctx, array $index): string
    {
        $latest = trim((string) ($ctx['normalized_user_message'] ?? $ctx['latest_user_message'] ?? ''));
        $vocab = is_array($index['vocab'] ?? null) ? $index['vocab'] : [];
        $history = is_array($ctx['parsed']['history_user_messages'] ?? null)
            ? $ctx['parsed']['history_user_messages']
            : [];

        if ($latest === '') {
            return trim((string) ($ctx['previous_summary'] ?? ''));
        }

        // Strip polite conversational wrappers & bare comparative modifiers ("cao hơn", "rẻ hơn")
        // ONLY when checking whether the turn names its own concrete KB topic (never alters actual BM25 query).
        $anchorProbe = $this->stripComparativeAndWrapperNoise($latest);
        $idf = is_array($index['idf'] ?? null) ? $index['idf'] : [];
        $titleOwnerTokens = $this->extractTitleOwnerTokens($anchorProbe, $index);
        $latestRare = $this->extractRareQueryTerms($anchorProbe, $idf, $vocab, max((int) ($index['doc_count'] ?? 1), 1));
        $isAnaphoricFollowUp = $this->isAnaphoricOrComparativeFollowUp($latest, $index);
        $hasConversationHistory = trim((string) ($ctx['parsed']['last_assistant_message'] ?? '')) !== '' || count($history) > 1;
        $hasDemonstrativeBackRef = $hasConversationHistory && $this->hasExplicitDemonstrativeBackRef($latest);
        $isShortDiscourseContinuation = $hasConversationHistory && $this->isShortDiscourseContinuation($latest, $index);

        $coreLen = mb_strlen($this->stripConversationalWrappers($latest), 'UTF-8');
        $isSelfContained = ! $hasDemonstrativeBackRef
            && ! $isShortDiscourseContinuation
            && (
                $titleOwnerTokens !== []
                || count($latestRare) >= 2
                || (! $isAnaphoricFollowUp && $coreLen >= 50)
            );
        if ($isSelfContained) {
            return $latest;
        }

        $parts = [$latest];

        // Critical for multi-turn follow-ups (e.g. Bot: "giảm tới 30%" -> User: "Gói nào dị"):
        // include the immediately preceding assistant reply so RAG anchors on what the bot just offered!
        $lastAssistant = trim((string) ($ctx['parsed']['last_assistant_message'] ?? ''));
        if ($lastAssistant !== '') {
            $parts[] = mb_substr($lastAssistant, 0, 240, 'UTF-8');
        }

        if (count($history) > 1) {
            $prevUsers = array_slice($history, max(0, count($history) - 3), min(2, count($history) - 1));
            foreach (array_reverse($prevUsers) as $prev) {
                $prevTrim = trim((string) $prev);
                if ($prevTrim !== '' && $prevTrim !== $latest) {
                    $parts[] = mb_substr($prevTrim, 0, 120, 'UTF-8');
                }
            }
        }

        $summary = trim((string) ($ctx['previous_summary'] ?? ''));
        if ($titleOwnerTokens === [] && $latestRare === [] && $lastAssistant === '' && $summary !== '') {
            $parts[] = mb_substr($summary, 0, 120, 'UTF-8');
        }

        return trim(implode(' ', $parts));
    }

    /**
     * Strip universal polite Vietnamese/English conversational wrappers so long polite prefixes
     * (e.g. "Bên mình tư vấn giúp còn loại rẻ hơn thì bao nhiêu?") do not mask short anaphoric follow-ups.
     */
    private function stripConversationalWrappers(string $text): string
    {
        $clean = trim($text);
        if ($clean === '') {
            return '';
        }

        $clean = (string) preg_replace(
            '/^(?:(?:xin\s+chao|chao\s+shop|chao\s+ad|shop\s+oi|ad\s+oi|ban\s+oi|anh\s+oi|chi\s+oi|em\s+oi|cho\s+(?:em|minh|anh|chi|toi)\s+hoi|xin\s+hoi(?:\s+chi\s+tiet|\s+them)?|ben\s+(?:minh|ban|shop|em)\s+(?:tu\s+van\s+giup|cho\s+hoi|hoi\s+tham)|tu\s+van\s+giup(?:\s+(?:em|minh|anh|chi|toi))?|cho\s+hoi|cho\s+em\s+hoi|cho\s+minh\s+hoi|shop\s+ơi|ad\s+ơi|bạn\s+ơi|cho\s+(?:em|mình|anh|chị|tôi)\s+hỏi|xin\s+hỏi(?:\s+chi\s+tiết|\s+thêm)?|bên\s+(?:mình|bạn|shop|em)\s+(?:tư\s+vấn\s+giúp|cho\s+hỏi)|tư\s+vấn\s+giúp(?:\s+(?:em|mình|anh|chị|tôi))?|cho\s+hỏi)[\s,:;\-]*)+/ui',
            '',
            $clean
        );
        $clean = (string) preg_replace(
            '/[\s,;\-]*(?:voi\s+a|giup\s+(?:em|minh|anh|chi)|với\s+ạ|giúp\s+(?:em|mình|anh|chị)|shop\s+ơi|ad\s+ơi|nha|nhé|ạ)\s*[?!.]*$/ui',
            '',
            $clean
        );

        return trim($clean);
    }

    /**
     * Remove conversational wrappers and bare comparative phrases ("cao hơn", "rẻ hơn", "higher tier")
     * when probing for concrete domain title/rare-term anchors so comparative adjectives never hijack
     * follow-up topic ownership away from the active conversation subject.
     */
    private function stripComparativeAndWrapperNoise(string $text): string
    {
        $clean = $this->stripConversationalWrappers($text);
        if ($clean === '') {
            return '';
        }

        $clean = (string) preg_replace(
            '/\b(?:cao|thấp|thap|rẻ|re|đắt|dat|mắc|mac|tốt|tot|mạnh|manh|lớn|lon|nhỏ|nho|rộng|rong|nhanh|mới|moi|nhẹ|nhe|nhiều|nhieu|ít|it)\s+(?:hơn|hon|nhất|nhat)\b/ui',
            ' ',
            $clean
        );
        $clean = (string) preg_replace(
            '/\b(?:higher|lower|cheaper|more\s+expensive|better|bigger|larger|smaller|stronger|faster|cheapest|highest|lowest)\b/i',
            ' ',
            $clean
        );

        return trim((string) preg_replace('/\s+/u', ' ', $clean));
    }

    /**
     * Detect explicit demonstrative back-references ("gói này", "loại đó", "cái này", "this one") that ALWAYS
     * require resolving the active previous turn's entity — even when another SKU is also named for comparison
     * (e.g. "So với gói V1 hồi nãy thì gói này hơn những gì?").
     */
    private function hasExplicitDemonstrativeBackRef(string $latest): bool
    {
        $core = $this->stripConversationalWrappers($latest);
        if ($core === '') {
            return false;
        }

        return preg_match(
            '/(?:^|\b)(?:gói|goi|loại|loai|bản|ban|mẫu|mau|căn|can|phòng|phong|dòng|dong|cái|cai|món|mon|cuốn|cuon|bộ|bo|dịch\s+vụ|dich\s+vu|sản\s+phẩm|san\s+pham)\s+(?:đó|này|nay|kia|ấy|ay|vừa\s+rồi|vua\s+roi|vừa\s+nói|vua\s+noi|ở\s+trên|o\s+tren)\b|\b(?:that|this)\s+(?:one|plan|package|option|model|service|product|item)\b/ui',
            $core
        ) === 1;
    }

    /**
     * Detect short multi-turn continuation questions opening with universal Vietnamese/English discourse markers
     * ("Thế thời gian bàn giao mất mấy ngày?", "Vậy bảo hành sao?", "How about warranty?") lacking a concrete SKU.
     *
     * @param  array<string, mixed>  $index
     */
    private function isShortDiscourseContinuation(string $latest, array $index): bool
    {
        $core = $this->stripConversationalWrappers($latest);
        if ($core === '' || mb_strlen($core, 'UTF-8') >= 50) {
            return false;
        }

        if (preg_match('/^(?:thế(?:\s+thì|\s+còn)?|vậy(?:\s+thì|\s+còn)?|thế\s+nào|rồi|nó|and\s+what\s+about|how\s+about|what\s+about)\b/ui', $core) !== 1) {
            return false;
        }

        $vocab = is_array($index['vocab'] ?? null) ? $index['vocab'] : [];
        $idf = is_array($index['idf'] ?? null) ? $index['idf'] : [];
        if (preg_match_all('/\b([a-z]{2,14}\s*\d{1,3})\b/ui', $core, $skuMatches)) {
            $vocabSet = array_flip($vocab);
            foreach ($skuMatches[1] as $sku) {
                $normSku = strtolower((string) preg_replace('/\s+/', '', $sku));
                if ($normSku !== '' && (isset($vocabSet[$normSku]) || isset($idf[$normSku]))) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Detect universal Vietnamese/English anaphoric or comparative follow-ups that depend on the prior turn's topic
     * (e.g. "Còn gói cao hơn thì sao?", "Còn loại rẻ hơn thì bao nhiêu?", "Gói đó bảo hành sao?", "Any cheaper option?").
     *
     * @param  array<string, mixed>  $index
     */
    private function isAnaphoricOrComparativeFollowUp(string $latest, array $index): bool
    {
        $core = $this->stripConversationalWrappers($latest);
        if ($core === '') {
            return false;
        }

        // Explicit demonstrative back-ref ("gói này", "loại đó") ALWAYS needs prior turn even if comparing against another SKU
        if ($this->hasExplicitDemonstrativeBackRef($core)) {
            return true;
        }

        // If the user explicitly names a corpus-validated alphanumeric SKU/code without demonstrative back-ref, it's a concrete target
        $vocab = is_array($index['vocab'] ?? null) ? $index['vocab'] : [];
        $idf = is_array($index['idf'] ?? null) ? $index['idf'] : [];
        if (preg_match_all('/\b([a-z]{2,14}\s*\d{1,3})\b/ui', $core, $skuMatches)) {
            $vocabSet = array_flip($vocab);
            foreach ($skuMatches[1] as $sku) {
                $normSku = strtolower((string) preg_replace('/\s+/', '', $sku));
                if ($normSku !== '' && (isset($vocabSet[$normSku]) || isset($idf[$normSku]))) {
                    return false;
                }
            }
        }

        $patterns = [
            // Comparative tier/option follow-up in Vietnamese (with or without diacritics)
            '/(?:^|\b)(?:còn|con|có|co)?\s*(?:gói|goi|loại|loai|bản|ban|mẫu|mau|căn|can|phòng|phong|dòng|dong|mức|muc|hạng|hang|combo|cái|cai|bộ|bo|cuốn|cuon|dịch\s+vụ|dich\s+vu|sản\s+phẩm|san\s+pham)?\s*(?:nào|nao)?\s*(?:cao|thấp|thap|rẻ|re|đắt|dat|mắc|mac|tốt|tot|mạnh|manh|lớn|lon|to|nhỏ|nho|rộng|rong|nhanh|mới|moi|nhẹ|nhe|nhiều|nhieu|ít|it)\s+(?:hơn|hon|nhất|nhat)\b/ui',
            // Alternative option follow-up ("còn loại nào khác không?")
            '/(?:^|\b)(?:còn|con)\s+(?:gói|goi|loại|loai|bản|ban|mẫu|mau|căn|can|phòng|phong|dòng|dong|cái|cai|bộ|bo|phương\s+án|lựa\s+chọn)\s+(?:nào\s+|nao\s+)?(?:khác|khac)\b/ui',
            // English comparative follow-up
            '/\b(?:higher|lower|cheaper|more\s+expensive|better|bigger|larger|smaller|stronger|faster|other|another)\s+(?:one|tier|plan|package|option|model|version|type|room|unit)\b|\b(?:any|got|have)\s+(?:cheaper|higher|lower|better|other)\b/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $core) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * SSOT check: does a Q&A item genuinely overlap the user's query on specific domain tokens
     * (ignoring universal boilerplate words like "dịch vụ", "sản phẩm", "giá")?
     * Shared by both F5 `selectTopQna()` and Admin `?tab=rag` Lab so generic overview Q&As never override specific topics.
     *
     * @param  array{question?: string, answer?: string}  $qna
     */
    public function hasSpecificQnaOverlap(string $question, array $qna): bool
    {
        $rawTokens = $this->text->tokenize($question, true);
        if ($rawTokens === []) {
            return false;
        }

        $boilerplateSet = array_flip(self::GENERIC_BOILERPLATE_TOKENS);
        $specificTokens = array_values(array_filter(
            $rawTokens,
            static fn (string $t): bool => strlen($t) >= 3 && ! isset($boilerplateSet[$t])
        ));

        $qnaQuestionNorm = ' '.$this->text->normalizeForSearch((string) ($qna['question'] ?? '')).' ';
        $qnaFullNorm = ' '.$this->text->normalizeForSearch(((string) ($qna['question'] ?? '')).' '.((string) ($qna['answer'] ?? ''))).' ';
        $qnaQuestionSet = array_flip($this->text->tokenize((string) ($qna['question'] ?? ''), false));
        $qnaFullSet = array_flip($this->text->tokenize(((string) ($qna['question'] ?? '')).' '.((string) ($qna['answer'] ?? '')), false));

        // 1. Compound semantic concept guard (domain-agnostic via VietnameseTextHelper taxonomy):
        // If the query contains a multi-word domain compound (e.g. "lưu trữ website" -> "hosting",
        // "chỉnh nha" -> "niềng răng"), require the Q&A to actually cover that compound or its synonym
        // so a stray broken syllable in the answer footer (e.g. "Lưu ý" matching "lưu") never hijacks the answer.
        $matchedGroups = $this->text->findMatchedSynonymGroups($question);
        $compoundGroups = [];
        foreach ($matchedGroups as $hit) {
            $phrase = trim((string) ($hit['matched_phrase'] ?? ''));
            if (! str_contains($phrase, ' ')) {
                continue;
            }
            $phraseTokens = array_values(array_filter(explode(' ', $phrase), static fn (string $t): bool => $t !== ''));
            $hasSpecificInPhrase = false;
            foreach ($phraseTokens as $pt) {
                if (strlen($pt) >= 3 && ! isset($boilerplateSet[$pt])) {
                    $hasSpecificInPhrase = true;
                    break;
                }
            }
            if ($hasSpecificInPhrase) {
                $compoundGroups[] = $hit;
            }
        }

        if ($compoundGroups !== []) {
            foreach ($compoundGroups as $hit) {
                $inQuestion = false;
                foreach ($hit['group'] as $syn) {
                    if (str_contains($qnaQuestionNorm, ' '.$syn.' ')) {
                        $inQuestion = true;
                        break;
                    }
                }
                if (! $inQuestion) {
                    return false;
                }
            }

            return true;
        }

        if ($specificTokens === []) {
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
     * @param  list<array{question: string, answer: string}>  $qnaItems
     * @param  array<string, float>  $idf
     * @param  list<string>  $vocab
     * @param  array<int, float>  $qnaScoreHints
     * @return list<array{question: string, answer: string}>
     */
    private function selectTopQna(
        string $query,
        array $qnaItems,
        int $limit,
        array $idf,
        array $vocab,
        array $qnaScoreHints = [],
    ): array {
        if ($qnaItems === [] || $query === '') {
            return [];
        }

        $subQueries = $this->decomposeQuery($query);
        $queries = array_merge([$query], $subQueries);

        $bestScores = [];
        foreach ($qnaItems as $idx => $item) {
            $maxScore = 0.0;
            foreach ($queries as $q) {
                $s = $this->text->scoreDocumentWithIdf($q, $item['answer'], $item['question'], $idf, $vocab);
                if ($s > $maxScore) {
                    $maxScore = $s;
                }
            }

            $semanticScore = is_numeric($qnaScoreHints[$idx] ?? null) ? (float) $qnaScoreHints[$idx] : 0.0;

            // Dampen generic overview Q&As when query has specific domain words that the Q&A misses (and Reranker disagrees)
            if ($semanticScore < 0.45 && ! $this->hasSpecificQnaOverlap($query, $item)) {
                $maxScore *= 0.25;
            }

            $combined = $maxScore + ($semanticScore >= 0.45 ? ($semanticScore * 3.5) : 0.0);

            if ($combined > 0.4) {
                $bestScores[] = ['idx' => $idx, 'item' => $item, 'score' => $combined];
            }
        }

        usort($bestScores, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $selected = [];
        $usedChars = 0;
        foreach (array_slice($bestScores, 0, $limit) as $row) {
            $itemLen = mb_strlen($row['item']['question'].$row['item']['answer'], 'UTF-8');
            if ($selected !== [] && ($usedChars + $itemLen) > 1700 && $row['score'] < 1.5) {
                continue;
            }
            $selected[] = $row['item'];
            $usedChars += $itemLen;
        }

        return $selected;
    }

    /**
     * Hybrid RRF + File-Level Batch Pruning + Cross-Encoder Rerank + Multi-Topic Coverage selection across chunks.
     *
     * @param  array<string, mixed>  $index
     * @param  array<string, float>  $fileScoreHints
     * @return array{0: list<array{source: string, title: string, content: string}>, 1: string, 2: ?string}
     */
    private function selectTopChunksHybrid(
        string $query,
        string $primaryUserQuery,
        array $index,
        int $limit,
        int $maxChars,
        array $fileScoreHints = [],
        bool $feWantsPromo = false,
    ): array {
        /** @var list<array{source: string, title: string, content: string}> $chunks */
        $chunks = $index['chunks'];
        if ($chunks === []) {
            return [[], 'sparse', null, 0.0];
        }

        /** @var array<string, float> $idf */
        $idf = $index['idf'];
        /** @var list<string> $vocab */
        $vocab = $index['vocab'];
        /** @var array<int, array<string, int>> $chunkTokenSets */
        $chunkTokenSets = $index['chunk_token_sets'];
        /** @var array<int, array<string, int>> $chunkTitleTokenSets */
        $chunkTitleTokenSets = $index['chunk_title_token_sets'];
        /** @var array<int, string> $chunkCleanTitles */
        $chunkCleanTitles = $index['chunk_clean_titles'];
        /** @var array<int, array<string, mixed>> $chunkDocStats */
        $chunkDocStats = is_array($index['chunk_doc_stats'] ?? null) ? $index['chunk_doc_stats'] : [];

        $focusedClause = $this->extractFocusedQuestionClause($primaryUserQuery);
        $anchorBaseQuery = $focusedClause !== '' ? $focusedClause : $primaryUserQuery;
        $subQueries = $this->decomposeQuery($focusedClause !== '' ? $focusedClause : $query);

        // Compute authoritative title-owner & rare-term anchors early so File-Level Pruning never drops dedicated service files
        $primaryAnchorProbe = $this->stripComparativeAndWrapperNoise($anchorBaseQuery);
        $titleOwnerTerms = $this->extractTitleOwnerTokens($primaryAnchorProbe, $index);
        $rareTerms = $this->extractRareQueryTerms($primaryAnchorProbe, $idf, $vocab, max((int) $index['doc_count'], 1));
        if ($focusedClause !== '' && $titleOwnerTerms === [] && $rareTerms === []) {
            $fallbackProbe = $this->stripComparativeAndWrapperNoise($primaryUserQuery);
            $titleOwnerTerms = $this->extractTitleOwnerTokens($fallbackProbe, $index);
            $rareTerms = $this->extractRareQueryTerms($fallbackProbe, $idf, $vocab, max((int) $index['doc_count'], 1));
        }

        $hasContextSuffix = $query !== $primaryUserQuery;
        $isContextualFollowUp = $hasContextSuffix && (
            ($titleOwnerTerms === [] && $rareTerms === [])
            || $this->hasExplicitDemonstrativeBackRef($primaryUserQuery)
            || $this->isShortDiscourseContinuation($primaryUserQuery, $index)
        );
        $primaryCombinedAnchors = array_values(array_unique(array_merge($rareTerms, $titleOwnerTerms)));
        usort($primaryCombinedAnchors, static fn (string $a, string $b): int => ($idf[$b] ?? 0.0) <=> ($idf[$a] ?? 0.0));

        $historyExtraAnchors = [];
        if ($isContextualFollowUp) {
            $ctxAnchorProbe = $this->stripComparativeAndWrapperNoise($query);
            $ctxTitleOwners = $this->extractTitleOwnerTokens($ctxAnchorProbe, $index);
            $ctxRare = $this->extractRareQueryTerms($ctxAnchorProbe, $idf, $vocab, max((int) $index['doc_count'], 1));
            $titleOwnerTerms = array_values(array_unique(array_merge($titleOwnerTerms, $ctxTitleOwners)));
            $rareTerms = array_values(array_unique(array_merge($rareTerms, $ctxRare)));
            $historyExtraAnchors = array_values(array_diff(
                array_unique(array_merge($ctxRare, $ctxTitleOwners)),
                $primaryCombinedAnchors
            ));
            usort($historyExtraAnchors, static fn (string $a, string $b): int => ($idf[$b] ?? 0.0) <=> ($idf[$a] ?? 0.0));
        }

        // Order must-cover terms: current-turn anchors FIRST (IDF desc), then contextual history anchors (IDF desc),
        // while corpus-validated SKUs keep top priority.
        $mustCoverTerms = array_values(array_unique(array_merge($primaryCombinedAnchors, $historyExtraAnchors)));

        // Industry-agnostic alphanumeric SKU/plan code detection (e.g. V1, H4, W3, Web2, Pro3, VIP1...) validated against tenant corpus
        $matchedSkuTokens = [];
        $skuSource = $focusedClause !== '' ? $focusedClause : ($primaryUserQuery.' '.$query);
        if (preg_match_all('/\b([a-z]{1,14}\s*\d{1,3})\b/ui', $skuSource, $skuMatches)) {
            $skuTokens = [];
            $vocabSet = array_flip($vocab);
            foreach ($skuMatches[1] as $sku) {
                $normSku = strtolower((string) preg_replace('/\s+/', '', $sku));
                if ($normSku === '' || preg_match('/^(?:m2|m3|t[2-8]|q\d{1,2}|p\d{1,2})$/i', $normSku) === 1) {
                    continue;
                }
                if (isset($vocabSet[$normSku]) || isset($idf[$normSku])) {
                    $skuTokens[] = $normSku;
                }
            }
            if ($skuTokens !== []) {
                $matchedSkuTokens = array_values(array_unique($skuTokens));
                $mustCoverTerms = array_values(array_unique(array_merge($matchedSkuTokens, $mustCoverTerms)));
            }
        }
        $isMultiTopic = count($subQueries) >= 2 || count($mustCoverTerms) >= 2;
        $queryPercents = $this->extractQueryPercents($query);
        $oovRatio = $this->computeQueryOovRatio($anchorBaseQuery, $idf, $vocab);

        // 0. File-Level Batch Pruning using Gatekeeper file_scores:
        // preserve files owning title-owner terms OR matching >= 2 strictly rare body terms (DF <= 25%)
        $strictRareTerms = array_values(array_filter(
            $rareTerms,
            static function (string $t) use ($idf, $index): bool {
                $n = max((int) ($index['doc_count'] ?? 1), 1);
                $strictThresh = log(1.0 + (($n - ($n * 0.25) + 0.5) / (($n * 0.25) + 0.5))) + 0.25;

                return ($idf[$t] ?? 0.0) >= $strictThresh;
            }
        ));
        $pruningAnchorTerms = array_values(array_unique(array_merge($titleOwnerTerms, $strictRareTerms)));
        [$activeChunks, $activeTitles, $prunedFilesNote] = $this->applyFileLevelPruning(
            $chunks,
            $chunkCleanTitles,
            $chunkTitleTokenSets,
            $fileScoreHints,
            $pruningAnchorTerms,
            count($subQueries) >= 2
        );

        $rrfScores = [];
        $sparseRawScores = [];
        $subQueryTopIdx = [];

        // 1. Sparse BM25-IDF ranking for full query (on active scoped chunks, using precomputed TF cache)
        $fullSparse = $this->rankSparse($query, $activeChunks, $activeTitles, $idf, $vocab, $chunkDocStats);
        foreach ($fullSparse as $rank => $row) {
            $idx = $row['idx'];
            $sparseRawScores[$idx] = max($sparseRawScores[$idx] ?? 0.0, $row['score']);
            $rrfScores[$idx] = ($rrfScores[$idx] ?? 0.0) + (1.25 / (self::RRF_K + ($rank + 1)));
        }

        // 1b. Focused question-clause BM25 boost for long multi-sentence messages (backstory + question at tail)
        if ($focusedClause !== '' && $focusedClause !== $query) {
            $focusedSparse = $this->rankSparse($focusedClause, $activeChunks, $activeTitles, $idf, $vocab, $chunkDocStats);
            if ($focusedSparse !== []) {
                $subQueryTopIdx[] = $focusedSparse[0]['idx'];
            }
            foreach (array_slice($focusedSparse, 0, 12) as $rank => $row) {
                $idx = $row['idx'];
                $sparseRawScores[$idx] = max($sparseRawScores[$idx] ?? 0.0, $row['score']);
                $rrfScores[$idx] = ($rrfScores[$idx] ?? 0.0) + (1.65 / (self::RRF_K + ($rank + 1)));
            }
        }

        // 2. Sparse BM25-IDF ranking per sub-query (Multi-Topic boost)
        foreach ($subQueries as $sq) {
            $sqRanked = $this->rankSparse($sq, $activeChunks, $activeTitles, $idf, $vocab, $chunkDocStats);
            if ($sqRanked !== []) {
                $subQueryTopIdx[] = $sqRanked[0]['idx'];
            }
            foreach (array_slice($sqRanked, 0, 10) as $rank => $row) {
                $idx = $row['idx'];
                $sparseRawScores[$idx] = max($sparseRawScores[$idx] ?? 0.0, $row['score']);
                $rrfScores[$idx] = ($rrfScores[$idx] ?? 0.0) + (1.0 / (self::RRF_K + ($rank + 1)));
            }
        }

        // 3. Dense multilingual embedding (@cf/baai/bge-m3) ranking via RRF (runs only on pruned active chunks)
        // Latency optimization: when a single-topic exact-SKU query already has a decisive BM25 hit (oov=0)
        // and the cross-encoder chunk reranker is active, skip the redundant bi-encoder bge-m3 HTTP round-trip (~400ms saved).
        $topSparseScore = $fullSparse !== [] ? (float) ($fullSparse[0]['score'] ?? 0.0) : 0.0;
        $skipRedundantDense = (bool) config('cloudflare.rag_skip_dense_on_exact_sku', true)
            && ! $isMultiTopic
            && count($matchedSkuTokens) === 1
            && $oovRatio === 0.0
            && $topSparseScore >= 8.0
            && config('cloudflare.rag_reranker_enabled', true)
            && $this->reranker->isEnabled();

        $this->lastSparseScoresByIdx = $sparseRawScores;
        if ($skipRedundantDense) {
            $mode = 'sparse';
            $topDenseIdx = null;
        } else {
            [$mode, $topDenseIdx, $rrfScores] = $this->applyDenseEmbeddingFusion($query, $activeChunks, $oovRatio, $rrfScores);
        }

        // Include file-level prior gently into RRF for active chunks
        if ($fileScoreHints !== []) {
            foreach ($activeChunks as $idx => $chunk) {
                $fScore = (float) ($fileScoreHints[$chunk['source']] ?? 0.0);
                if ($fScore >= 0.35) {
                    $rrfScores[$idx] = ($rrfScores[$idx] ?? 0.0) + ($fScore * 0.012);
                }
            }
        }

        // Boost chunks explicitly matching a percentage mentioned in the query or immediate follow-up context (e.g. "30%")
        $percentMatchedIds = [];
        if ($queryPercents !== []) {
            foreach ($activeChunks as $idx => $chunk) {
                $blob = ($activeTitles[$idx] ?? '')."\n".($chunk['content'] ?? '');
                foreach ($queryPercents as $pct) {
                    if (preg_match('/(?<!\d)'.preg_quote($pct, '/').'\s*%/u', $blob) === 1) {
                        $rrfScores[$idx] = ($rrfScores[$idx] ?? 0.0) + 0.030;
                        $percentMatchedIds[] = $idx;
                        break;
                    }
                }
            }
        }

        // Structural URL-seeking boost (100% domain-agnostic): when user explicitly asks for a link/URL,
        // boost chunks whose actual https:// URL lines / path slugs match the query's topic tokens.
        $urlMatchedIds = [];
        if ($this->isUrlSeekingQuery($primaryUserQuery)) {
            $urlScored = $this->scoreUrlMatchingChunks($primaryUserQuery, $activeChunks, $idf);
            foreach ($urlScored as $uIdx => $uScore) {
                $rrfScores[$uIdx] = ($rrfScores[$uIdx] ?? 0.0) + min(0.034, 0.014 + ($uScore * 0.004));
                $urlMatchedIds[] = $uIdx;
            }
        }

        arsort($rrfScores);
        $orderedIds = array_keys($rrfScores);

        // 3b. Cross-Encoder Chunk Rerank Fusion (@cf/baai/bge-reranker-base) when candidates exceed slot budget
        [$mode, $rrfScores, $orderedIds, $rerankNeurons] = $this->applyCrossEncoderRerankFusion(
            $query,
            $primaryUserQuery,
            $isContextualFollowUp,
            $chunks,
            $chunkCleanTitles,
            $orderedIds,
            $rrfScores,
            $limit,
            $mode,
        );

        // 5. Build guaranteed seed picks: title-owner / rare-term anchors + sub-query winners
        $pickedIds = [];
        $usedChars = 0;
        $perFileCounts = [];

        $maxPerFile = $isMultiTopic ? max(2, (int) ceil($limit / 2)) : $limit;

        $tryAdd = function (int $idx, bool $force = false) use (
            &$pickedIds,
            &$usedChars,
            &$perFileCounts,
            $chunks,
            $limit,
            $maxChars,
            $maxPerFile
        ): bool {
            if (in_array($idx, $pickedIds, true)) {
                return true;
            }
            if (count($pickedIds) >= $limit) {
                return false;
            }
            $source = (string) $chunks[$idx]['source'];
            if (! $force && ($perFileCounts[$source] ?? 0) >= $maxPerFile) {
                return false;
            }
            $chunkLen = mb_strlen($chunks[$idx]['content'], 'UTF-8');
            if ($pickedIds !== [] && ($usedChars + $chunkLen) > $maxChars && ! $force) {
                return false;
            }
            $hardMaxChars = (int) ($maxChars * ($force ? 1.55 : 1.20));
            if ($pickedIds !== [] && ($usedChars + $chunkLen) > $hardMaxChars) {
                return false;
            }
            $pickedIds[] = $idx;
            $usedChars += $chunkLen;
            $perFileCounts[$source] = ($perFileCounts[$source] ?? 0) + 1;

            return true;
        };

        // 5a-0. On explicit URL-seeking queries ("link nào", "gửi link"), lock in the #1 URL-matching chunk first
        if ($urlMatchedIds !== []) {
            $tryAdd($urlMatchedIds[0], true);
        }

        // 5a-0b. Semantic Dense Winner Protection (BGE-M3):
        // When BGE-M3 finds a strong semantic match (e.g. Vietnamese paraphrase "dịch vụ lưu trữ web" -> "Web Hosting",
        // or cross-lingual query), protect the top dense winner(s) BEFORE lexical single-word anchor seeding can fill all slots.
        // If multiple chunks sit inside a tight top cosine band (<= 0.025 gap), break ties using dense + BM25 hybrid score
        // so lexical-backed matches (e.g. "lưu trữ" -> "Hosting") always outrank generic boilerplate noise.
        if ($topDenseIdx !== null) {
            $topDenseScore = (float) ($this->lastDenseSimByIdx[$topDenseIdx] ?? 0.0);
            $isStrongSingleTopicSemantic = $matchedSkuTokens === []
                && count($subQueries) < 2
                && $topDenseScore >= 0.55;

            if ($oovRatio >= 0.35 || $isStrongSingleTopicSemantic) {
                $bandCandidates = [];
                foreach ($this->lastDenseSimByIdx as $dIdx => $dSim) {
                    $sim = (float) $dSim;
                    if ($sim >= max(0.55, $topDenseScore - 0.025)) {
                        $bm25Boost = min((float) ($sparseRawScores[$dIdx] ?? 0.0), 25.0) * 0.6;
                        $bandCandidates[(int) $dIdx] = ($sim * 100.0) + $bm25Boost;
                    }
                }
                if ($bandCandidates === []) {
                    $bandCandidates[$topDenseIdx] = $topDenseScore * 100.0;
                }
                arsort($bandCandidates);
                $rankedBandIds = array_keys($bandCandidates);
                $winnerIdx = (int) $rankedBandIds[0];
                $tryAdd($winnerIdx, true);

                if ($isStrongSingleTopicSemantic && $limit >= 3 && isset($rankedBandIds[1])) {
                    $secondIdx = (int) $rankedBandIds[1];
                    $winnerHybrid = (float) $bandCandidates[$winnerIdx];
                    $secondHybrid = (float) $bandCandidates[$secondIdx];
                    if ($secondIdx !== $winnerIdx && $secondHybrid >= ($winnerHybrid * 0.90)) {
                        $tryAdd($secondIdx, true);
                    }
                }
            }
        }

        // 5a. Guarantee authoritative rare-term / title-owner chunks (IDF-sorted with compound-phrase, file-affinity & dense-semantic scoring)
        $this->seedAnchorCoverageChunks(
            $anchorBaseQuery,
            $mustCoverTerms,
            $titleOwnerTerms,
            $chunks,
            $activeChunks,
            $activeTitles,
            $chunkTokenSets,
            $chunkTitleTokenSets,
            $rrfScores,
            $sparseRawScores,
            $pickedIds,
            $tryAdd,
            $chunkDocStats,
        );

        // 5a-bis. Guarantee up to 2 chunks matching an explicit discount % from query/follow-up (e.g. "giảm 30%" -> "Gói nào dị")
        if ($percentMatchedIds !== []) {
            usort($percentMatchedIds, static fn (int $a, int $b): int => ($rrfScores[$b] ?? 0.0) <=> ($rrfScores[$a] ?? 0.0));
            foreach (array_slice(array_unique($percentMatchedIds), 0, min(2, $limit)) as $pctIdx) {
                $tryAdd($pctIdx, true);
            }
        }

        // 5b. For open/casual queries with zero or weak sparse KB matches (e.g. "Hôm nay có gì vui"):
        // respect FE config — only prioritize promo chunks when FE guidance asks for promotions; otherwise serve neutral overview chunks.
        $maxSparseScore = $sparseRawScores !== [] ? max($sparseRawScores) : 0.0;
        if ($mustCoverTerms === [] && $percentMatchedIds === [] && $maxSparseScore < 1.5) {
            foreach ($this->findOpenQueryChunkIds($chunks, $chunkCleanTitles, $feWantsPromo) as $openIdx) {
                if (count($pickedIds) >= min(2, $limit)) {
                    break;
                }
                $tryAdd($openIdx, true);
            }
        }

        // 5c. Guarantee #1 overall winner and top chunk for each sub-query
        if (isset($orderedIds[0])) {
            $tryAdd($orderedIds[0], true);
        }
        foreach (array_unique($subQueryTopIdx) as $sqIdx) {
            $tryAdd($sqIdx, true);
        }

        // 5c-bis. Generic Sibling Pricing-Tier Coverage (E4)
        $bestSiblingIdx = $this->findSiblingPricingTierChunk(
            $primaryUserQuery,
            $chunks,
            $activeChunks,
            $chunkTokenSets,
            $rrfScores,
            $pickedIds,
            $limit,
        );
        if ($bestSiblingIdx !== null) {
            $tryAdd($bestSiblingIdx, true);
        }

        // 5d. Fill remaining slots by RRF rank respecting per-file diversity cap
        foreach ($orderedIds as $idx) {
            if (count($pickedIds) >= $limit) {
                break;
            }
            $tryAdd($idx, false);
        }

        // 5e. Fallback if still empty: take open-query chunks first, then first 2 chunks
        if ($pickedIds === []) {
            foreach ($this->findOpenQueryChunkIds($chunks, $chunkCleanTitles, $feWantsPromo) as $idx) {
                if (count($pickedIds) >= 2) {
                    break;
                }
                $pickedIds[] = $idx;
            }
        }
        if ($pickedIds === []) {
            foreach (array_slice(array_keys($chunks), 0, 2) as $idx) {
                $pickedIds[] = $idx;
            }
        }

        $pickedChunks = array_map(static fn (int $idx): array => $chunks[$idx], $pickedIds);

        return [$pickedChunks, $mode, $prunedFilesNote, $rerankNeurons];
    }

    /**
     * Stage 3a: Dense multilingual embedding (@cf/baai/bge-m3) ranking fused via RRF.
     *
     * @param  array<int, array{source: string, title: string, content: string}>  $activeChunks
     * @param  array<int, float>  $rrfScores
     * @return array{0: string, 1: ?int, 2: array<int, float>}
     */
    private function applyDenseEmbeddingFusion(string $query, array $activeChunks, float $oovRatio, array $rrfScores): array
    {
        $this->lastDenseSimByIdx = [];
        $mode = 'sparse';
        $topDenseIdx = null;

        if ($query === '' || ! $this->embeddings->isEnabled()) {
            return [$mode, $topDenseIdx, $rrfScores];
        }

        $localToOrig = array_keys($activeChunks);
        $chunkVectors = $this->embeddings->embedChunksWithCache(array_values($activeChunks));
        if ($chunkVectors === []) {
            return [$mode, $topDenseIdx, $rrfScores];
        }

        $queryVector = $this->embeddings->embedQuery($query);
        if ($queryVector === null) {
            return [$mode, $topDenseIdx, $rrfScores];
        }

        $mode = 'hybrid';
        $denseRanked = [];
        foreach ($chunkVectors as $localIdx => $vec) {
            $origIdx = $localToOrig[$localIdx] ?? null;
            if ($origIdx === null) {
                continue;
            }
            $sim = $this->embeddings->cosineSimilarity($queryVector, $vec);
            $this->lastDenseSimByIdx[$origIdx] = round($sim, 4);
            if ($sim >= 0.30) {
                $denseRanked[] = ['idx' => $origIdx, 'sim' => $sim];
            }
        }

        usort($denseRanked, static fn (array $a, array $b): int => $b['sim'] <=> $a['sim']);
        $topDenseIdx = $denseRanked[0]['idx'] ?? null;

        // Cross-lingual queries (high OOV token ratio vs corpus) rely more strongly on multilingual dense semantics
        $denseWeight = $oovRatio >= 0.35 ? 1.90 : 1.35;
        foreach (array_slice($denseRanked, 0, 15) as $rank => $row) {
            $idx = $row['idx'];
            $rrfScores[$idx] = ($rrfScores[$idx] ?? 0.0) + ($denseWeight / (self::RRF_K + ($rank + 1)));
        }

        return [$mode, $topDenseIdx, $rrfScores];
    }

    /**
     * Stage 3b: Cross-encoder chunk rerank fusion (@cf/baai/bge-reranker-base) when candidates exceed slot budget.
     *
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     * @param  array<int, string>  $chunkCleanTitles
     * @param  list<int>  $orderedIds
     * @param  array<int, float>  $rrfScores
     * @return array{0: string, 1: array<int, float>, 2: list<int>}
     */
    private function applyCrossEncoderRerankFusion(
        string $query,
        string $primaryUserQuery,
        bool $isContextualFollowUp,
        array $chunks,
        array $chunkCleanTitles,
        array $orderedIds,
        array $rrfScores,
        int $limit,
        string $mode,
    ): array {
        if (! config('cloudflare.rag_reranker_enabled', true) || ! $this->reranker->isEnabled() || count($orderedIds) <= $limit) {
            return [$mode, $rrfScores, $orderedIds, 0.0];
        }

        $candBudget = max($limit + 2, (int) config('cloudflare.rag_reranker_candidates', 10));
        $candIds = array_slice($orderedIds, 0, $candBudget);
        $candTexts = [];
        foreach ($candIds as $cIdx) {
            $cTitle = $chunkCleanTitles[$cIdx] ?? $chunks[$cIdx]['title'];
            $candTexts[] = "[{$cTitle}]\n{$chunks[$cIdx]['content']}";
        }

        // Use contextual query for short follow-ups ("Gói nào dị") so cross-encoder sees what the bot just discussed
        $rerankQuery = ($isContextualFollowUp || $primaryUserQuery === '') ? $query : $primaryUserQuery;
        $reranked = $this->reranker->rerank($rerankQuery, $candTexts, count($candIds));
        $rerankNeurons = (float) ($reranked['neurons'] ?? 0.0);

        if ($reranked['results'] !== []) {
            $mode .= '+rerank';
            foreach ($reranked['results'] as $rank => $row) {
                $cIdx = $candIds[$row['id']] ?? null;
                if ($cIdx === null) {
                    continue;
                }
                $bonus = $row['score'] >= 0.70 ? 0.008 : 0.0;
                $rrfScores[$cIdx] = ($rrfScores[$cIdx] ?? 0.0) + (1.40 / (self::RRF_K + ($rank + 1))) + $bonus;
            }
            arsort($rrfScores);
            $orderedIds = array_keys($rrfScores);
        }

        return [$mode, $rrfScores, $orderedIds, $rerankNeurons];
    }

    /**
     * Stage 5a: Guarantee authoritative rare-term / title-owner / SKU chunks with Vietnamese compound-phrase
     * and file-level topic affinity scoring.
     *
     * @param  list<string>  $mustCoverTerms
     * @param  list<string>  $titleOwnerTerms
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     * @param  array<int, array{source: string, title: string, content: string}>  $activeChunks
     * @param  array<int, string>  $activeTitles
     * @param  array<int, array<string, int>>  $chunkTokenSets
     * @param  array<int, array<string, int>>  $chunkTitleTokenSets
     * @param  array<int, float>  $rrfScores
     * @param  array<int, float>  $sparseRawScores
     * @param  list<int>  $pickedIds
     * @param  callable(int, bool): bool  $tryAdd
     */
    private function seedAnchorCoverageChunks(
        string $primaryUserQuery,
        array $mustCoverTerms,
        array $titleOwnerTerms,
        array $chunks,
        array $activeChunks,
        array $activeTitles,
        array $chunkTokenSets,
        array $chunkTitleTokenSets,
        array $rrfScores,
        array $sparseRawScores,
        array &$pickedIds,
        callable $tryAdd,
        array $chunkDocStats = [],
    ): void {
        if ($mustCoverTerms === []) {
            return;
        }

        $primaryTokens = $this->text->tokenize($primaryUserQuery, true);
        $queryBigrams = $this->text->bigrams($primaryTokens);
        foreach (array_keys($this->text->buildWeightedTerms($primaryUserQuery)) as $wTerm) {
            if (str_contains($wTerm, ' ') && ! in_array($wTerm, $queryBigrams, true)) {
                $queryBigrams[] = $wTerm;
            }
        }
        $queryAnchorTokens = array_values(array_unique(array_merge($primaryTokens, $mustCoverTerms)));

        $chunkNormBlobs = [];
        $sourceTitleAffinity = [];
        foreach ($activeChunks as $idx => $chunk) {
            $ds = $chunkDocStats[$idx] ?? null;
            $chunkNormBlobs[$idx] = is_array($ds)
                ? ' '.trim(((string) ($ds['norm_title'] ?? '')).' '.((string) ($ds['norm_doc'] ?? ''))).' '
                : ' '.$this->text->normalizeForSearch(($activeTitles[$idx] ?? '').' '.($chunk['content'] ?? '')).' ';
            $src = (string) ($chunk['source'] ?? '');
            if ($src === '') {
                continue;
            }
            $sourceTitleAffinity[$src] ??= [];
            foreach ($titleOwnerTerms as $tTerm) {
                if (isset($chunkTitleTokenSets[$idx][$tTerm])) {
                    $sourceTitleAffinity[$src][$tTerm] = true;
                }
            }
        }

        foreach ($mustCoverTerms as $term) {
            $hasTitleOwnerInCorpus = false;
            foreach ($activeChunks as $idx => $chunk) {
                if (isset($chunkTitleTokenSets[$idx][$term])) {
                    $hasTitleOwnerInCorpus = true;
                    break;
                }
            }

            $termCorpusPhrases = [];
            foreach ($queryBigrams as $bg) {
                if (! str_contains(' '.$bg.' ', ' '.$term.' ')) {
                    continue;
                }
                foreach ($chunkNormBlobs as $blob) {
                    if (str_contains($blob, ' '.$bg.' ')) {
                        $termCorpusPhrases[] = $bg;
                        break;
                    }
                }
            }

            $alreadyCovered = false;
            foreach ($pickedIds as $pid) {
                $pidSrc = (string) ($chunks[$pid]['source'] ?? '');
                if ($termCorpusPhrases !== []) {
                    $pidBlob = $chunkNormBlobs[$pid] ?? '';
                    foreach ($termCorpusPhrases as $tp) {
                        if (str_contains($pidBlob, ' '.$tp.' ')) {
                            $alreadyCovered = true;
                            break 2;
                        }
                    }

                    continue;
                }
                if ($hasTitleOwnerInCorpus) {
                    if (isset($chunkTitleTokenSets[$pid][$term])
                        || (isset($chunkTokenSets[$pid][$term]) && isset($sourceTitleAffinity[$pidSrc][$term]))) {
                        $alreadyCovered = true;
                        break;
                    }
                } elseif (isset($chunkTokenSets[$pid][$term])) {
                    $alreadyCovered = true;
                    break;
                }
            }
            if ($alreadyCovered) {
                continue;
            }

            $bestForTerm = null;
            $bestScore = -1.0;
            $isSkuTerm = (bool) preg_match('/^[a-z]{2,14}\d{1,3}$/i', $term);
            foreach ($activeChunks as $idx => $chunk) {
                $inTitle = isset($chunkTitleTokenSets[$idx][$term]);
                $inBody = isset($chunkTokenSets[$idx][$term]);
                if (! $inTitle && ! $inBody) {
                    continue;
                }
                $score = ($rrfScores[$idx] ?? 0.0) * 100.0
                    + ($sparseRawScores[$idx] ?? 0.0)
                    + ($inTitle ? 16.0 : 0.0)
                    + ((float) ($this->lastDenseSimByIdx[$idx] ?? 0.0) * 30.0);

                $coOccurHits = 0;
                foreach ($queryAnchorTokens as $qTok) {
                    if ($qTok !== $term && isset($chunkTokenSets[$idx][$qTok])) {
                        $coOccurHits++;
                    }
                }
                $score += ($coOccurHits * 3.0);

                if ($termCorpusPhrases !== []) {
                    $normChunk = $chunkNormBlobs[$idx] ?? '';
                    foreach ($termCorpusPhrases as $bg) {
                        if (str_contains($normChunk, ' '.$bg.' ')) {
                            $score += 22.0;
                        }
                    }
                }

                $src = (string) ($chunk['source'] ?? '');
                $otherOwnedCount = 0;
                foreach (array_keys($sourceTitleAffinity[$src] ?? []) as $ownedTerm) {
                    if ($ownedTerm !== $term) {
                        $otherOwnedCount++;
                    }
                }
                if ($otherOwnedCount > 0) {
                    $score += ($otherOwnedCount * 14.0);
                }

                if ($isSkuTerm && preg_match('/\b'.preg_quote($term, '/').'\b[^\r\n]{0,120}(?:\d+[.,]\d{3}\s*đ|\d+\s*(?:triệu|tr|k|usd|\$)|:\s*\d)/iu', $chunk['content'])) {
                    $score += 14.0;
                }
                if (! $inTitle && mb_strlen($chunk['content'], 'UTF-8') < 220) {
                    $score *= 0.35;
                }
                if ($score > $bestScore) {
                    $bestScore = $score;
                    $bestForTerm = $idx;
                }
            }

            if ($bestForTerm !== null) {
                $tryAdd($bestForTerm, true);
            }
        }
    }

    /**
     * Stage 5c-bis: On open package-selection questions, include the strongest sibling pricing-tier chunk
     * from the same source file so the AI presents all relevant budget tiers.
     *
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     * @param  array<int, array{source: string, title: string, content: string}>  $activeChunks
     * @param  array<int, array<string, int>>  $chunkTokenSets
     * @param  array<int, float>  $rrfScores
     * @param  list<int>  $pickedIds
     */
    private function findSiblingPricingTierChunk(
        string $primaryUserQuery,
        array $chunks,
        array $activeChunks,
        array $chunkTokenSets,
        array $rrfScores,
        array $pickedIds,
        int $limit,
    ): ?int {
        $isPackageSelectionAsk = (bool) preg_match('/(?:nên\s+(?:chọn|dùng|lấy)|phù\s+hợp\s+gói\s+nào|chọn\s+gói\s+nào|gói\s+nào\s+(?:phù\s+hợp|tốt)|which\s+plan|recommend\s+a\s+plan)/ui', $primaryUserQuery);
        if (! $isPackageSelectionAsk || $pickedIds === [] || count($pickedIds) >= $limit) {
            return null;
        }

        $anchorSource = (string) ($chunks[$pickedIds[0]]['source'] ?? '');
        $queryContentTokens = array_values(array_unique($this->text->tokenize($primaryUserQuery, true)));
        $bestSiblingIdx = null;
        $bestSiblingScore = 0.0;

        foreach ($activeChunks as $idx => $chunk) {
            if (in_array($idx, $pickedIds, true) || (string) ($chunk['source'] ?? '') !== $anchorSource) {
                continue;
            }
            $body = (string) ($chunk['content'] ?? '');
            if (! preg_match('/\d+[.,]\d{3}\s*đ|\d+\s*(?:triệu|tr|k)\s*\/\s*(?:tháng|năm|gói|website)/iu', $body)) {
                continue;
            }
            $overlap = 0;
            foreach ($queryContentTokens as $qTok) {
                if (isset($chunkTokenSets[$idx][$qTok])) {
                    $overlap++;
                }
            }
            if ($overlap < 2) {
                continue;
            }
            $sibScore = ($rrfScores[$idx] ?? 0.0) * 100.0 + ($overlap * 2.5);
            if ($sibScore > $bestSiblingScore) {
                $bestSiblingScore = $sibScore;
                $bestSiblingIdx = $idx;
            }
        }

        return $bestSiblingIdx;
    }

    /**
     * Find balanced chunks for open/casual queries without forcing promotions unless FE guidance asks for them.
     *
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     * @param  array<int, string>  $chunkCleanTitles
     * @return list<int>
     */
    private function findOpenQueryChunkIds(array $chunks, array $chunkCleanTitles, bool $feWantsPromo): array
    {
        $scored = [];
        foreach ($chunks as $idx => $chunk) {
            $title = (string) ($chunkCleanTitles[$idx] ?? ($chunk['title'] ?? ''));
            $content = (string) ($chunk['content'] ?? '');
            $haystack = $title."\n".$content;

            $score = 0;
            $hasPromoBody = preg_match('/(?:khuyến\s*mãi|ưu\s*đãi|giảm\s*giá|tặng\s+kèm|voucher|chương\s*trình\s+(?:ưu\s*đãi|khuyến\s*mãi)|promotion|discount|special\s+offer)/ui', $haystack) === 1;
            $hasPromoTitle = preg_match('/(?:khuyến\s*mãi|ưu\s*đãi|giảm\s*giá|promotion|offer)/ui', $title) === 1;
            $hasOverviewTitle = preg_match('/(?:giới\s*thiệu|tổng\s*quan|dịch\s*vụ\s+(?:nổi\s*bật|chính)|sản\s*phẩm\s+chính|about\s+us|overview|trang\s+chủ)/ui', $title) === 1;

            if ($feWantsPromo) {
                if ($hasPromoBody) {
                    $score += 3;
                }
                if ($hasPromoTitle) {
                    $score += 2;
                }
                if ($hasOverviewTitle) {
                    $score += 1;
                }
            } else {
                // Multi-tenant neutral mode: serve overview / flagship info first; never force promo over FE intent
                if ($hasOverviewTitle) {
                    $score += 3;
                }
                if ($hasPromoTitle) {
                    $score += 1;
                }
            }

            if ($score > 0) {
                $scored[] = ['idx' => $idx, 'score' => $score];
            }
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score'] ?: $a['idx'] <=> $b['idx']);

        return array_map(static fn (array $row): int => $row['idx'], $scored);
    }

    /**
     * Check whether the tenant's FE instructions explicitly ask to pitch promotions/offers.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function feGuidanceMentionsPromo(array $ctx): bool
    {
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $guidance = trim((string) ($parsed['instructions'] ?? '')).' '.trim((string) ($parsed['compact_instructions'] ?? ''));

        return $guidance !== ''
            && preg_match('/(?:khuyến\s*mãi|ưu\s*đãi|giảm\s*giá|voucher|promotion|discount|special\s+offer)/ui', $guidance) === 1;
    }

    /**
     * Extract concrete percentage figures (e.g. "30" from "30%") mentioned in a query or follow-up context.
     *
     * @return list<string>
     */
    private function extractQueryPercents(string $query): array
    {
        if (! preg_match_all('/(\d+(?:[.,]\d+)?)\s*%/u', $query, $matches)) {
            return [];
        }

        $values = [];
        foreach ($matches[1] as $raw) {
            $clean = trim($raw);
            if ($clean !== '' && $clean !== '0') {
                $values[$clean] = true;
            }
        }

        return array_keys($values);
    }

    /**
     * Prune multi-file KB down to Top K winning files from the 1-Call Batch Gatekeeper while preserving
     * any file matching authoritative title-owner / rare-term anchors. Auto-falls back to full corpus
     * when no file meets the confidence threshold.
     *
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     * @param  array<int, string>  $chunkCleanTitles
     * @param  array<int, array<string, int>>  $chunkTitleTokenSets
     * @param  array<string, float>  $fileScoreHints
     * @param  list<string>  $mustCoverTerms
     * @return array{0: array<int, array{source: string, title: string, content: string}>, 1: array<int, string>, 2: ?string}
     */
    private function applyFileLevelPruning(
        array $chunks,
        array $chunkCleanTitles,
        array $chunkTitleTokenSets,
        array $fileScoreHints,
        array $mustCoverTerms,
        bool $isMultiTopic,
    ): array {
        if (! config('cloudflare.rag_file_pruning_enabled', true) || $fileScoreHints === []) {
            return [$chunks, $chunkCleanTitles, null];
        }

        $allSources = [];
        foreach ($chunks as $chunk) {
            $src = (string) ($chunk['source'] ?? '');
            if ($src !== '') {
                $allSources[$src] = true;
            }
        }

        $totalFiles = count($allSources);
        $baseMaxFiles = max(2, (int) config('cloudflare.rag_file_pruning_max_files', 3));
        $maxFiles = $isMultiTopic ? ($baseMaxFiles + 1) : $baseMaxFiles;

        if ($totalFiles <= $maxFiles) {
            return [$chunks, $chunkCleanTitles, null];
        }

        $minScore = max(0.05, min(0.95, (float) config('cloudflare.rag_file_pruning_min_score', 0.35)));
        arsort($fileScoreHints);
        $topScore = (float) reset($fileScoreHints);

        // Safety fallback: if no file is confident (e.g., broad overview query), search full corpus
        if ($topScore < $minScore) {
            return [$chunks, $chunkCleanTitles, null];
        }

        $allowedSources = [];
        foreach ($fileScoreHints as $source => $score) {
            if (! isset($allSources[$source]) || $score < $minScore) {
                continue;
            }
            $allowedSources[$source] = true;
            if (count($allowedSources) >= $maxFiles) {
                break;
            }
        }

        // Anchor safety: always preserve files whose titles own any must-cover query term
        foreach ($mustCoverTerms as $term) {
            foreach ($chunks as $idx => $chunk) {
                if (isset($chunkTitleTokenSets[$idx][$term])) {
                    $src = (string) ($chunk['source'] ?? '');
                    if ($src !== '') {
                        $allowedSources[$src] = true;
                    }
                }
            }
        }

        // Preserve any file whose chunks cover >= 2 distinct rare/must-cover terms (e.g. "hoan tien" + "vps")
        if (count($mustCoverTerms) >= 2) {
            foreach ($chunks as $idx => $chunk) {
                $src = (string) ($chunk['source'] ?? '');
                if ($src === '' || isset($allowedSources[$src])) {
                    continue;
                }
                $bodyNorm = $this->text->normalizeForSearch(($chunkCleanTitles[$idx] ?? '').' '.($chunk['content'] ?? ''));
                $hits = 0;
                foreach ($mustCoverTerms as $term) {
                    if ($term !== '' && str_contains($bodyNorm, $term)) {
                        $hits++;
                    }
                }
                if ($hits >= 2) {
                    $allowedSources[$src] = true;
                }
            }
        }

        if ($allowedSources === [] || count($allowedSources) >= $totalFiles) {
            return [$chunks, $chunkCleanTitles, null];
        }

        $prunedChunks = [];
        $prunedTitles = [];
        foreach ($chunks as $idx => $chunk) {
            $src = (string) ($chunk['source'] ?? '');
            if (isset($allowedSources[$src])) {
                $prunedChunks[$idx] = $chunk;
                $prunedTitles[$idx] = $chunkCleanTitles[$idx] ?? $chunk['title'];
            }
        }

        if ($prunedChunks === []) {
            return [$chunks, $chunkCleanTitles, null];
        }

        return [$prunedChunks, $prunedTitles, count($allowedSources).'/'.$totalFiles];
    }

    /**
     * Find query tokens (including typo-fixed) that directly match a dedicated file/section title
     * (excluding overly generic words that appear in >= 50% of chunk titles).
     *
     * @param  array<string, mixed>  $index
     * @return list<string>
     */
    private function extractTitleOwnerTokens(string $query, array $index): array
    {
        $titleSets = is_array($index['chunk_title_token_sets'] ?? null) ? $index['chunk_title_token_sets'] : [];
        $vocab = is_array($index['vocab'] ?? null) ? $index['vocab'] : [];
        $idf = is_array($index['idf'] ?? null) ? $index['idf'] : [];
        $totalChunks = max(count($titleSets), 1);

        if ($titleSets === [] || trim($query) === '') {
            return [];
        }

        $titleDf = [];
        foreach ($titleSets as $set) {
            foreach (array_keys($set) as $t) {
                $titleDf[(string) $t] = ($titleDf[(string) $t] ?? 0) + 1;
            }
        }

        $tokens = $this->text->tokenize($query, true);
        $matched = [];

        foreach ($tokens as $tok) {
            if (in_array($tok, self::GENERIC_BOILERPLATE_TOKENS, true) || ctype_digit($tok)) {
                continue;
            }
            $resolved = isset($titleDf[$tok])
                ? $tok
                : (strlen($tok) >= 4 ? ($this->text->fuzzyResolveToken($tok, $vocab) ?? $tok) : $tok);
            if (! isset($titleDf[$resolved]) || ctype_digit($resolved) || in_array($resolved, self::GENERIC_BOILERPLATE_TOKENS, true)) {
                continue;
            }
            if (($titleDf[$resolved] / $totalChunks) <= 0.45) {
                $matched[$resolved] = $idf[$resolved] ?? 1.5;
            }
        }

        arsort($matched);

        return array_slice(array_keys($matched), 0, 5);
    }

    /**
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     * @param  array<int, string>  $chunkCleanTitles
     * @param  array<string, float>  $idf
     * @param  list<string>  $vocab
     * @param  array<int, array<string, mixed>>  $chunkDocStats
     * @return list<array{idx: int, score: float}>
     */
    private function rankSparse(
        string $query,
        array $chunks,
        array $chunkCleanTitles,
        array $idf,
        array $vocab,
        array $chunkDocStats = [],
    ): array {
        if (trim($query) === '') {
            return [];
        }

        $queryProfile = $this->text->prepareQueryProfile($query, $idf, $vocab);
        if ($queryProfile['weights'] === []) {
            return [];
        }

        $ranked = [];
        foreach ($chunks as $idx => $chunk) {
            $docStats = $chunkDocStats[$idx] ?? $this->text->buildDocumentScoringStats(
                (string) $chunk['content'],
                (string) ($chunkCleanTitles[$idx] ?? $chunk['title'])
            );
            $score = $this->text->scorePrecomputedDocument($queryProfile, $docStats);
            if ($score > 0.35) {
                $ranked[] = ['idx' => $idx, 'score' => $score];
            }
        }

        usort($ranked, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return $ranked;
    }

    /**
     * Identify high-IDF terms in query (appearing in <= 40% of chunks), sorted rarest first.
     * Excludes universal question/transaction boilerplate words so rare-term anchors stay focused on real domain attributes,
     * and bridges out-of-vocabulary cross-lingual tokens (e.g. English "refund" on a Vietnamese KB)
     * to corpus-present ultra-rare equivalents dynamically via the active tenant's IDF map.
     *
     * @param  array<string, float>  $idf
     * @param  list<string>  $vocab
     * @return list<string>
     */
    private function extractRareQueryTerms(string $query, array $idf, array $vocab, int $docCount): array
    {
        if ($idf === [] || trim($query) === '') {
            return [];
        }

        // Threshold for terms appearing in <= 40% of chunks
        $threshold = log(1.0 + (($docCount - ($docCount * 0.40) + 0.5) / (($docCount * 0.40) + 0.5))) + 0.25;
        $tokens = $this->text->tokenize($query, true);
        $rare = [];

        foreach ($tokens as $tok) {
            if (in_array($tok, self::GENERIC_BOILERPLATE_TOKENS, true) || ctype_digit($tok)) {
                continue;
            }
            $resolved = isset($idf[$tok]) ? $tok : ($this->text->fuzzyResolveToken($tok, $vocab) ?? $tok);
            if (in_array($resolved, self::GENERIC_BOILERPLATE_TOKENS, true) || ctype_digit($resolved)) {
                continue;
            }
            if (isset($idf[$resolved]) && $idf[$resolved] >= $threshold) {
                $rare[$resolved] = $idf[$resolved];
            }
        }

        foreach ($this->text->expandOovSynonymTokens($query, $idf, $docCount) as $synTok => $synIdf) {
            if (! in_array($synTok, self::GENERIC_BOILERPLATE_TOKENS, true)) {
                $rare[$synTok] = max($rare[$synTok] ?? 0.0, $synIdf);
            }
        }

        arsort($rare);

        return array_slice(array_keys($rare), 0, 5);
    }

    /**
     * Compute fraction of non-stopword query tokens that do not exist in the tenant's corpus vocabulary
     * (purely mathematical cross-lingual signal — works for any language pair and any industry).
     *
     * @param  array<string, float>  $idf
     * @param  list<string>  $vocab
     */
    private function computeQueryOovRatio(string $query, array $idf, array $vocab): float
    {
        if ($idf === [] || trim($query) === '') {
            return 0.0;
        }

        $tokens = array_values(array_filter(
            $this->text->tokenize($query, true),
            static fn (string $t): bool => strlen($t) >= 3 && ! ctype_digit($t)
        ));
        if ($tokens === []) {
            return 0.0;
        }

        $oov = 0;
        foreach ($tokens as $tok) {
            if (isset($idf[$tok])) {
                continue;
            }
            if (strlen($tok) >= 5 && $this->text->fuzzyResolveToken($tok, $vocab) !== null) {
                continue;
            }
            $oov++;
        }

        return $oov / count($tokens);
    }

    /**
     * Detect universal URL/link-seeking user intent in Vietnamese or English (zero tenant hardcoding).
     */
    private function isUrlSeekingQuery(string $query): bool
    {
        return trim($query) !== ''
            && preg_match('/\b(?:link|url|đường\s+dẫn|liên\s+kết|trang\s+(?:web|nào)|website\s+nào|webpage|web\s+page)\b/ui', $query) === 1;
    }

    /**
     * Score chunks containing actual `https?://` URLs by line-level + URL-slug overlap with query topic tokens.
     *
     * @param  array<int, array{source: string, title: string, content: string}>  $activeChunks
     * @param  array<string, float>  $idf
     * @return array<int, float> map of chunkIdx => relevance score (sorted descending)
     */
    private function scoreUrlMatchingChunks(string $query, array $activeChunks, array $idf): array
    {
        $urlMetaNoise = [
            'link', 'url', 'duong', 'dan', 'lien', 'ket', 'trang', 'web', 'website', 'webpage',
            'page', 'gui', 'xem', 'thu', 'nao', 'cong', 'ty', 'ben', 'cua', 've', 'co', 'chay',
            'khong', 'ko', 'la', 'gi', 'cho', 'xin', 'send', 'give', 'show', 'what', 'where',
            'the', 'your', 'for', 'about', 'company',
        ];

        $weighted = $this->text->buildWeightedTerms($query);
        $topicTokens = [];
        foreach ($weighted as $term => $weight) {
            if (str_contains($term, ' ') || strlen($term) < 2 || in_array($term, $urlMetaNoise, true)) {
                continue;
            }
            // Only keep primary query terms or high-IDF synonym expansions
            if ($weight >= 1.0 || (isset($idf[$term]) && $idf[$term] >= 1.2)) {
                $topicTokens[$term] = $weight >= 1.0 ? ($idf[$term] ?? 1.5) : min($idf[$term] ?? 1.0, 1.4) * 0.65;
            }
        }

        if ($topicTokens === []) {
            return [];
        }

        $scores = [];
        foreach ($activeChunks as $idx => $chunk) {
            $content = (string) ($chunk['content'] ?? '');
            if (! str_contains($content, 'http://') && ! str_contains($content, 'https://')) {
                continue;
            }

            $bestLineScore = 0.0;
            $lines = preg_split('/\R/u', $content) ?: [$content];
            foreach ($lines as $line) {
                if (! preg_match_all('/https?:\/\/[^\s)\]>,"\'`]+/i', $line, $urlMatches)) {
                    continue;
                }

                $lineTokens = array_flip($this->text->tokenize($line, false));
                $slugTokens = [];
                foreach ($urlMatches[0] as $u) {
                    $path = (string) (parse_url($u, PHP_URL_PATH) ?? '');
                    foreach ($this->text->tokenize($path, false) as $st) {
                        $slugTokens[$st] = true;
                    }
                }

                $lineScore = 0.0;
                foreach ($topicTokens as $tok => $tokWeight) {
                    if (isset($slugTokens[$tok])) {
                        // Direct match inside the URL path slug itself (e.g. "/gioi-thieu", "/google-ads", "/nieng-rang")
                        $lineScore += ($tokWeight * 2.2) + 1.5;
                    } elseif (isset($lineTokens[$tok])) {
                        $lineScore += $tokWeight;
                    }
                }

                if ($lineScore > $bestLineScore) {
                    $bestLineScore = $lineScore;
                }
            }

            if ($bestLineScore > 0.0) {
                $scores[$idx] = round($bestLineScore, 4);
            }
        }

        arsort($scores);

        return $scores;
    }

    /**
     * Compact catalog of source files and section titles so broad queries stay complete.
     *
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     */
    private function buildCatalogIndex(array $chunks): string
    {
        return $this->renderer->buildCatalogIndex($chunks);
    }

    /**
     * @param  list<array{question: string, answer: string}>  $items
     */
    private function renderQnaSection(array $items): string
    {
        return $this->renderer->renderQnaSection($items);
    }

    /**
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     */
    private function renderKnowledgeSection(array $chunks, string $catalog): string
    {
        return $this->renderer->renderKnowledgeSection($chunks, $catalog);
    }

    private function cleanSourceName(string $source): string
    {
        return $this->renderer->cleanSourceName($source);
    }

    private function estimateVietnameseTokens(int $chars): int
    {
        return $this->renderer->estimateVietnameseTokens($chars);
    }

    private function escapeReplacement(string $replacement): string
    {
        return $this->renderer->escapeReplacement($replacement);
    }

    /**
     * Full X-Ray diagnostic run of Pure PHP RAG (0 external APIs) for Admin ?tab=rag Lab.
     * Executes the exact same index, query-building, BM25-IDF, and anchor-seeding logic used in production.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function inspectPurePhpRetrieval(array $payload, array $ctx, int $maxChunks = 3, int $maxQna = 2): array
    {
        $messages = is_array($payload['messages'] ?? null) ? $payload['messages'] : [];
        $systemPrompt = '';
        foreach ($messages as $m) {
            if (is_array($m) && strtolower((string) ($m['role'] ?? '')) === 'system' && is_string($m['content'] ?? null)) {
                $systemPrompt = $m['content'];
                break;
            }
        }

        $t0 = microtime(true);
        $this->embeddings->resetRunMetrics();
        $index = $this->getCorpusIndex($ctx, $systemPrompt);
        $tIndex = microtime(true);

        $latestUserOnly = trim((string) ($ctx['normalized_user_message'] ?? $ctx['latest_user_message'] ?? ''));
        $query = $this->buildRetrievalQuery($ctx, $index);
        $primaryUserQuery = $latestUserOnly !== '' ? $latestUserOnly : $query;
        $focusedClause = $this->extractFocusedQuestionClause($primaryUserQuery);
        $anchorBase = $focusedClause !== '' ? $focusedClause : $primaryUserQuery;
        $subQueries = $this->decomposeQuery($focusedClause !== '' ? $focusedClause : $query);

        $idf = is_array($index['idf'] ?? null) ? $index['idf'] : [];
        $vocab = is_array($index['vocab'] ?? null) ? $index['vocab'] : [];
        $chunks = is_array($index['chunks'] ?? null) ? $index['chunks'] : [];
        $chunkCleanTitles = is_array($index['chunk_clean_titles'] ?? null) ? $index['chunk_clean_titles'] : [];
        $chunkDocStats = is_array($index['chunk_doc_stats'] ?? null) ? $index['chunk_doc_stats'] : [];
        $docCount = max((int) ($index['doc_count'] ?? 1), 1);

        $probe = $this->stripComparativeAndWrapperNoise($anchorBase);
        $titleOwners = $this->extractTitleOwnerTokens($probe, $index);
        $rareTerms = $this->extractRareQueryTerms($probe, $idf, $vocab, $docCount);
        $isContextual = $query !== $primaryUserQuery && (
            ($titleOwners === [] && $rareTerms === [])
            || $this->hasExplicitDemonstrativeBackRef($primaryUserQuery)
            || $this->isShortDiscourseContinuation($primaryUserQuery, $index)
        );
        if ($isContextual) {
            $ctxProbe = $this->stripComparativeAndWrapperNoise($query);
            $titleOwners = array_values(array_unique(array_merge($titleOwners, $this->extractTitleOwnerTokens($ctxProbe, $index))));
            $rareTerms = array_values(array_unique(array_merge($rareTerms, $this->extractRareQueryTerms($ctxProbe, $idf, $vocab, $docCount))));
        }

        $matchedSkus = [];
        $skuSrc = $focusedClause !== '' ? $focusedClause : ($primaryUserQuery.' '.$query);
        if (preg_match_all('/\b([a-z]{1,14}\s*\d{1,3})\b/ui', $skuSrc, $skuMatches)) {
            $vocabSet = array_flip($vocab);
            foreach ($skuMatches[1] as $sku) {
                $normSku = strtolower((string) preg_replace('/\s+/', '', $sku));
                if ($normSku === '' || preg_match('/^(?:m2|m3|t[2-8]|q\d{1,2}|p\d{1,2})$/i', $normSku) === 1) {
                    continue;
                }
                if (isset($vocabSet[$normSku]) || isset($idf[$normSku])) {
                    $matchedSkus[] = $normSku;
                }
            }
            $matchedSkus = array_values(array_unique($matchedSkus));
        }

        $oovRatio = round($this->computeQueryOovRatio($anchorBase, $idf, $vocab), 3);

        // Compute raw BM25 scores per chunk for X-Ray ranking visibility
        $bm25ByIdx = [];
        foreach ($this->rankSparse($query, $chunks, $chunkCleanTitles, $idf, $vocab, $chunkDocStats) as $row) {
            $bm25ByIdx[$row['idx']] = round((float) $row['score'], 2);
        }
        if ($focusedClause !== '' && $focusedClause !== $query) {
            foreach ($this->rankSparse($focusedClause, $chunks, $chunkCleanTitles, $idf, $vocab, $chunkDocStats) as $row) {
                $bm25ByIdx[$row['idx']] = max($bm25ByIdx[$row['idx']] ?? 0.0, round((float) $row['score'], 2));
            }
        }

        $maxChunksSafe = max(1, min($maxChunks, 8));
        $maxQnaSafe = max(1, min($maxQna, 8));
        $maxChars = max(2500, $maxChunksSafe * 900);

        $selectedQna = $this->selectTopQna(
            $query,
            is_array($index['qna_items'] ?? null) ? $index['qna_items'] : [],
            $maxQnaSafe,
            is_array($index['qna_idf'] ?? null) ? $index['qna_idf'] : [],
            is_array($index['qna_vocab'] ?? null) ? $index['qna_vocab'] : [],
        );

        $this->lastDenseSimByIdx = [];
        [$selectedChunks, $mode] = $this->selectTopChunksHybrid(
            $query,
            $primaryUserQuery,
            $index,
            $maxChunksSafe,
            $maxChars,
            [],
            $this->feGuidanceMentionsPromo($ctx),
        );
        $denseSimByIdx = $this->lastDenseSimByIdx;
        $topDenseSim = $denseSimByIdx !== [] ? max($denseSimByIdx) : null;
        $tEnd = microtime(true);

        // Map selected chunks back to indices to separate picked vs runner-ups cleanly
        $pickedKeys = [];
        $pickedRows = [];
        $chunkTokenSets = is_array($index['chunk_token_sets'] ?? null) ? $index['chunk_token_sets'] : [];
        $chunkTitleTokenSets = is_array($index['chunk_title_token_sets'] ?? null) ? $index['chunk_title_token_sets'] : [];

        foreach ($selectedChunks as $rankPos => $chunk) {
            $matchedIdx = null;
            foreach ($chunks as $idx => $orig) {
                if (! isset($pickedKeys[$idx]) && $orig['source'] === $chunk['source'] && $orig['content'] === $chunk['content']) {
                    $matchedIdx = $idx;
                    $pickedKeys[$idx] = true;
                    break;
                }
            }

            $badges = [];
            if ($matchedIdx !== null) {
                foreach ($matchedSkus as $sku) {
                    if (isset($chunkTokenSets[$matchedIdx][$sku])) {
                        $badges[] = 'SKU: '.strtoupper($sku);
                        break;
                    }
                }
                foreach ($titleOwners as $to) {
                    if (isset($chunkTitleTokenSets[$matchedIdx][$to])) {
                        $badges[] = 'Title: '.$to;
                        break;
                    }
                }
                foreach ($rareTerms as $rt) {
                    if (isset($chunkTokenSets[$matchedIdx][$rt])) {
                        $badges[] = 'IDF hiếm: '.$rt;
                        break;
                    }
                }
            }
            if ($badges === []) {
                $badges[] = 'Top BM25/RRF';
            }

            $pickedRows[] = [
                'rank' => $rankPos + 1,
                'source' => (string) $chunk['source'],
                'title' => (string) ($matchedIdx !== null ? ($chunkCleanTitles[$matchedIdx] ?? $chunk['title']) : $chunk['title']),
                'bm25_score' => $matchedIdx !== null ? ($bm25ByIdx[$matchedIdx] ?? 0.0) : 0.0,
                'dense_sim' => ($matchedIdx !== null && isset($denseSimByIdx[$matchedIdx])) ? $denseSimByIdx[$matchedIdx] : null,
                'chars' => mb_strlen((string) $chunk['content'], 'UTF-8'),
                'content' => (string) $chunk['content'],
                'badges' => $badges,
            ];
        }

        // Top 6 chunks ranked purely by PHP BM25-IDF
        arsort($bm25ByIdx);
        $phpRanked = [];
        $phpPos = 0;
        foreach ($bm25ByIdx as $idx => $score) {
            if (! isset($chunks[$idx])) {
                continue;
            }
            $phpPos++;
            $phpRanked[] = [
                'rank' => $phpPos,
                'source' => (string) $chunks[$idx]['source'],
                'title' => (string) ($chunkCleanTitles[$idx] ?? $chunks[$idx]['title']),
                'bm25_score' => $score,
                'dense_sim' => $denseSimByIdx[$idx] ?? null,
                'in_final' => isset($pickedKeys[$idx]),
                'chars' => mb_strlen((string) $chunks[$idx]['content'], 'UTF-8'),
                'content' => (string) $chunks[$idx]['content'],
                'preview' => mb_substr(trim((string) $chunks[$idx]['content']), 0, 180, 'UTF-8'),
            ];
            if (count($phpRanked) >= 6) {
                break;
            }
        }

        // Top 6 chunks ranked purely by Cloudflare BGE-M3 Cosine Similarity
        $bgeRanked = [];
        if ($denseSimByIdx !== []) {
            $sortedDense = $denseSimByIdx;
            arsort($sortedDense);
            $bgePos = 0;
            foreach ($sortedDense as $idx => $sim) {
                if (! isset($chunks[$idx])) {
                    continue;
                }
                $bgePos++;
                $bgeRanked[] = [
                    'rank' => $bgePos,
                    'source' => (string) $chunks[$idx]['source'],
                    'title' => (string) ($chunkCleanTitles[$idx] ?? $chunks[$idx]['title']),
                    'cosine' => round((float) $sim, 4),
                    'bm25_score' => $bm25ByIdx[$idx] ?? 0.0,
                    'in_final' => isset($pickedKeys[$idx]),
                    'chars' => mb_strlen((string) $chunks[$idx]['content'], 'UTF-8'),
                    'content' => (string) $chunks[$idx]['content'],
                    'preview' => mb_substr(trim((string) $chunks[$idx]['content']), 0, 220, 'UTF-8'),
                ];
                if (count($bgeRanked) >= 6) {
                    break;
                }
            }
        }

        // Runner-up candidates (top 5 non-picked chunks by BM25)
        $runnerUps = [];
        foreach ($bm25ByIdx as $idx => $score) {
            if (isset($pickedKeys[$idx]) || ! isset($chunks[$idx])) {
                continue;
            }
            $runnerUps[] = [
                'source' => (string) $chunks[$idx]['source'],
                'title' => (string) ($chunkCleanTitles[$idx] ?? $chunks[$idx]['title']),
                'bm25_score' => $score,
                'chars' => mb_strlen((string) $chunks[$idx]['content'], 'UTF-8'),
                'preview' => mb_substr(trim((string) $chunks[$idx]['content']), 0, 180, 'UTF-8'),
            ];
            if (count($runnerUps) >= 5) {
                break;
            }
        }

        $origTokens = $this->estimateVietnameseTokens(mb_strlen($systemPrompt, 'UTF-8'));
        $pickedChars = array_sum(array_map(static fn (array $r): int => $r['chars'], $pickedRows));
        $qnaChars = array_sum(array_map(static fn (array $q): int => mb_strlen($q['question'].$q['answer'], 'UTF-8'), $selectedQna));
        $catalogChars = mb_strlen((string) ($index['catalog'] ?? ''), 'UTF-8');
        $compTokens = $this->estimateVietnameseTokens($pickedChars + $qnaChars + $catalogChars + 260);
        $savedPct = $origTokens > 0 ? max(0, (int) round((1 - ($compTokens / $origTokens)) * 100)) : 0;

        $uniqueFiles = array_values(array_unique(array_map(static fn (array $c): string => (string) ($c['source'] ?? ''), $chunks)));
        [$synonymGroups, $synonymHighlights] = $this->extractDomainSynonymHighlights($primaryUserQuery);

        return [
            'mode' => $mode,
            'index_version' => self::RAG_INDEX_CACHE_VERSION,
            'latency_ms' => round(($tEnd - $t0) * 1000, 2),
            'index_ms' => round(($tIndex - $t0) * 1000, 2),
            'rank_ms' => round(($tEnd - $tIndex) * 1000, 2),
            'kb_stats' => [
                'total_files' => count($uniqueFiles),
                'total_chunks' => count($chunks),
                'total_qna' => count(is_array($index['qna_items'] ?? null) ? $index['qna_items'] : []),
                'vocab_size' => count($vocab),
                'original_tokens' => $origTokens,
                'compressed_tokens' => $compTokens,
                'saved_pct' => $savedPct,
            ],
            'query_xray' => [
                'original_query' => $primaryUserQuery,
                'focused_clause' => $focusedClause,
                'retrieval_query' => $query,
                'is_contextual_followup' => $isContextual,
                'sub_queries' => $subQueries,
                'matched_skus' => $matchedSkus,
                'title_owners' => $titleOwners,
                'rare_terms' => $rareTerms,
                'synonym_groups' => $synonymGroups,
                'synonym_highlights' => $synonymHighlights,
                'oov_ratio' => $oovRatio,
                'top_dense_sim' => $topDenseSim,
            ],
            'picked_chunks' => $pickedRows,
            'php_ranked_chunks' => $phpRanked,
            'bge_ranked_chunks' => $bgeRanked,
            'runner_up_chunks' => $runnerUps,
            'picked_qna' => $selectedQna,
            'embedding_metrics' => $this->embeddings->getRunMetrics(),
        ];
    }

    /**
     * Extract non-boilerplate semantic synonym groups & highlight terms from VietnameseTextHelper (SSOT).
     *
     * @return array{0: list<array{matched_phrase: string, terms: list<string>}>, 1: list<string>}
     */
    private function extractDomainSynonymHighlights(string $query): array
    {
        $boilerplateSet = array_flip(self::GENERIC_BOILERPLATE_TOKENS);
        $queryNorm = ' '.$this->text->normalizeForSearch($query).' ';
        $groups = [];
        $flatTerms = [];

        foreach ($this->text->findMatchedSynonymGroups($query) as $hit) {
            $phrase = trim((string) ($hit['matched_phrase'] ?? ''));
            if ($phrase === '') {
                continue;
            }
            $phraseTokens = array_values(array_filter(explode(' ', $phrase), static fn (string $t): bool => $t !== ''));
            $hasSpecific = false;
            foreach ($phraseTokens as $pt) {
                if (strlen($pt) >= 3 && ! isset($boilerplateSet[$pt])) {
                    $hasSpecific = true;
                    break;
                }
            }
            if (! $hasSpecific) {
                continue;
            }

            $expanded = [];
            foreach ($hit['group'] as $syn) {
                $s = trim((string) $syn);
                if ($s === '' || $s === $phrase || strlen($s) < 3) {
                    continue;
                }
                if (str_contains($queryNorm, ' '.$s.' ')) {
                    continue;
                }
                $expanded[] = $s;
                $flatTerms[$s] = true;
            }

            if ($expanded !== []) {
                $groups[] = [
                    'matched_phrase' => $phrase,
                    'terms' => array_slice($expanded, 0, 10),
                ];
            }
        }

        $highlights = array_keys($flatTerms);
        usort($highlights, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return [$groups, array_slice($highlights, 0, 18)];
    }

    /**
     * Build a compact, DB-safe debug snapshot of PHP RAG, BGE-M3, and SSOT synonyms for Log Detail inspection.
     *
     * @param  array<string, mixed>  $index
     * @param  list<array{source: string, title: string, content: string}>  $selectedChunks
     * @param  list<array{question: string, answer: string}>  $selectedQna
     * @param  array<string, mixed>  $embedMetrics
     * @return array<string, mixed>
     */
    private function buildContextDebugSnapshot(
        string $primaryUserQuery,
        string $retrievalQuery,
        string $mode,
        array $index,
        array $selectedChunks,
        array $selectedQna,
        array $embedMetrics,
    ): array {
        [$synGroups, $synHighlights] = $this->extractDomainSynonymHighlights($primaryUserQuery);
        $chunks = is_array($index['chunks'] ?? null) ? $index['chunks'] : [];
        $cleanTitles = is_array($index['chunk_clean_titles'] ?? null) ? $index['chunk_clean_titles'] : [];

        $pickedIdxSet = [];
        $pickedRows = [];
        foreach ($selectedChunks as $pos => $ch) {
            $matchedIdx = null;
            foreach ($chunks as $idx => $orig) {
                if (($orig['source'] ?? '') === ($ch['source'] ?? '') && ($orig['content'] ?? '') === ($ch['content'] ?? '')) {
                    $matchedIdx = $idx;
                    $pickedIdxSet[$idx] = true;
                    break;
                }
            }
            $content = (string) ($ch['content'] ?? '');
            $pickedRows[] = [
                'rank' => $pos + 1,
                'source' => (string) ($ch['source'] ?? ''),
                'title' => (string) ($matchedIdx !== null ? ($cleanTitles[$matchedIdx] ?? $ch['title']) : ($ch['title'] ?? '')),
                'bm25_score' => $matchedIdx !== null ? round((float) ($this->lastSparseScoresByIdx[$matchedIdx] ?? 0.0), 2) : 0.0,
                'cosine' => ($matchedIdx !== null && isset($this->lastDenseSimByIdx[$matchedIdx])) ? round((float) $this->lastDenseSimByIdx[$matchedIdx], 4) : null,
                'chars' => mb_strlen($content, 'UTF-8'),
                'content' => mb_substr($content, 0, 1400, 'UTF-8'),
            ];
        }

        $bgeRows = [];
        $topDenseSim = null;
        if ($this->lastDenseSimByIdx !== []) {
            $sortedDense = $this->lastDenseSimByIdx;
            arsort($sortedDense);
            $topDenseSim = round((float) reset($sortedDense), 4);
            $rank = 0;
            foreach ($sortedDense as $idx => $sim) {
                if (! isset($chunks[$idx])) {
                    continue;
                }
                $rank++;
                $content = (string) ($chunks[$idx]['content'] ?? '');
                $bgeRows[] = [
                    'rank' => $rank,
                    'source' => (string) ($chunks[$idx]['source'] ?? ''),
                    'title' => (string) ($cleanTitles[$idx] ?? ($chunks[$idx]['title'] ?? '')),
                    'cosine' => round((float) $sim, 4),
                    'bm25_score' => round((float) ($this->lastSparseScoresByIdx[$idx] ?? 0.0), 2),
                    'in_final' => isset($pickedIdxSet[$idx]),
                    'chars' => mb_strlen($content, 'UTF-8'),
                    'content' => mb_substr($content, 0, 900, 'UTF-8'),
                ];
                if (count($bgeRows) >= 6) {
                    break;
                }
            }
        }

        return [
            'query' => $primaryUserQuery,
            'retrieval_query' => $retrievalQuery,
            'synonym_groups' => $synGroups,
            'synonym_highlights' => $synHighlights,
            'php_rag' => [
                'mode' => $mode,
                'picked_chunks' => $pickedRows,
                'picked_qna' => array_map(static fn (array $q): array => [
                    'question' => (string) ($q['question'] ?? ''),
                    'answer' => mb_substr((string) ($q['answer'] ?? ''), 0, 900, 'UTF-8'),
                ], $selectedQna),
            ],
            'bge_m3' => [
                'enabled' => (bool) config('cloudflare.dense_rag_enabled', true),
                'neurons' => round((float) ($embedMetrics['neurons'] ?? 0.0), 4),
                'api_calls' => (int) ($embedMetrics['api_calls'] ?? 0),
                'input_tokens' => (int) ($embedMetrics['input_tokens'] ?? 0),
                'chunk_cache_hits' => (int) ($embedMetrics['chunk_cache_hits'] ?? 0),
                'query_cache_hits' => (int) ($embedMetrics['query_cache_hits'] ?? 0),
                'key_name' => $embedMetrics['key_name'] ?? null,
                'top_dense_sim' => $topDenseSim,
                'top_chunks' => $bgeRows,
            ],
        ];
    }
}
