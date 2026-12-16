<?php

namespace App\Services\Satek;

use App\Models\AiFaqCache;
use App\Services\Nlp\LeadAndSummaryExtractor;
use App\Services\Nlp\VietnameseTextHelper;
use Illuminate\Support\Facades\Cache;
use Throwable;

class SatekFaqCacheService
{
    /** @var list<string> */
    private const EXTRA_POLITE_FILLERS = [
        'cho', 'hoi', 'vui', 'long', 'giup', 'voi', 'nhe', 'nha', 'nhi', 'duoc',
        'khong', 'ko', 'k', 'ad', 'shop', 'ban', 'minh', 'toi', 'em', 'anh', 'chi',
        'oi', 'a', 'da', 'vang', 'xin', 'chao', 'hello', 'hi', 'hey', 'please',
        'can', 'you', 'tell', 'me', 'about', 'what', 'are', 'is', 'the', 'of', 'do',
    ];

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
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     */
    public function isCacheableQuestion(array $ctx, array $payload): bool
    {
        if (! config('cloudflare.faq_cache_enabled', true)) {
            return false;
        }

        if (! ($ctx['is_satek'] ?? false) || ! ($ctx['expects_satek_json'] ?? false)) {
            return false;
        }

        if (! empty($ctx['has_media']) || ! empty($ctx['extracted_phone']) || ! empty($ctx['extracted_name']) || ! empty($ctx['is_prompt_injection'])) {
            return false;
        }

        $question = trim((string) ($ctx['latest_user_message'] ?? ''));
        $len = mb_strlen($question, 'UTF-8');
        if ($len < 12 || $len > 220) {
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
     * Try to serve a strict-matched FAQ cached response for the exact knowledge-base hash & language.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     * @return array{body: array<string, mixed>, cache_id: int, similarity: float}|null
     */
    public function lookup(array $ctx, array $payload): ?array
    {
        if (! $this->isCacheableQuestion($ctx, $payload)) {
            return null;
        }

        $question = trim((string) ($ctx['normalized_user_message'] ?? $ctx['latest_user_message'] ?? ''));
        $kbHash = (string) ($ctx['kb_hash'] ?? '');
        $language = (string) ($ctx['language'] ?? 'vi');
        if ($kbHash === '') {
            return null;
        }

        $tokens = $this->extractFaqTokens($question);
        $canonical = implode(' ', $tokens);
        $questionHash = hash('sha256', $canonical);
        $queryEntities = $this->cloudRag->extractHighIdfEntities($question, $ctx);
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

            // 2. Strict similarity scan across recent/popular FAQs for same kb_hash + language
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

                    // Pin 1 & Pin 2 (N1): Strict 2-way match on numeric durations (2 năm ≠ 3 năm) & alphanumeric SKUs (Web1 ≠ Web2 ≠ Web3)
                    $candRaw = (string) $candidate->question_raw;
                    $candSpecTokens = $this->extractSpecTokens($candRaw);
                    if ($querySpecTokens !== $candSpecTokens) {
                        continue;
                    }

                    // Pin 3 (N1): Symmetric high-IDF entity guard + multi-topic/comparison isolation
                    $candEntities = $this->cloudRag->extractHighIdfEntities($candRaw, $ctx);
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

                    // Semantic gray-zone eligibility: symmetric Jaccard >= 0.75 (never asymmetric containment!) so 3-topic/unrelated topics never collide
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

                // 2b. Semantic FAQ Cache promotion via @cf/baai/bge-reranker-base for paraphrased gray-zone candidates
                if (
                    ! $matched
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

            $replyClean = trim((string) $matched->reply_clean);
            if ($replyClean === '') {
                return null;
            }

            // Always apply latest CTA stripper on read when the customer already provided a phone number
            if (! empty($ctx['effective_phone'])) {
                $replyClean = $this->guard->stripContactAskCta($replyClean);
            }

            // Self-healing audit: purge any stale/poisoned cache row with ungrounded prices/URLs, personal greeting, or refusal text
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

            $matched->increment('hit_count');
            $matched->forceFill(['last_hit_at' => $now])->save();

            $summary = $this->lead->buildSummary(
                previousSummary: $ctx['previous_summary'] ?? null,
                knownName: $ctx['effective_name'] ?? null,
                knownPhone: $ctx['effective_phone'] ?? null,
                extractedName: null,
                extractedPhone: null,
                latestUserMessage: $question,
                replyTopic: (string) ($matched->topic ?: mb_substr($question, 0, 80, 'UTF-8')),
            );

            $content = $this->formatSatekJson($replyClean, $summary, $payload['response_format'] ?? null);

            return [
                'cache_id' => $matched->id,
                'similarity' => round($bestScore, 4),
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
                        'neurons' => round($rerankNeurons, 4),
                    ],
                ],
            ];
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Persist a clean, reusable FAQ answer after a successful upstream AI completion.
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

        $decoded = $this->guard->decodeJsonContent($rawContent);
        if (! is_array($decoded) || ! is_string($decoded['reply'] ?? null)) {
            return;
        }

        $replyClean = $this->guard->stripContactAskCta($decoded['reply']);
        $replyLen = mb_strlen($replyClean, 'UTF-8');
        if ($replyLen < 40 || $replyLen > 3500 || preg_match('/[,;:]\s*$/u', $replyClean) === 1) {
            return;
        }

        // Skip generic error / refusal / "no package" replies so bad or non-reusable answers are never cached
        if ($this->isRefusalOrNoInfoReply($replyClean)) {
            return;
        }

        // Security PII guard: NEVER cache a reply that echoes a customer's personal phone, name, or personalized greeting
        if ($this->containsPersonalCustomerReference($replyClean, $ctx) || $this->hasPersonalizedGreeting($replyClean)) {
            return;
        }

        $question = trim((string) ($ctx['normalized_user_message'] ?? $ctx['latest_user_message'] ?? ''));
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

            $this->maybePrune();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Physically delete expired FAQ cache rows and enforce the configured max row cap.
     */
    public function pruneNow(): int
    {
        $deleted = (int) AiFaqCache::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->delete();

        $maxRows = max(100, (int) config('cloudflare.faq_cache_max_rows', 5000));
        $total = AiFaqCache::query()->count();

        if ($total > $maxRows) {
            $overflow = $total - $maxRows;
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

    private function maybePrune(): void
    {
        try {
            if (Cache::add('satek_faq_cache:prune_lock', 1, 3600)) {
                $this->pruneNow();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function isRefusalOrNoInfoReply(string $replyClean): bool
    {
        return (bool) preg_match(
            '/(?:chưa\s+có\s+dữ\s+liệu|không\s+có\s+thông\s+tin|chưa\s+có\s+thông\s+tin|chưa\s+(?:được\s+)?công\s+bố|không\s+(?:được\s+)?công\s+bố|không\s+công\s+khai|hiện\s+trợ\s+lý\s+ai\s+chưa\s+trả\s+lời|ngoài\s+phạm\s+vi\s+hỗ\s+trợ|xin\s+lỗi[^\r\n]{0,60}(?:không\s+(?:thể\s+)?hỗ\s+trợ|không\s+cung\s+cấp|chỉ\s+hỗ\s+trợ\s+(?:các\s+)?(?:sản\s+phẩm|dịch\s+vụ|câu\s+hỏi))|chưa\s+được\s+niêm\s+yết|không\s+có\s+gói|chưa\s+có\s+gói|không\s+cung\s+cấp\s+(?:gói|dịch\s+vụ|sản\s+phẩm)|không\s+tồn\s+tại\s+trong\s+danh\s+mục|không\s+nằm\s+trong\s+danh\s+mục|không\s+có\s+trong\s+bảng\s+giá|do\s+not\s+offer|does\s+not\s+contain|not\s+available\s+in\s+our|no\s+information\s+available|currently\s+do\s+not\s+have|not\s+listed\s+in\s+our|not\s+publicly\s+(?:listed|posted|disclosed)|only\s+(?:support|assist)\s+(?:with\s+)?questions\s+about)/ui',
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

            // Also catch calling the customer by their given (last) name in a salutation, e.g. "Chào anh Hùng" for "Nguyễn Văn Hùng"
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

    /**
     * Reject replies starting with a named customer salutation (e.g. "**Hi Tuấn Anh**,", "**Chào anh Hùng!**", "**Tuấn Anh** ạ,")
     * while still allowing generic greetings ("Chào anh/chị", "Chào bạn", "Chào quý khách").
     */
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

        // Personalized if the greeting addresses a capitalized proper name (e.g. "Tuấn Anh", "Hùng", "Lan")
        return (bool) preg_match('/^\p{Lu}[\p{L}]+(?:\s+\p{Lu}[\p{L}]+){0,2}$/u', $target);
    }

    /**
     * Extract numeric durations/specs, generic alphanumeric SKU codes (Web1/Web2/Implant1/VIP2),
     * tier names, and TLD extensions so paraphrases NEVER cross-match distinct SKUs or durations (N1).
     *
     * @return list<string>
     */
    private function extractSpecTokens(string $text): array
    {
        $low = $this->text->stripAccents($text);
        $specs = [];

        // 1. Generic alphanumeric SKU codes (e.g. web0, web1, web2, web3, business2, implant1, vip3)
        if (preg_match_all('/\b([a-z]{2,14})\s*(\d{1,3})\b/i', $low, $skuMatches, PREG_SET_ORDER)) {
            $nonSkuUnits = ['nam', 'thang', 'ngay', 'tuan', 'gio', 'phut', 'lan', 'trang', 'buoi', 'year', 'years', 'month', 'months', 'day', 'days', 'top', 'muc', 'buoc', 'cap', 'so', 'goi', 'tu', 'sau', 'sau', 'hon', 'duoi', 'tren', 'tam', 'khoang', 'mat', 'den', 'voi', 'cho', 'tai'];
            foreach ($skuMatches as $sm) {
                $prefix = strtolower($sm[1]);
                if (! in_array($prefix, $nonSkuUnits, true)) {
                    $specs[] = 'sku:'.$prefix.$sm[2];
                }
            }
        }

        // 2. Numeric quantities with units (durations, storage, counts, currency, percents)
        if (preg_match_all('/\b(\d+(?:[.,]\d+)?)\s*(nam|thang|ngay|tuan|gio|gb|tb|mb|vcpu|cpu|ram|core|user|trang|lan|%|k|tr|trieu|m|usd|years?|months?|days?)\b/i', $low, $unitMatches, PREG_SET_ORDER)) {
            foreach ($unitMatches as $um) {
                $num = str_replace(',', '.', $um[1]);
                $unit = rtrim(strtolower($um[2]), 's');
                $specs[] = 'qty:'.$num.'_'.$unit;
            }
        }

        // 3. Standalone numeric tokens, TLDs, and generic tier adjectives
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
     * Strict symmetric Jaccard overlap (prevents multi-topic queries from falsely matching 1-topic cache rows).
     *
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
     * @return list<string>
     */
    private function extractFaqTokens(string $question): array
    {
        $rawTokens = $this->text->tokenize($question, true);
        $filtered = [];

        foreach ($rawTokens as $tok) {
            if (in_array($tok, self::EXTRA_POLITE_FILLERS, true)) {
                continue;
            }
            $filtered[] = $tok;
        }

        // Pin 1 & 2 (N1): Inject numeric durations ("2_nam" vs "3_nam") & SKU tokens into canonical hash so 1-char digits never collide!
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
