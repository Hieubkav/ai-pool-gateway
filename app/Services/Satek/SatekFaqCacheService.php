<?php

namespace App\Services\Satek;

use App\Models\AiFaqCache;
use App\Services\Nlp\LeadAndSummaryExtractor;
use App\Services\Nlp\VietnameseTextHelper;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SatekFaqCacheService
{
    private const ALIAS_TTL_SECONDS = 86400;

    private const MAX_PRUNE_PER_RUN = 2000;

    /** @var list<string> */
    private const EXTRA_POLITE_FILLERS = [
        'cho', 'hoi', 'vui', 'long', 'giup', 'voi', 'nhe', 'nha', 'nhi', 'duoc',
        'khong', 'ko', 'k', 'ad', 'shop', 'ban', 'minh', 'toi', 'em', 'anh', 'chi',
        'oi', 'a', 'da', 'vang', 'xin', 'chao', 'hello', 'hi', 'hey', 'please',
        'can', 'you', 'tell', 'me', 'about', 'what', 'are', 'is', 'the', 'of', 'do',
    ];

    /** @var list<string> Accented content words never dropped as polite fillers ("bán" sell != "bạn" you) */
    private const PROTECTED_ACCENTED_TOKENS = ['bán', 'bản'];

    public function __construct(
        private readonly VietnameseTextHelper $text,
        private readonly LeadAndSummaryExtractor $lead,
        private readonly SatekChatGuardService $guard,
        private readonly SatekCloudRagService $cloudRag,
        private readonly SatekHallucinationGuardService $hallucinationGuard,
        private readonly CloudflareRerankerService $reranker,
    ) {}

    /**
     * Check whether the latest user message is a stateless FAQ suitable for caching/lookup.
     * Supports BOTH Satek CRM JSON and non-Satek CDN Widgets (Bug 5c) and reads `normalized_user_message` (Bug 2).
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     */
    public function isCacheableQuestion(array $ctx, array $payload): bool
    {
        if (! config('cloudflare.faq_cache_enabled', true)) {
            return false;
        }

        $kbHash = (string) ($ctx['kb_hash'] ?? '');
        if ($kbHash === '' || (! ($ctx['is_satek'] ?? false) && trim((string) ($ctx['parsed']['system_prompt'] ?? '')) === '')) {
            return false;
        }

        if (! empty($ctx['has_media'])
            || ! empty($ctx['extracted_phone'])
            || ! empty($ctx['extracted_name'])
            || ! empty($ctx['is_prompt_injection'])) {
            return false;
        }

        $question = trim((string) ($ctx['normalized_user_message'] ?? $ctx['latest_user_message'] ?? ''));
        $len = mb_strlen($question, 'UTF-8');
        if ($len < 10 || $len > 220) {
            return false;
        }

        // Never cache ephemeral real-time queries (weather, current time, live gold/stock/lottery prices)
        if (preg_match('/(?:thời\s+tiết|trời\s+(?:có\s+)?(?:nắng|mưa|lạnh|nóng)|mấy\s+giờ\s+rồi|hôm\s+nay\s+(?:là\s+thứ|ngày\s+mấy|có\s+mưa|có\s+nắng)|giá\s+vàng\s+hôm\s+nay|tỷ\s+giá\s+hôm\s+nay|kết\s+quả\s+xổ\s+số|current\s+weather|what\s+time\s+is\s+it|weather\s+today)/ui', $question)) {
            return false;
        }

        // Never cache messages containing emails, long numbers (order IDs/phones), or URLs
        if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $question)
            || preg_match('/\d{6,}/', $question)
            || preg_match('/https?:\/\//i', $question)) {
            return false;
        }

        // Reject context-dependent follow-ups, complaints, personal state checks, or language-switch commands
        $contextDependentPatterns = [
            '/(?:cái\s+đó|gói\s+(?:đó|này|kia)|thì\s+sao|tiếp\s+đi|(?:tôi|mình|em|anh|chị)\s+nhớ|đã\s+cung\s+cấp|đã\s+gửi|đưa\s+sđt|đã\s+lưu\s+chưa|lưu\s+(?:sđt|số)\s+chưa|không\s+(?:được\s+)?thông\s+minh|tại\s+sao|vì\s+sao\s+bạn|chuyển\s+qua|trả\s+lời\s+bằng|còn\s+gói\s+kia|nói\s+rõ\s+hơn|như\s+vậy|ở\s+trên|vừa\s+rồi|lúc\s+nãy|nãy\s+(?:tôi|mình|em)\s+(?:nói|chọn)|nãy\s+giờ|đơn\s+hàng\s+của\s+tôi|mã\s+đơn|\bà\s+nhầm\b|\bnhầm\s+rồi\b|\bđổi\s+tên\b|\bsửa\s+tên\b|tên(?!\s+miền)\s+(?:của\s+)?(?:tôi|mình|em)\s+(?:là\s+)?gì|(?:tôi|mình|em)\s+tên(?!\s+miền)\s+(?:là\s+)?gì|(?:tôi|mình|em)\s+(?:có|dùng|xài|bán|làm|chọn|chốt|nâng|đổi)\b.{0,28}\b(?:gì|nào|nhiêu|mấy|trang|ngành|màu|ngân\s+sách|VAT|đa\s+ngôn\s+ngữ)|(?:màu(?:\s+web(?:site)?)?|ngành(?:\s+hàng)?|lĩnh\s+vực|sđt|số\s+(?:điện\s+thoại|đt)|ngân\s+sách)\s+(?:của\s+)?(?:tôi|mình|em|hiện\s+tại)|(?:bao\s+nhiêu|mấy)\s+trang\b|(?:còn\s+cần|có\s+cần)\s+đa\s+ngôn\s+ngữ|chốt\s+(?:đổi|gói|làm)|(?:tôi|mình|em)\s+(?:(?:nói|bảo)\s+)?thích\s+(?:màu|gì)|kiểm\s+tra\s+lại|tóm\s+tắt\s+(?:lại|giúp))/ui',
            '/^(?:còn|thế|vậy)\s+(?:gói|loại|bản|mẫu|phòng|căn)\s+(?:rẻ\s+nhất|cao\s+nhất|thấp\s+nhất|đắt\s+nhất|khác|nào)\b/ui',
            '/(?:\bwhy\s+didn|\bthat\s+one\b|\bthis\s+one\b|\bmy\s+order\b|\bmy\s+name\b|\bmy\s+phone\b|\bi\s+already\b|\byou\s+didn|\bswitch\s+to\b|\breply\s+in\b)/i',
        ];
        foreach ($contextDependentPatterns as $pattern) {
            if (preg_match($pattern, $question)) {
                return false;
            }
        }

        $tokens = $this->extractFaqTokens($question);

        return count($tokens) >= 3;
    }

    /**
     * F2 / F3 local 0ms lookup: Exact Canonical Hash + `faq_alias` pointer + strict token match (>= minSimilarity).
     * Never calls the external reranker (Semantic Cache promotion is unified into F4's 1-call Batch Reranker).
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     * @return array{body: array<string, mixed>, cache_id: int, similarity: float, match_type: string}|null
     */
    public function lookupLocalOnly(array $ctx, array $payload): ?array
    {
        return $this->lookup($ctx, $payload, allowSemanticRerank: false);
    }

    /**
     * Try to serve a strict-matched FAQ cached response for the exact knowledge-base hash & language.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     * @return array{body: array<string, mixed>, cache_id: int, similarity: float, match_type: string}|null
     */
    public function lookup(array $ctx, array $payload, bool $allowSemanticRerank = true): ?array
    {
        $kbHash = (string) ($ctx['kb_hash'] ?? '');
        $language = (string) ($ctx['language'] ?? 'vi');
        if ($kbHash === '' || ! config('cloudflare.faq_cache_enabled', true)) {
            return null;
        }

        // 0. Fast 0ms Alias Pointer lookup (maps raw typo/paraphrase -> canonical question_hash BEFORE 20B!)
        $rawLatest = trim((string) ($ctx['latest_user_message'] ?? ''));
        $aliasMatch = $this->lookupByAliasPointer($kbHash, $language, $rawLatest);
        if ($aliasMatch !== null) {
            $served = $this->serveMatchedCacheRow($aliasMatch, $ctx, $payload, 1.0, 'exact_alias', 0.0);
            if ($served !== null) {
                return $served;
            }
        }

        if (! $this->isCacheableQuestion($ctx, $payload)) {
            return null;
        }

        $question = trim((string) ($ctx['normalized_user_message'] ?? $rawLatest));
        $tokens = $this->extractFaqTokens($question);
        $canonical = implode(' ', $tokens);
        $questionHash = hash('sha256', $canonical);
        $corpusIndex = $this->cloudRag->getCorpusIndex($ctx);
        $queryEntities = $this->cloudRag->extractHighIdfEntities($question, $ctx, $corpusIndex);
        $querySpecTokens = $this->extractSpecTokens($question);
        $isMultiTopicOrCompare = count($this->cloudRag->decomposeQuery($question)) >= 2
            || (bool) preg_match('/(?:\bso\s+sánh\b|\bcompare\b|\bvs\.?\b|\bkhác\s+nhau\b)/ui', $question);
        $minSimilarity = max(0.5, min(1.0, (float) config('cloudflare.faq_cache_min_similarity', 0.88)));

        try {
            $now = now();

            // 1. Fast exact canonical hash lookup
            $exact = AiFaqCache::query()
                ->where('kb_hash', $kbHash)
                ->where('language', $language)
                ->where('question_hash', $questionHash)
                ->where(function ($q) use ($now): void {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                })
                ->first();

            $matched = $exact;
            $bestScore = $exact ? 1.0 : 0.0;
            $matchType = $exact ? 'exact' : 'token';
            $rerankNeurons = 0.0;

            // 2. Strict token similarity scan across recent/popular FAQs (uses precomputed $corpusIndex -> O(1) per row!)
            if (! $matched) {
                $candidates = AiFaqCache::query()
                    ->where('kb_hash', $kbHash)
                    ->where('language', $language)
                    ->where(function ($q) use ($now): void {
                        $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                    })
                    ->orderByDesc('hit_count')
                    ->orderByDesc('id')
                    ->limit(200)
                    ->get();

                $grayZone = [];
                $grayFloor = $queryEntities !== [] ? 0.22 : 0.40;

                foreach ($candidates as $candidate) {
                    $candTokens = is_array($candidate->question_tokens) ? $candidate->question_tokens : [];
                    if ($candTokens === []) {
                        continue;
                    }

                    $candRaw = (string) $candidate->question_raw;
                    $candSpecTokens = $this->extractSpecTokens($candRaw);
                    if ($querySpecTokens !== $candSpecTokens) {
                        continue;
                    }

                    $candEntities = $this->cloudRag->extractHighIdfEntities($candRaw, $ctx, $corpusIndex);
                    $exactEntityMatch = $queryEntities === $candEntities;

                    $candIsMultiOrCompare = count($this->cloudRag->decomposeQuery($candRaw)) >= 2
                        || (bool) preg_match('/(?:\bso\s+sánh\b|\bcompare\b|\bvs\.?\b|\bkhác\s+nhau\b)/ui', $candRaw);
                    if ($isMultiTopicOrCompare && (! $candIsMultiOrCompare || ! $exactEntityMatch)) {
                        continue;
                    }

                    $score = $this->computeTokenSimilarity($tokens, $candTokens);
                    if ($exactEntityMatch && $score >= $minSimilarity && $score > $bestScore) {
                        $bestScore = $score;
                        $matched = $candidate;
                        $matchType = 'token';

                        continue;
                    }

                    if ($allowSemanticRerank) {
                        $semanticEntityCompatible = $exactEntityMatch || (
                            ! $isMultiTopicOrCompare
                            && ! $candIsMultiOrCompare
                            && $queryEntities !== []
                            && $candEntities !== []
                            && abs(count($queryEntities) - count($candEntities)) <= 1
                            && $this->computeEntityOverlap($queryEntities, $candEntities) >= 0.75
                        );

                        if ($semanticEntityCompatible && $score >= $grayFloor && $score < $minSimilarity) {
                            $grayZone[] = [
                                'model' => $candidate,
                                'question' => $candRaw,
                                'token_score' => $score,
                            ];
                        }
                    }
                }

                // 2b. Standalone Semantic FAQ Cache promotion (used only when FastRouter is explicitly disabled)
                if (
                    $allowSemanticRerank
                    && ! $matched
                    && $grayZone !== []
                    && config('cloudflare.faq_cache_reranker_enabled', true)
                    && $this->reranker->isEnabled()
                ) {
                    usort($grayZone, static fn (array $a, array $b): int => $b['token_score'] <=> $a['token_score']);
                    $topGray = array_slice($grayZone, 0, 5);
                    $grayQuestions = array_map(static fn (array $row): string => $row['question'], $topGray);

                    $reranked = $this->reranker->rerank($question, $grayQuestions, 1);
                    $rerankNeurons = $reranked['neurons'];
                    $topHit = $reranked['results'][0] ?? null;
                    $rerankThreshold = max(0.5, min(1.0, (float) config('cloudflare.faq_cache_reranker_threshold', 0.86)));

                    if (is_array($topHit) && $topHit['score'] >= $rerankThreshold && isset($topGray[$topHit['id']])) {
                        $matched = $topGray[$topHit['id']]['model'];
                        $bestScore = $topHit['score'];
                        $matchType = 'semantic';
                    }
                }
            }

            if (! $matched) {
                return null;
            }

            return $this->serveMatchedCacheRow($matched, $ctx, $payload, $bestScore, $matchType, $rerankNeurons);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * F4 Unified Batch Reranker helper: collect up to `$maxTotal` (default 10) spec-safe & entity-compatible
     * FAQ Cache candidates = Top-5 by token similarity + Top-5 by `hit_count` (deduped) so even
     * 0%-lexical-overlap paraphrases enter the unified 48-slot cross-encoder batch!
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     * @return list<array{model: AiFaqCache, question: string}>
     */
    public function collectSemanticCandidates(array $ctx, array $payload, int $maxTotal = 10): array
    {
        if (! config('cloudflare.faq_cache_reranker_enabled', true) || ! $this->isCacheableQuestion($ctx, $payload)) {
            return [];
        }

        $kbHash = (string) ($ctx['kb_hash'] ?? '');
        $language = (string) ($ctx['language'] ?? 'vi');
        $question = trim((string) ($ctx['normalized_user_message'] ?? $ctx['latest_user_message'] ?? ''));
        if ($kbHash === '' || $question === '') {
            return [];
        }

        $tokens = $this->extractFaqTokens($question);
        $corpusIndex = $this->cloudRag->getCorpusIndex($ctx);
        $queryEntities = $this->cloudRag->extractHighIdfEntities($question, $ctx, $corpusIndex);
        $querySpecTokens = $this->extractSpecTokens($question);
        $isMultiTopicOrCompare = count($this->cloudRag->decomposeQuery($question)) >= 2
            || (bool) preg_match('/(?:\bso\s+sánh\b|\bcompare\b|\bvs\.?\b|\bkhác\s+nhau\b)/ui', $question);

        try {
            $now = now();
            $rows = AiFaqCache::query()
                ->where('kb_hash', $kbHash)
                ->where('language', $language)
                ->where(function ($q) use ($now): void {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                })
                ->orderByDesc('hit_count')
                ->orderByDesc('id')
                ->limit(150)
                ->get();

            if ($rows->isEmpty()) {
                return [];
            }

            $compatible = [];
            foreach ($rows as $candidate) {
                $candRaw = trim((string) $candidate->question_raw);
                if ($candRaw === '') {
                    continue;
                }

                // Pin 1 & 2: strict 2-way match on numeric durations & SKU codes
                if ($querySpecTokens !== $this->extractSpecTokens($candRaw)) {
                    continue;
                }

                // Pin 3: entity & multi-topic compatibility (O(1) via cached corpusIndex)
                $candEntities = $this->cloudRag->extractHighIdfEntities($candRaw, $ctx, $corpusIndex);
                $exactEntityMatch = $queryEntities === $candEntities;
                $candIsMultiOrCompare = count($this->cloudRag->decomposeQuery($candRaw)) >= 2
                    || (bool) preg_match('/(?:\bso\s+sánh\b|\bcompare\b|\bvs\.?\b|\bkhác\s+nhau\b)/ui', $candRaw);

                if ($isMultiTopicOrCompare && (! $candIsMultiOrCompare || ! $exactEntityMatch)) {
                    continue;
                }

                $entityCompatible = $exactEntityMatch || (
                    ! $isMultiTopicOrCompare
                    && ! $candIsMultiOrCompare
                    && (
                        ($queryEntities === [] && $candEntities === [])
                        || (
                            $queryEntities !== []
                            && $candEntities !== []
                            && abs(count($queryEntities) - count($candEntities)) <= 1
                            && $this->computeEntityOverlap($queryEntities, $candEntities) >= 0.75
                        )
                    )
                );

                if (! $entityCompatible) {
                    continue;
                }

                $candTokens = is_array($candidate->question_tokens) ? $candidate->question_tokens : [];
                $tokenScore = $candTokens !== [] ? $this->computeTokenSimilarity($tokens, $candTokens) : 0.0;

                $compatible[] = [
                    'id' => (int) $candidate->id,
                    'model' => $candidate,
                    'question' => $candRaw,
                    'token_score' => $tokenScore,
                    'hit_count' => (int) $candidate->hit_count,
                ];
            }

            if ($compatible === []) {
                return [];
            }

            $half = max(1, (int) floor($maxTotal / 2));

            // Bucket A: Top-5 by lexical token similarity
            $byToken = $compatible;
            usort($byToken, static fn (array $a, array $b): int => $b['token_score'] <=> $a['token_score'] ?: $b['hit_count'] <=> $a['hit_count']);

            // Bucket B: Top-5 by popularity (hit_count) — catches 0%-lexical-overlap paraphrases!
            $byPopular = $compatible;
            usort($byPopular, static fn (array $a, array $b): int => $b['hit_count'] <=> $a['hit_count'] ?: $b['id'] <=> $a['id']);

            $picked = [];
            foreach (array_slice($byToken, 0, $half) as $row) {
                $picked[$row['id']] = ['model' => $row['model'], 'question' => $row['question']];
            }
            foreach ($byPopular as $row) {
                if (count($picked) >= $maxTotal) {
                    break;
                }
                if (! isset($picked[$row['id']])) {
                    $picked[$row['id']] = ['model' => $row['model'], 'question' => $row['question']];
                }
            }

            return array_values($picked);
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * Validate, audit, apply 0ms Wrapper (name/register/CTA), update hit metrics & alias pointer,
     * and build the final response body for any matched `AiFaqCache` row.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     * @return array{body: array<string, mixed>, cache_id: int, similarity: float, match_type: string}|null
     */
    public function serveMatchedCacheRow(
        AiFaqCache $matched,
        array $ctx,
        array $payload,
        float $score,
        string $matchType,
        float $neurons = 0.0,
    ): ?array {
        $replyClean = trim((string) $matched->reply_clean);
        if ($replyClean === '') {
            return null;
        }

        // Self-healing audit: purge stale/poisoned cache row with personal greeting or refusal text
        if ($this->hasPersonalizedGreeting($replyClean) || $this->isRefusalOrNoInfoReply($replyClean)) {
            $matched->delete();

            return null;
        }

        if ($this->hallucinationGuard->isEnabled()) {
            $sourceText = (string) ($ctx['parsed']['system_prompt'] ?? '');
            $audit = $this->hallucinationGuard->auditReply($replyClean, $sourceText);
            if (! $audit['ok']) {
                $matched->delete();

                return null;
            }
        }

        // Same-session anti-robot bypass: if this cached answer is nearly identical to the bot's
        // immediately preceding reply in the same chat, bypass cache so the LLM can rephrase/elaborate!
        $lastAssistant = trim((string) ($ctx['parsed']['last_assistant_message'] ?? ''));
        if ($lastAssistant !== '' && $this->isRepeatingLastAssistantReply($replyClean, $lastAssistant)) {
            return null;
        }

        // 0ms Wrapper: CTA strip (if phone known) + register/style hygiene + subtle name personalization (DB row stays pure!)
        $wrappedReply = $this->applyZeroMsWrapper($replyClean, $ctx);

        $now = now();
        $matched->increment('hit_count');
        $matched->forceFill(['last_hit_at' => $now])->save();

        // Write raw-message alias pointer so future identical typos/paraphrases hit F2 in 0ms before 20B!
        $rawLatest = trim((string) ($ctx['latest_user_message'] ?? ''));
        if ($rawLatest !== '' && is_string($matched->question_hash) && $matched->question_hash !== '') {
            $this->storeAlias($ctx, $rawLatest, $matched->question_hash);
        }

        $question = trim((string) ($ctx['normalized_user_message'] ?? $rawLatest));
        $summary = $this->lead->buildSummary(
            previousSummary: $ctx['previous_summary'] ?? null,
            knownName: $ctx['effective_name'] ?? null,
            knownPhone: $ctx['effective_phone'] ?? null,
            extractedName: null,
            extractedPhone: null,
            latestUserMessage: $question,
            replyTopic: (string) ($matched->topic ?: mb_substr($question, 0, 80, 'UTF-8')),
        );

        $content = ! empty($ctx['expects_satek_json'])
            ? $this->formatSatekJson($wrappedReply, $summary, $payload['response_format'] ?? null)
            : $wrappedReply;

        return [
            'cache_id' => $matched->id,
            'similarity' => round($score, 4),
            'match_type' => $matchType,
            'body' => [
                'id' => 'chatcmpl-faq-cache-'.$matched->id.'-'.bin2hex(random_bytes(4)),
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
            ],
        ];
    }

    /**
     * Persist a clean, reusable FAQ answer after a successful upstream AI completion (supports both Satek JSON and Widget plain text).
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $responseBody
     */
    public function storeFromResponseBody(array $ctx, array $payload, array $responseBody): void
    {
        if (! $this->isCacheableQuestion($ctx, $payload)) {
            return;
        }

        $rawContent = $responseBody['choices'][0]['message']['content'] ?? null;
        if (! is_string($rawContent) || trim($rawContent) === '') {
            return;
        }

        $replyRaw = null;
        if (! empty($ctx['expects_satek_json'])) {
            $decoded = $this->guard->decodeJsonContent($rawContent);
            if (! is_array($decoded) || ! is_string($decoded['reply'] ?? null)) {
                return;
            }
            $replyRaw = $decoded['reply'];
        } else {
            $replyRaw = trim($rawContent);
        }

        $replyClean = $this->guard->stripContactAskCta($replyRaw);
        $replyLen = mb_strlen($replyClean, 'UTF-8');
        if ($replyLen < 40 || $replyLen > 3500 || preg_match('/[,;:]\s*$/u', $replyClean) === 1) {
            return;
        }

        if ($this->isRefusalOrNoInfoReply($replyClean)) {
            return;
        }

        if ($this->containsPersonalCustomerReference($replyClean, $ctx) || $this->hasPersonalizedGreeting($replyClean)) {
            return;
        }

        $rawLatest = trim((string) ($ctx['latest_user_message'] ?? ''));
        $question = trim((string) ($ctx['normalized_user_message'] ?? $rawLatest));
        $kbHash = (string) ($ctx['kb_hash'] ?? '');
        $language = (string) ($ctx['language'] ?? 'vi');
        $tokens = $this->extractFaqTokens($question);
        if ($kbHash === '' || count($tokens) < 3) {
            return;
        }

        $canonical = implode(' ', $tokens);
        $questionHash = hash('sha256', $canonical);
        $ttlDays = max((int) config('cloudflare.faq_cache_ttl_days', 7), 1);

        try {
            AiFaqCache::query()->updateOrCreate(
                [
                    'kb_hash' => $kbHash,
                    'language' => $language,
                    'question_hash' => $questionHash,
                ],
                [
                    'question_raw' => $question,
                    'question_normalized' => mb_substr($canonical, 0, 500, 'UTF-8'),
                    'question_tokens' => $tokens,
                    'reply_clean' => $replyClean,
                    'topic' => mb_substr($question, 0, 160, 'UTF-8'),
                    'expires_at' => now()->addDays($ttlDays),
                ]
            );

            // If 20B normalized a raw typo/accentless string, also save alias pointer so next hit skips 20B!
            if ($rawLatest !== '' && mb_strtolower($rawLatest, 'UTF-8') !== mb_strtolower($question, 'UTF-8')) {
                $this->storeAlias($ctx, $rawLatest, $questionHash);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Store a lightweight 24h alias pointer mapping a raw query hash -> canonical FAQ `question_hash`.
     *
     * @param  array<string, mixed>  $ctx
     */
    public function storeAlias(array $ctx, string $rawQuestion, string $canonicalQuestionHash): void
    {
        $kbHash = (string) ($ctx['kb_hash'] ?? '');
        $language = (string) ($ctx['language'] ?? 'vi');
        $cleanRaw = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $rawQuestion) ?? $rawQuestion), 'UTF-8');
        if ($kbHash === '' || $cleanRaw === '' || $canonicalQuestionHash === '') {
            return;
        }

        try {
            Cache::put($this->aliasCacheKey($kbHash, $language, $cleanRaw), $canonicalQuestionHash, self::ALIAS_TTL_SECONDS);
        } catch (Throwable) {
            // Non-fatal
        }
    }

    /**
     * Physically delete expired FAQ cache rows and enforce the configured max row cap (bounded at 2000/run).
     * Invoked solely by `GatewayMaintenanceService` on the 6-hour deferred maintenance cycle (Bug 5a).
     */
    public function pruneNow(): int
    {
        $deleted = 0;

        $expiredIds = AiFaqCache::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->limit(self::MAX_PRUNE_PER_RUN)
            ->pluck('id');

        if ($expiredIds->isNotEmpty()) {
            $deleted += (int) AiFaqCache::query()->whereIn('id', $expiredIds)->delete();
        }

        $maxRows = max(100, (int) config('cloudflare.faq_cache_max_rows', 5000));
        $total = AiFaqCache::query()->count();

        if ($total > $maxRows) {
            $overflow = min($total - $maxRows, self::MAX_PRUNE_PER_RUN);
            $staleIds = AiFaqCache::query()
                ->orderByRaw('COALESCE(last_hit_at, created_at) ASC')
                ->orderBy('id')
                ->limit($overflow)
                ->pluck('id');

            if ($staleIds->isNotEmpty()) {
                $deleted += (int) AiFaqCache::query()->whereIn('id', $staleIds)->delete();
            }
        }

        return $deleted;
    }

    /**
     * 0ms Wrapper: personalizes register/style/CTA/name deterministically without burning LLM tokens.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function applyZeroMsWrapper(string $replyClean, array $ctx): string
    {
        $wrapped = $replyClean;

        if (! empty($ctx['effective_phone'])) {
            $wrapped = $this->guard->stripContactAskCta($wrapped);
        }

        $wrapped = $this->guard->enforceStyleAndRegisterPostGuard($wrapped, $ctx);

        // Subtle name greeting when customer name is known and style is not `direct`
        $name = is_string($ctx['effective_name'] ?? null) ? trim($ctx['effective_name']) : '';
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $style = (string) ($parsed['response_style'] ?? 'friendly');
        $register = (string) ($parsed['pronoun_register'] ?? 'warm');

        if ($name !== ''
            && $style !== 'direct'
            && ($ctx['language'] ?? 'vi') !== 'en'
            && mb_stripos($wrapped, $name, 0, 'UTF-8') === false
            && preg_match('/^\s*(?:chào|xin\s+chào|kính\s+chào|dạ\s+chào)/ui', $wrapped) !== 1) {
            $salutation = match ($register) {
                'formal_corp' => "Kính chào Quý khách {$name},",
                'formal_peer' => "Chào {$name},",
                'casual' => "Chào {$name} nha,",
                default => "Dạ chào anh/chị {$name},",
            };
            $wrapped = $salutation."\n".$wrapped;
        }

        return $wrapped;
    }

    private function isRepeatingLastAssistantReply(string $candidateReply, string $lastAssistant): bool
    {
        $normCand = $this->text->normalizeForSearch($candidateReply);
        $normPrev = $this->text->normalizeForSearch($lastAssistant);
        if ($normCand === '' || $normPrev === '') {
            return false;
        }

        if ($normCand === $normPrev) {
            return true;
        }

        $prefixCand = substr($normCand, 0, 120);
        $prefixPrev = substr($normPrev, 0, 120);
        if (strlen($prefixCand) >= 50 && $prefixCand === $prefixPrev) {
            return true;
        }

        similar_text(substr($normCand, 0, 400), substr($normPrev, 0, 400), $percent);

        return $percent >= 88.0;
    }

    private function lookupByAliasPointer(string $kbHash, string $language, string $rawLatest): ?AiFaqCache
    {
        $cleanRaw = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $rawLatest) ?? $rawLatest), 'UTF-8');
        if ($cleanRaw === '' || mb_strlen($cleanRaw, 'UTF-8') < 8) {
            return null;
        }

        try {
            $targetHash = Cache::get($this->aliasCacheKey($kbHash, $language, $cleanRaw));
            if (! is_string($targetHash) || $targetHash === '') {
                return null;
            }

            $now = now();

            return AiFaqCache::query()
                ->where('kb_hash', $kbHash)
                ->where('language', $language)
                ->where('question_hash', $targetHash)
                ->where(function ($q) use ($now): void {
                    $q->whereNull('expires_at')->orWhere('expires_at', '>', $now);
                })
                ->first();
        } catch (Throwable) {
            return null;
        }
    }

    private function aliasCacheKey(string $kbHash, string $language, string $cleanRaw): string
    {
        return 'faq_alias:'.hash('sha256', $kbHash.'|'.$language.'|'.$cleanRaw);
    }

    private function isRefusalOrNoInfoReply(string $replyClean): bool
    {
        return (bool) preg_match(
            '/(?:chưa\s+có\s+dữ\s+liệu|không\s+có\s+thông\s+tin|chưa\s+có\s+thông\s+tin|chưa\s+(?:được\s+)?công\s+bố|không\s+(?:được\s+)?công\s+bố|không\s+công\s+khai|hiện\s+trợ\s+lý\s+ai\s+chưa\s+trả\s+lời|ngoài\s+phạm\s+vi\s+(?:hỗ\s+trợ|dịch\s+vụ)|xin\s+lỗi[^\r\n]{0,60}(?:không\s+(?:thể\s+)?hỗ\s+trợ|không\s+cung\s+cấp|chỉ\s+hỗ\s+trợ\s+(?:các\s+)?(?:vấn\s+đề|nội\s+dung|thông\s+tin|sản\s+phẩm|dịch\s+vụ|câu\s+hỏi))|chưa\s+được\s+niêm\s+yết|không\s+có\s+gói|chưa\s+có\s+gói|không\s+cung\s+cấp\s+(?:gói|dịch\s+vụ|sản\s+phẩm)|không\s+tồn\s+tại\s+trong\s+danh\s+mục|không\s+nằm\s+trong\s+danh\s+mục|không\s+có\s+trong\s+bảng\s+giá|do\s+not\s+offer|does\s+not\s+contain|not\s+available\s+in\s+our|no\s+information\s+available|currently\s+do\s+not\s+have|not\s+listed\s+in\s+our|not\s+publicly\s+(?:listed|posted|disclosed)|only\s+(?:support|assist)\s+(?:with\s+)?(?:questions|issues|topics)\s+(?:about|related))/ui',
            $replyClean
        );
    }

    /**
     * Detect whether a reply contains the active customer's personal phone number or name.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function containsPersonalCustomerReference(string $replyClean, array $ctx): bool
    {
        $customerPhone = is_string($ctx['effective_phone'] ?? null)
            ? (preg_replace('/\D+/', '', $ctx['effective_phone']) ?? '')
            : '';
        if ($customerPhone !== '' && strlen($customerPhone) >= 9) {
            $replyDigits = preg_replace('/\D+/', '', $replyClean) ?? '';
            if (str_contains($replyDigits, $customerPhone)) {
                return true;
            }
        }

        $customerName = is_string($ctx['effective_name'] ?? null) ? trim($ctx['effective_name']) : '';
        if ($customerName !== '' && mb_strlen($customerName, 'UTF-8') >= 2) {
            if (mb_stripos($replyClean, $customerName, 0, 'UTF-8') !== false) {
                return true;
            }

            $asciiName = $this->text->normalizeForSearch($customerName);
            $asciiReply = $this->text->normalizeForSearch($replyClean);
            if (mb_strlen($asciiName, 'UTF-8') >= 4 && str_contains(' '.$asciiReply.' ', ' '.$asciiName.' ')) {
                return true;
            }

            $nameParts = preg_split('/\s+/u', $customerName) ?: [];
            $givenName = count($nameParts) > 1 ? trim((string) end($nameParts)) : '';
            $givenAscii = $givenName !== '' ? $this->text->normalizeForSearch($givenName) : '';
            $genericPronouns = ['anh', 'chi', 'em', 'ban', 'toi', 'minh'];

            if ($givenName !== '' && mb_strlen($givenName, 'UTF-8') >= 2 && ! in_array($givenAscii, $genericPronouns, true)) {
                $escaped = preg_quote($givenName, '/');
                if (preg_match('/(?:(?:chào|hi|hello|dear|anh|chị|bạn|cảm\s+ơn)\s+(?:(?:anh|chị|bạn)\s+)?'.$escaped.'\b|\b'.$escaped.'\s+(?:ạ|nhé|nha|ơi)\b)/ui', $replyClean)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function hasPersonalizedGreeting(string $replyClean): bool
    {
        if (preg_match('/^\s*(?:-\s*)?(?:\*{1,2})?(\p{Lu}[\p{L}]+(?:\s+\p{Lu}[\p{L}]+){0,2})(?:\*{1,2})?\s+(?:ạ|ơi)\b/u', $replyClean, $direct)) {
            $directAscii = $this->text->normalizeForSearch(trim((string) $direct[1]));
            if (! in_array($directAscii, ['anh', 'chi', 'em', 'ban', 'quy khach', 'shop', 'ad'], true)) {
                return true;
            }
        }

        if (! preg_match('/^\s*(?:-\s*)?(?:\*{1,2})?(?:hi|hello|dear|chào(?:\s+(?:anh|chị|bạn))?)\s+([^\r\n,!?.:*]{2,30})(?:\*{1,2})?\s*[,!:.\-]/ui', $replyClean, $m)) {
            return false;
        }

        $target = trim((string) $m[1]);
        $asciiTarget = $this->text->normalizeForSearch($target);
        $genericTargets = [
            'ban', 'anh', 'chi', 'em', 'anh chi', 'quy khach', 'quy khach hang',
            'khach hang', 'shop', 'there', 'everyone', 'all', 'friend',
        ];

        if ($asciiTarget === '' || in_array($asciiTarget, $genericTargets, true)) {
            return false;
        }

        return (bool) preg_match('/^\p{Lu}[\p{L}]+(?:\s+\p{Lu}[\p{L}]+){0,2}$/u', $target);
    }

    /**
     * Extract numeric durations/specs, generic alphanumeric SKU codes, tier names, and TLD extensions.
     *
     * @return list<string>
     */
    private function extractSpecTokens(string $text): array
    {
        $low = $this->text->stripAccents($text);
        $specs = [];

        if (preg_match_all('/\b([a-z]{2,14})\s*(\d{1,3})\b/i', $low, $skuMatches, PREG_SET_ORDER)) {
            $nonSkuUnits = ['nam', 'thang', 'ngay', 'tuan', 'gio', 'phut', 'lan', 'trang', 'buoi', 'year', 'years', 'month', 'months', 'day', 'days', 'top', 'muc', 'buoc', 'cap', 'so', 'goi', 'tu', 'sau', 'hon', 'duoi', 'tren', 'tam', 'khoang', 'mat', 'den', 'voi', 'cho', 'tai'];
            foreach ($skuMatches as $sm) {
                $prefix = strtolower($sm[1]);
                if (! in_array($prefix, $nonSkuUnits, true)) {
                    $specs[] = 'sku:'.$prefix.$sm[2];
                }
            }
        }

        if (preg_match_all('/\b(\d+(?:[.,]\d+)?)\s*(nam|thang|ngay|tuan|gio|gb|tb|mb|vcpu|cpu|ram|core|user|trang|lan|%|k|tr|trieu|m|usd|years?|months?|days?)\b/i', $low, $unitMatches, PREG_SET_ORDER)) {
            foreach ($unitMatches as $um) {
                $num = str_replace(',', '.', $um[1]);
                $unit = rtrim(strtolower($um[2]), 's');
                $specs[] = 'qty:'.$num.'_'.$unit;
            }
        }

        if (preg_match_all('/\b\d+(?:[.,]\d+)?(?:gb|tb|mb|vcpu|cpu|core|user|k|tr|trieu|m)?\b|\.(?:com\.vn|vn|com|net|org|io|ai)\b|\b(?:starter|basic|pro|business|enterprise|unlimited|gold|platinum|premium|wildcard)\b/i', $low, $m)) {
            foreach ($m[0] as $hit) {
                $specs[] = strtolower(trim($hit));
            }
        }

        $specs = array_values(array_unique($specs));
        sort($specs);

        return $specs;
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private function computeEntityOverlap(array $a, array $b): float
    {
        $setA = array_values(array_unique($a));
        $setB = array_values(array_unique($b));
        $union = count(array_unique(array_merge($setA, $setB)));
        if ($union === 0) {
            return 0.0;
        }

        return count(array_intersect($setA, $setB)) / $union;
    }

    /**
     * Extract canonical FAQ tokens while preserving accented content words ("bán" != "bạn") (Bug 3).
     *
     * @return list<string>
     */
    private function extractFaqTokens(string $question): array
    {
        $hasAccentedBan = preg_match('/\b(?:bán|bản)\b/iu', $question) === 1;
        $rawTokens = $this->text->tokenize($question, true);
        $filtered = [];

        foreach ($rawTokens as $tok) {
            if ($tok === 'ban' && $hasAccentedBan) {
                $filtered[] = $tok;

                continue;
            }
            if (in_array($tok, self::EXTRA_POLITE_FILLERS, true)) {
                continue;
            }
            $filtered[] = $tok;
        }

        foreach ($this->extractSpecTokens($question) as $specTok) {
            if (str_starts_with($specTok, 'sku:') || str_starts_with($specTok, 'qty:')) {
                $filtered[] = $specTok;
            }
        }

        $unique = array_values(array_unique($filtered));
        sort($unique);

        return $unique;
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private function computeTokenSimilarity(array $a, array $b): float
    {
        $setA = array_values(array_unique($a));
        $setB = array_values(array_unique($b));

        if ($setA === [] || $setB === []) {
            return 0.0;
        }

        $intersection = count(array_intersect($setA, $setB));
        $union = count(array_unique(array_merge($setA, $setB)));
        $jaccard = $union > 0 ? ($intersection / $union) : 0.0;
        $dice = (2 * $intersection) / (count($setA) + count($setB));

        return ($jaccard + $dice) / 2.0;
    }

    /**
     * @param  array<string, mixed>|null  $responseFormat
     */
    private function formatSatekJson(string $replyText, ?string $summary, ?array $responseFormat): string
    {
        $properties = is_array($responseFormat)
            ? ($responseFormat['json_schema']['schema']['properties'] ?? null)
            : null;

        if (is_array($properties) && $properties !== []) {
            $structured = [];
            foreach (array_keys($properties) as $key) {
                $structured[(string) $key] = match ((string) $key) {
                    'reply' => $replyText,
                    'summary' => $summary,
                    'name', 'phone' => null,
                    default => null,
                };
            }

            return json_encode($structured, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
        }

        return json_encode([
            'name' => null,
            'phone' => null,
            'summary' => $summary,
            'reply' => $replyText,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '{}';
    }
}
