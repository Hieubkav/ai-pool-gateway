<?php

namespace App\Services\Satek;

use App\Services\Nlp\LeadAndSummaryExtractor;
use App\Services\Nlp\VietnameseTextHelper;

class SatekFastRouterService
{
    private ?SatekFaqCacheService $faqCache;

    public function __construct(
        private readonly CloudflareRerankerService $reranker,
        private readonly SatekChatGuardService $guard,
        private readonly SatekCloudRagService $cloudRag,
        private readonly VietnameseTextHelper $text,
        private readonly LeadAndSummaryExtractor $lead,
        ?SatekFaqCacheService $faqCache = null,
    ) {
        $this->faqCache = $faqCache;
    }

    /**
     * F2 / F3 — 0ms Pure-PHP Deterministic Fast-Path (greeting, thanks/bye, handoff, lead-only, optional off-topic).
     * Runs BEFORE 20B Normalization in F2 and re-runs after 20B Normalization in F3.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $ctx
     * @return array{handled: bool, route_key: string, body: array<string, mixed>, reason: string}|null
     */
    public function evaluateDeterministic(array $payload, array $ctx): ?array
    {
        if (! config('cloudflare.fast_router_enabled', true) || ! ($ctx['is_satek'] ?? false)) {
            return null;
        }

        if (! empty($ctx['has_media']) || ! empty($ctx['is_prompt_injection'])) {
            return null;
        }

        $latest = trim((string) ($ctx['normalized_user_message'] ?? $ctx['latest_user_message'] ?? ''));
        if ($latest === '') {
            return null;
        }

        $corpusIndex = $this->cloudRag->getCorpusIndex($ctx);
        $kbEntities = $this->cloudRag->extractHighIdfEntities($latest, $ctx, $corpusIndex);
        $hasKbOverlap = $kbEntities !== [] || $this->hasKbVocabularyOverlapFromIndex($latest, $corpusIndex);
        $hasClearBusinessCue = $this->hasClearBusinessInquiryCue($latest);
        $hasComplexClause = $this->hasComplexOrCorrectionClause($latest);

        return $this->tryDeterministicFastPath(
            $latest,
            $ctx,
            $payload,
            $hasComplexClause,
            $hasClearBusinessCue,
            $hasKbOverlap,
            $corpusIndex,
        );
    }

    /**
     * F4 — Unified 1-Call Batch Reranker (<= 48 slots: up to 18 Q&A FE + 10 Semantic FAQ Cache + 20 File Descriptors).
     *  - Priority 1: Direct Q&A Exit (score >= 0.84, margin >= 0.10) -> `router:qna_direct`
     *  - Priority 2: Semantic FAQ Cache Hit (score >= 0.86) -> `cache:faq_semantic`
     *  - Miss: passes `file_scores`, `qna_scores`, `max_scope_score`, `scope_determined` into F5/F6!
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
     *     qna_scores: array<int, float>,
     *     max_scope_score: float,
     *     scope_determined: bool
     * }
     */
    public function evaluate(array $payload, array $ctx, bool $runDeterministic = true): array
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
            'max_scope_score' => 0.0,
            'scope_determined' => false,
        ];

        if (! config('cloudflare.fast_router_enabled', true) || ! ($ctx['is_satek'] ?? false)) {
            return $pass;
        }

        if (! empty($ctx['has_media']) || ! empty($ctx['is_prompt_injection'])) {
            return $pass;
        }

        // Bug 2 fix: always prefer normalized_user_message when F3 repaired typos/accentless text
        $latest = trim((string) ($ctx['normalized_user_message'] ?? $ctx['latest_user_message'] ?? ''));
        if ($latest === '') {
            return $pass;
        }

        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $corpusIndex = $this->cloudRag->getCorpusIndex($ctx);
        $chunks = is_array($corpusIndex['chunks'] ?? null) ? $corpusIndex['chunks'] : [];
        $qnaItems = is_array($corpusIndex['qna_items'] ?? null) ? $corpusIndex['qna_items'] : [];
        $kbEntities = $this->cloudRag->extractHighIdfEntities($latest, $ctx, $corpusIndex);
        $hasKbOverlap = $kbEntities !== [] || $this->hasKbVocabularyOverlapFromIndex($latest, $corpusIndex);
        $hasClearBusinessCue = $this->hasClearBusinessInquiryCue($latest);
        $hasComplexClause = $this->hasComplexOrCorrectionClause($latest);
        $subQueries = $this->cloudRag->decomposeQuery($latest);
        $isMultiTopic = count($subQueries) >= 2;
        $historyCount = is_array($parsed['history_user_messages'] ?? null)
            ? count($parsed['history_user_messages'])
            : 1;
        $isFollowUp = $historyCount > 1 && (
            $this->isContextDependentFollowUp($latest)
            || (! $hasKbOverlap && mb_strlen($latest, 'UTF-8') <= 28)
        );

        // Optional Stage A when evaluate() is called directly without F2 pre-check
        if ($runDeterministic) {
            $stageA = $this->tryDeterministicFastPath(
                $latest,
                $ctx,
                $payload,
                $hasComplexClause,
                $hasClearBusinessCue,
                $hasKbOverlap,
                $corpusIndex,
            );
            if ($stageA !== null) {
                return array_merge($pass, $stageA);
            }
        }

        if (! $this->reranker->isEnabled()) {
            return $pass;
        }

        // F4: Unified 1-Call Batch Reranker (<= 48 slots: 18 Q&A + 10 Semantic FAQ Cache + 20 Files)
        $responseStyle = (string) ($parsed['response_style'] ?? 'friendly');
        $isConsultativeAdvisory = $responseStyle === 'consultative'
            && (bool) preg_match('/(?:tư\s+vấn|nên\s+chọn|so\s+sánh|khác\s+nhau|tối\s+ưu|phù\s+hợp|phân\s+tích|gợi\s+ý)/ui', $latest);
        $canFastRouteQna = (bool) config('cloudflare.fast_router_qna_direct_enabled', true)
            && mb_strlen($latest, 'UTF-8') <= 180
            && ! $hasComplexClause
            && ! $isMultiTopic
            && ! $isFollowUp
            && ! $isConsultativeAdvisory;

        $fileDescriptors = $this->buildFileDescriptors($chunks, $latest);
        $qnaCandidates = $this->selectBatchQnaCandidates($qnaItems, $latest, (string) ($ctx['language'] ?? 'vi'));

        $faqCandidates = [];
        $maxFaqSlots = max(0, (int) config('cloudflare.fast_router_max_batch_cache', 10));
        if ($maxFaqSlots > 0 && config('cloudflare.faq_cache_enabled', true) && config('cloudflare.faq_cache_reranker_enabled', true)) {
            $faqService = $this->faqCache ?? app(SatekFaqCacheService::class);
            $faqCandidates = $faqService->collectSemanticCandidates($ctx, $payload, $maxFaqSlots);
        }

        $wantFileBatch = $fileDescriptors !== [];
        $wantQnaBatch = $qnaCandidates !== [];
        $wantFaqBatch = $faqCandidates !== [];

        if (! $wantFileBatch && ! $wantQnaBatch && ! $wantFaqBatch) {
            return $pass;
        }

        $batchContexts = [];
        $slots = [];

        if ($wantFileBatch) {
            foreach ($fileDescriptors as $sourceName => $desc) {
                $slots[] = ['kind' => 'file', 'key' => $sourceName];
                $batchContexts[] = $desc;
            }
        }

        if ($wantQnaBatch) {
            foreach ($qnaCandidates as $qnaIdx => $qnaDescriptor) {
                $slots[] = ['kind' => 'qna', 'key' => $qnaIdx];
                $batchContexts[] = $qnaDescriptor;
            }
        }

        if ($wantFaqBatch) {
            foreach ($faqCandidates as $faqIdx => $faqRow) {
                $slots[] = ['kind' => 'faq', 'key' => $faqIdx];
                $batchContexts[] = $faqRow['question'];
            }
        }

        if ($batchContexts === []) {
            return $pass;
        }

        // Preserves full Vietnamese diacritics; for short follow-ups include the previous assistant reply
        $lastAssistant = trim((string) ($parsed['last_assistant_message'] ?? ''));
        $rerankQuery = ($isFollowUp && $lastAssistant !== '')
            ? trim($latest.' '.mb_substr($lastAssistant, 0, 220, 'UTF-8'))
            : $latest;
        $rerank = $this->reranker->rerank($rerankQuery, $batchContexts);
        if ($rerank['results'] === []) {
            return $pass;
        }

        $fileScores = [];
        $qnaScores = [];
        $faqScores = [];

        foreach ($rerank['results'] as $row) {
            $slot = $slots[$row['id']] ?? null;
            if (! is_array($slot)) {
                continue;
            }

            match ($slot['kind']) {
                'file' => $fileScores[(string) $slot['key']] = $row['score'],
                'qna' => $qnaScores[(int) $slot['key']] = $row['score'],
                'faq' => $faqScores[(int) $slot['key']] = $row['score'],
                default => null,
            };
        }

        arsort($fileScores);
        arsort($qnaScores);
        arsort($faqScores);

        $maxFileScore = $fileScores !== [] ? (float) reset($fileScores) : 0.0;
        $maxQnaScore = $qnaScores !== [] ? (float) reset($qnaScores) : 0.0;
        $maxScopeScore = max($maxFileScore, $maxQnaScore);
        $scopeDetermined = $fileScores !== [] || $qnaScores !== [];

        $pass['neurons'] = $rerank['neurons'];
        $pass['reranker_key'] = $rerank['key_name'];
        $pass['file_scores'] = $fileScores;
        $pass['qna_scores'] = $qnaScores;
        $pass['max_scope_score'] = round($maxScopeScore, 4);
        $pass['scope_determined'] = $scopeDetermined;
        // High-precision domain signal: high-IDF corpus entities for multi-chunk KBs, or filtered vocab overlap for tiny (<=2 chunk) KBs
        $docCount = (int) ($corpusIndex['doc_count'] ?? count($chunks));
        $pass['has_kb_overlap'] = $kbEntities !== [] || ($docCount <= 2 && $this->hasKbVocabularyOverlapFromIndex($latest, $corpusIndex));
        $pass['has_business_cue'] = $hasClearBusinessCue;

        // Priority 1: Direct Q&A Exit (router:qna_direct) — 0% hallucination, ~150ms, 0 LLM tokens
        if ($canFastRouteQna && $qnaScores !== []) {
            $qnaThreshold = max(0.5, min(1.0, (float) config('cloudflare.fast_router_qna_threshold', 0.84)));
            $qnaMargin = max(0.0, (float) config('cloudflare.fast_router_qna_margin', 0.10));

            $qnaKeys = array_keys($qnaScores);
            $topQnaIdx = $qnaKeys[0];
            $topQnaScore = $qnaScores[$topQnaIdx];
            $secondQnaScore = isset($qnaKeys[1]) ? $qnaScores[$qnaKeys[1]] : 0.0;

            if ($topQnaScore >= $qnaThreshold && (count($qnaScores) === 1 || ($topQnaScore - $secondQnaScore) >= $qnaMargin)) {
                $matchedQna = $qnaItems[$topQnaIdx] ?? null;
                $answer = is_array($matchedQna) ? trim((string) ($matchedQna['answer'] ?? '')) : '';

                if ($answer !== '' && ! $this->isRepeatingLastAssistant($answer, $lastAssistant)) {
                    if (! empty($ctx['effective_phone'])) {
                        $answer = $this->guard->stripContactAskCta($answer);
                    }
                    if ($responseStyle === 'direct') {
                        $condensed = $this->guard->condenseDirectQnaAnswer($answer, 420);
                        if ($condensed === null) {
                            $answer = '';
                        } else {
                            $answer = $condensed;
                        }
                    }

                    if ($answer !== '') {
                        $answer = $this->guard->enforceStyleAndRegisterPostGuard($answer, $ctx);
                        $answer .= $this->buildLeadAckSuffix($ctx);

                        return array_merge($pass, [
                            'handled' => true,
                            'route_key' => 'router:qna_direct',
                            'body' => $this->buildRoutedBody($ctx, $payload, $answer, 'qna_direct', (string) ($matchedQna['question'] ?? $latest), $rerank['neurons']),
                            'reason' => sprintf(
                                '[F4 BatchReranker router:qna_direct score=%.3f margin=%.3f · %.4f neurons · 0 LLM tokens]',
                                $topQnaScore,
                                $topQnaScore - $secondQnaScore,
                                $rerank['neurons']
                            ),
                        ]);
                    }
                }
            }
        }

        // Priority 2: Semantic FAQ Cache Hit (cache:faq_semantic) — unified inside the same 1-call batch!
        if ($faqScores !== []) {
            $faqThreshold = max(0.5, min(1.0, (float) config('cloudflare.faq_cache_reranker_threshold', 0.86)));
            $topFaqIdx = array_key_first($faqScores);
            $topFaqScore = $topFaqIdx !== null ? (float) $faqScores[$topFaqIdx] : 0.0;

            if ($topFaqIdx !== null && $topFaqScore >= $faqThreshold && isset($faqCandidates[$topFaqIdx])) {
                $faqService = $this->faqCache ?? app(SatekFaqCacheService::class);
                $served = $faqService->serveMatchedCacheRow(
                    $faqCandidates[$topFaqIdx]['model'],
                    $ctx,
                    $payload,
                    $topFaqScore,
                    'semantic',
                    $rerank['neurons'],
                );

                if ($served !== null) {
                    return array_merge($pass, [
                        'handled' => true,
                        'route_key' => 'cache:faq_semantic',
                        'body' => $served['body'],
                        'reason' => sprintf(
                            '[F4 BatchReranker cache:faq_semantic #%d score=%.3f · %.4f neurons · 0 LLM tokens]',
                            $served['cache_id'],
                            $topFaqScore,
                            $rerank['neurons']
                        ),
                    ]);
                }
            }
        }

        // Miss -> pass pre-computed file_scores, qna_scores & max_scope_score straight into F5/F6!
        return $pass;
    }

    /**
     * Stage A: 0ms Pure-PHP deterministic fast-path for:
     *  1. Pure Greeting (VI & EN)
     *  2. Pure Thanks / Goodbye (VI & EN, immune to "cảm" vs "cam kết" accent collision)
     *  3. Pure Lead-Only Drop (supports commas like "Em là Lan ạ, số em 0987654321")
     *  4. Explicit Angry Complaint / Human Handoff (supports commas & phone capture)
     *  5. Unmistakable Off-Topic (strictly gated by 0 KB overlap & 0 business cues)
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     * @return array{handled: bool, route_key: string, body: array<string, mixed>, reason: string}|null
     */
    private function tryDeterministicFastPath(
        string $latest,
        array $ctx,
        array $payload,
        bool $hasComplexClause,
        bool $hasClearBusinessCue,
        bool $hasKbOverlap,
        array $corpusIndex = [],
    ): ?array {
        $norm = $this->text->normalizeForSearch($latest);
        if ($norm === '') {
            return null;
        }

        $len = mb_strlen($latest, 'UTF-8');
        $hasQuestionMark = str_contains($latest, '?');
        $hasExtractedLead = ! empty($ctx['extracted_name']) || ! empty($ctx['extracted_phone']);

        // 1. Pure Greeting (<= 35 chars, no question mark, no extracted lead, no custom promo/greeting guidance from FE)
        if (
            config('cloudflare.fast_router_chitchat_enabled', true)
            && ! $hasComplexClause
            && ! $hasQuestionMark
            && ! $hasExtractedLead
            && ! $this->hasCustomGreetingOrPromoGuidance($ctx)
            && $len <= 35
            && preg_match('/^(?:xin chao|chao|hello|hi|hey|alo|ad oi|shop oi|cho hoi|good (?:morning|afternoon|evening))(?:\s+(?:ban|shop|ad|em|anh|chi|moi nguoi|there|all|everyone|a|nha|nhe|oi)){0,4}$/u', $norm)
        ) {
            return [
                'handled' => true,
                'route_key' => 'router:greeting',
                'body' => $this->buildRoutedBody($ctx, $payload, $this->buildGreetingReply($ctx), 'greeting', 'Chào hỏi khách hàng', 0.0),
                'reason' => '[FastRouter router:greeting deterministic 0ms · 0 neurons · 0 LLM tokens]',
            ];
        }

        // 2. Pure Thanks / Goodbye (<= 45 chars, no question mark, no extracted lead — immune to "cảm" vs "cam kết")
        if (
            config('cloudflare.fast_router_chitchat_enabled', true)
            && ! $hasComplexClause
            && ! $hasQuestionMark
            && ! $hasExtractedLead
            && $len <= 45
            && preg_match('/^(?:ok\s+|da\s+|vang\s+)?(?:cam on|thank(?:s| you)?|tam biet|bye(?:\s+bye)?)(?:\s+(?:ban|shop|ad|em|anh|chi|rat|nhieu|lam|so|much|a|lot|very|nha|nhe|oi)){0,5}$/u', $norm)
        ) {
            return [
                'handled' => true,
                'route_key' => 'router:thanks',
                'body' => $this->buildRoutedBody($ctx, $payload, $this->buildThanksReply($ctx), 'thanks', 'Cảm ơn / Kết thúc trao đổi', 0.0),
                'reason' => '[FastRouter router:thanks deterministic 0ms · 0 neurons · 0 LLM tokens]',
            ];
        }

        // 3. Explicit Angry Complaint / Human Handoff (0ms, handles commas & captures phone if provided)
        if (
            config('cloudflare.fast_router_handoff_enabled', true)
            && $len <= 180
            && $this->isExplicitHumanHandoff($latest, $norm)
        ) {
            return [
                'handled' => true,
                'route_key' => 'router:handoff',
                'body' => $this->buildRoutedBody($ctx, $payload, $this->buildHandoffReply($ctx), 'handoff', 'Chuyển nhân viên hỗ trợ trực tiếp', 0.0),
                'reason' => '[FastRouter router:handoff deterministic 0ms · 0 neurons · 0 LLM tokens]',
            ];
        }

        // 4. Pure Lead-Only Drop or Lead Correction (supports commas & updates like "gọi mình tên đầy đủ là Thảo Nguyên", "nhầm số cũ, số đúng là 0939112233", excludes KB/business queries!)
        $hasPureAnalyticalBlock = (bool) preg_match('/\b(?:so\s+sánh|khác\s+nhau|nên\s+chọn|tại\s+sao|vì\s+sao|compare|difference|why\s+did)\b/ui', $latest);
        if (
            config('cloudflare.fast_router_lead_only_enabled', true)
            && $hasExtractedLead
            && ! $hasPureAnalyticalBlock
            && ! $hasQuestionMark
            && ! $hasClearBusinessCue
            && $len <= 115
        ) {
            $withoutLead = $latest;
            if (! empty($ctx['extracted_name'])) {
                $withoutLead = str_ireplace((string) $ctx['extracted_name'], ' ', $withoutLead);
            }
            if (! empty($ctx['extracted_phone'])) {
                $withoutLead = str_ireplace((string) $ctx['extracted_phone'], ' ', $withoutLead);
            }
            // Strip pure Vietnamese lead-correction boilerplate ("gọi", "đầy đủ", "gõ thiếu", "nhầm số") so "gọi" never collides with "gói" in KB
            $withoutLead = (string) preg_replace('/\b(?:gọi|gõ|thiếu|quên|nhắc|nhầm|sửa|cập\s+nhật|đầy\s+đủ|chính\s+xác|đúng|mới|cũ|hiện\s+tại|tên|số\s+điện\s+thoại|sđt)\b/ui', ' ', $withoutLead);
            if (! $this->hasKbVocabularyOverlapFromIndex($withoutLead, $corpusIndex)) {
                return [
                    'handled' => true,
                    'route_key' => 'router:lead',
                    'body' => $this->buildRoutedBody($ctx, $payload, $this->buildLeadOnlyReply($ctx), 'lead', 'Ghi nhận thông tin liên hệ', 0.0),
                    'reason' => '[FastRouter router:lead deterministic 0ms · 0 neurons · 0 LLM tokens]',
                ];
            }
        }

        // 5. Optional Off-Topic short-circuit (disabled by default: only security attacks are hard-blocked;
        // casual/off-topic chat passes through so the LLM responds naturally following FE config & KB promotions).
        if (
            config('cloudflare.fast_router_offtopic_enabled', false)
            && ! $hasClearBusinessCue
            && ! $hasExtractedLead
            && $len <= 140
        ) {
            $offTopicCategory = $this->detectClearOffTopicCategory($norm);
            if ($offTopicCategory !== null && ! $this->kbCoversOffTopicCategory($offTopicCategory, $ctx)) {
                return [
                    'handled' => true,
                    'route_key' => 'router:offtopic',
                    'body' => $this->buildRoutedBody($ctx, $payload, $this->buildOfftopicReply($ctx), 'offtopic', 'Từ chối yêu cầu ngoài phạm vi', 0.0),
                    'reason' => "[FastRouter router:offtopic ({$offTopicCategory}) deterministic 0ms · 0 neurons · 0 LLM tokens]",
                ];
            }
        }

        return null;
    }

    /**
     * Yield pure greetings to the LLM when the tenant configured custom opening/promo instructions in FE.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function hasCustomGreetingOrPromoGuidance(array $ctx): bool
    {
        $instructions = trim((string) ($ctx['parsed']['instructions'] ?? ''));
        if ($instructions === '') {
            return false;
        }

        return (bool) preg_match(
            '/(?:khuyến\s*mãi|ưu\s*đãi|giảm\s*giá|lời\s*chào|khi\s+khách\s+chào|mở\s*đầu|chương\s*trình|voucher|promotion|discount|welcome\s+message)/ui',
            $instructions
        );
    }

    /**
     * Detect unmistakable customer anger / explicit escalation to a human agent.
     */
    private function isExplicitHumanHandoff(string $raw, string $norm): bool
    {
        // Direct request to speak with a human/manager or stop talking to bot
        if (preg_match('/\b(?:gap quan ly|gap nhan vien(?:\s+that)?|gap nguoi that|chuyen nhan vien|goi nhan vien(?:\s+truc tiep)?|noi chuyen voi nguoi that|khong muon noi chuyen voi bot|dung tra loi tu dong|human manager|human agent|speak to a human|escalate me|real person)\b/u', $norm)) {
            return true;
        }

        // Explicit complaint / strong dissatisfaction (excluding polite factual questions like "chính sách hoàn tiền thế nào?")
        $hasAngerOrComplaint = (bool) preg_match('/\b(?:khieu nai|qua te|te qua|buc minh|tuc gian|qua that vong|lam an kieu gi|doi hoan tien|very angry|terrible service|worst service)\b/u', $norm);
        if (! $hasAngerOrComplaint) {
            return false;
        }

        return ! preg_match('/\b(?:chinh sach|quy dinh|dieu kien|nhu the nao)\b/u', $norm);
    }

    /**
     * Detect unmistakable off-topic category (poems, math homework, weather, politics, lottery/astrology).
     * Paired with `kbCoversOffTopicCategory()` so a tutoring/weather/astrology tenant is never falsely blocked,
     * while avoiding single-word collisions like "miền Bắc" vs "tên miền" or "kết quả" vs "cam kết".
     */
    private function detectClearOffTopicCategory(string $norm): ?string
    {
        $patterns = [
            'poetry' => '/\b(?:lam tho|viet tho|bai tho|sang tac tho|tho luc bat|write a poem)\b/u',
            'math' => '/\b(?:giai toan|giai giup bai toan|giai bai tap|phuong trinh bac|solve (?:this )?math)\b/u',
            'weather' => '/\b(?:thoi tiet|mua hay nang|du bao thoi tiet|weather forecast)\b/u',
            'politics' => '/\b(?:tong thong|thu tuong|chinh tri|who is the president)\b/u',
            'lottery' => '/\b(?:xo so|ket qua xo so|tu vi|boi toan)\b/u',
        ];

        foreach ($patterns as $category => $regex) {
            if (preg_match($regex, $norm)) {
                return $category;
            }
        }

        return null;
    }

    /**
     * Check whether the tenant's KB genuinely covers that off-topic domain (e.g., math tutoring or weather API).
     *
     * @param  array<string, mixed>  $ctx
     */
    private function kbCoversOffTopicCategory(string $category, array $ctx): bool
    {
        $systemPrompt = (string) ($ctx['parsed']['system_prompt'] ?? '');
        if ($systemPrompt === '') {
            return false;
        }

        $kbNorm = $this->text->normalizeForSearch($systemPrompt);

        return match ($category) {
            'poetry' => (bool) preg_match('/\b(?:lam tho|bai tho|sang tac tho|van hoc)\b/u', $kbNorm),
            'math' => (bool) preg_match('/\b(?:giai toan|phuong trinh|gia su toan|luyen thi toan)\b/u', $kbNorm),
            'weather' => (bool) preg_match('/\b(?:du bao thoi tiet|thoi tiet|weather api)\b/u', $kbNorm),
            'politics' => (bool) preg_match('/\b(?:tong thong|chinh tri|bau cu)\b/u', $kbNorm),
            'lottery' => (bool) preg_match('/\b(?:xo so|tu vi|phong thuy|boi toan)\b/u', $kbNorm),
            default => false,
        };
    }

    /**
     * Build concise per-file descriptors (name + section headings + short preview) with full Vietnamese diacritics.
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
            // Single-blob KB fallback descriptor so F4 still computes accurate scope score
            $titles = [];
            $preview = '';
            foreach (array_slice($chunks, 0, 6) as $chunk) {
                $t = trim((string) ($chunk['title'] ?? ''));
                if ($t !== '' && ! in_array($t, $titles, true)) {
                    $titles[] = $t;
                }
                if ($preview === '' && trim((string) ($chunk['content'] ?? '')) !== '') {
                    $preview = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $chunk['content']) ?? ''), 0, 140, 'UTF-8');
                }
            }
            $fallbackLine = trim(($titles !== [] ? implode('; ', $titles).'. ' : '').$preview);
            if ($fallbackLine === '') {
                return [];
            }

            return ['__kb_default__' => mb_substr($fallbackLine, 0, 320, 'UTF-8')];
        }

        $descriptors = [];
        foreach ($grouped as $source => $meta) {
            $isUuidFilename = preg_match('/^file-\d+-[a-f0-9\-]+/i', $source) === 1;
            $cleanStem = $isUuidFilename
                ? ''
                : trim(preg_replace('/[_-]+/u', ' ', pathinfo($source, PATHINFO_FILENAME) ?: $source) ?? $source);
            $titlesText = $meta['titles'] !== [] ? implode('; ', array_slice($meta['titles'], 0, 10)) : '';

            $parts = [];
            if ($cleanStem !== '') {
                $parts[] = "Tài liệu: {$cleanStem}";
            }
            if ($titlesText !== '') {
                $parts[] = $titlesText;
            }
            if ($meta['preview'] !== '') {
                $parts[] = $meta['preview'];
            }
            $line = trim(implode(' — ', $parts));
            if ($line !== '') {
                $descriptors[$source] = mb_substr($line, 0, 380, 'UTF-8');
            }
        }

        $maxFiles = max(5, (int) config('cloudflare.fast_router_max_batch_files', 20));
        if (count($descriptors) <= $maxFiles) {
            return $descriptors;
        }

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
     * Select up to `fast_router_max_batch_qna` Q&A descriptors (Q + short Answer preview) matching the user's language.
     * Enriching Q with the leading answer sentence dramatically improves semantic paraphrase recall on `bge-reranker-base`.
     *
     * @param  list<array{question: string, answer: string}>  $qnaItems
     * @return array<int, string> Map of [original qna index => enriched Q+A descriptor]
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

            $shortA = mb_substr(trim(preg_replace('/\s+/u', ' ', $a) ?? $a), 0, 150, 'UTF-8');
            $eligible[$idx] = [
                'descriptor' => mb_substr("Q: {$q} | A: {$shortA}", 0, 320, 'UTF-8'),
                'question' => $q,
                'answer' => $a,
            ];
        }

        if ($eligible === []) {
            return [];
        }

        $maxQna = max(3, (int) config('cloudflare.fast_router_max_batch_qna', 18));
        if (count($eligible) <= $maxQna) {
            return array_map(static fn (array $row): string => $row['descriptor'], $eligible);
        }

        $scored = [];
        foreach ($eligible as $idx => $row) {
            $scored[] = [
                'idx' => $idx,
                'descriptor' => $row['descriptor'],
                'score' => $this->text->scoreDocument($query, $row['answer'], $row['question']),
            ];
        }
        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $top = [];
        foreach (array_slice($scored, 0, $maxQna) as $row) {
            $top[$row['idx']] = $row['descriptor'];
        }

        return $top;
    }

    /**
     * O(query_tokens) KB vocabulary overlap check using the shared 1h cached corpus index.
     *
     * @param  array<string, mixed>  $corpusIndex
     */
    private function hasKbVocabularyOverlapFromIndex(string $query, array $corpusIndex): bool
    {
        $kbTokenSet = is_array($corpusIndex['kb_vocab_set'] ?? null) ? $corpusIndex['kb_vocab_set'] : [];
        if ($kbTokenSet === [] || trim($query) === '') {
            return false;
        }

        $genericWords = [
            'ben', 'nha', 'nhe', 'nhieu', 'hay', 'nao', 'mot', 'hai', 'cau', 'bai',
            'lam', 'viet', 'giup', 'voi', 'cam', 'on', 'ten', 'sdt', 'dien', 'thoai',
            'hom', 'nay', 'vua', 'roi', 'may', 'gio', 'luc', 'khi', 'cua', 'cho',
            'chuan', 'cach', 'huong', 'dan', 'noi', 'moi', 'rat', 'tot', 'dep', 'nhanh',
            'ngon', 'trinh', 'quy', 'cao', 'thap', 'nho', 'lon', 'khach', 'hang',
        ];

        $queryTokens = array_values(array_filter(
            $this->text->tokenize($query, true),
            static fn (string $t): bool => strlen($t) >= 3 && ! in_array($t, $genericWords, true)
        ));

        foreach ($queryTokens as $qTok) {
            if (isset($kbTokenSet[$qTok])) {
                return true;
            }
        }

        return false;
    }

    private function isRepeatingLastAssistant(string $candidateAnswer, string $lastAssistant): bool
    {
        if (trim($lastAssistant) === '' || trim($candidateAnswer) === '') {
            return false;
        }

        $normCand = $this->text->normalizeForSearch($candidateAnswer);
        $normPrev = $this->text->normalizeForSearch($lastAssistant);
        if ($normCand === '' || $normPrev === '') {
            return false;
        }

        if ($normCand === $normPrev) {
            return true;
        }

        similar_text(substr($normCand, 0, 400), substr($normPrev, 0, 400), $pct);

        return $pct >= 88.0;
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

        $genericWords = [
            'ben', 'nha', 'nhe', 'nhieu', 'hay', 'nao', 'mot', 'hai', 'cau', 'bai',
            'lam', 'viet', 'giup', 'voi', 'cam', 'on', 'ten', 'sdt', 'dien', 'thoai',
            'hom', 'nay', 'vua', 'roi', 'may', 'gio', 'luc', 'khi', 'cua', 'cho',
            'chuan', 'cach', 'huong', 'dan', 'noi', 'moi', 'rat', 'tot', 'dep', 'nhanh',
            'ngon', 'trinh', 'quy', 'cao', 'thap', 'nho', 'lon', 'khach', 'hang',
        ];

        $queryTokens = array_values(array_filter(
            $this->text->tokenize($query, true),
            static fn (string $t): bool => strlen($t) >= 3 && ! in_array($t, $genericWords, true)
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

    /**
     * Universal 100% domain-agnostic business/catalog inquiry cues (zero industry hardcoding;
     * industry-specific terms are detected dynamically via `hasKbVocabularyOverlapFromIndex`).
     */
    private function hasClearBusinessInquiryCue(string $text): bool
    {
        $low = mb_strtolower($text, 'UTF-8');
        $norm = $this->text->normalizeForSearch($text);

        // Diacritic-sensitive check for Vietnamese homographs ("mua" buy vs "mưa" rain, "bán" sell vs "bạn" you, "gói" package vs "gọi" call)
        if (preg_match('/\b(?:mua|bán(?:\s+hàng|\s+những|\s+gì|\s+món|\s+loại)?|có\s+bán|giá\s+bán|giá\s+gói|giá\s+thuê|gói)\b/u', $low)) {
            return true;
        }

        return (bool) preg_match(
            '/\b(?:bang gia|bao gia|chi phi|dich vu|san pham|kinh doanh|cung cap|tu van|dang ky|dat lich|dat hang|thue|bao hanh|ho tro|chinh sach|thanh toan|hoa don|khuyen mai|uu dai|ban hang|co ban|gia bao nhieu|gia sao|may tien|dia chi|lien he|hotline|gio lam viec|price|pricing|cost|quote|service|services|product|products|package|plan|warranty|policy|buy|support|contact)\b/u',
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
            '/(?:(?:cái|gói|loại|chỗ|mục|dịch\s+vụ)\s+(?:đó|này|kia|nào)|giảm\s+(?:ở\s+đâu|chỗ\s+nào|gói\s+nào)|chi\s+tiết\s+(?:hơn|đi|xem|nào)|cụ\s+thể\s+(?:hơn|đi|là\s+gì)|thì\s+sao|tiếp\s+đi|nói\s+rõ\s+hơn|như\s+vậy|ở\s+trên|vừa\s+rồi|còn\s+gói\s+(?:rẻ|cao|khác|nào)|\bthat\s+one\b|\bthis\s+one\b|\bwhich\s+(?:one|plan|package)\b|\bwhat\s+about\b)/ui',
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
        $style = (string) ($parsed['response_style'] ?? 'friendly');

        if ($isEn) {
            $name = ! empty($ctx['effective_name']) ? ' '.$ctx['effective_name'] : '';
            $enRole = preg_match('/[^\x20-\x7E]/', $role) ? 'your AI Consultant' : "**{$role}**";

            return match ($style) {
                'direct' => "Hello{$name}. I'm {$enRole}. What product, price, or service can I check for you?",
                'professional' => "Hello{$name}. I'm {$enRole}. Which product, pricing tier, or solution can I assist you with today?",
                'consultative' => "Hello{$name}. I'm {$enRole}. Feel free to share your goals, scale, or budget so I can recommend the right solution.",
                default => "Hello{$name}! I'm {$enRole}, glad to help. What product or service are you looking into today?",
            };
        }

        $f = $this->resolveStyleRegisterFraming($ctx);
        $botCap = $f['bot_cap'];
        $botLow = $f['bot_low'];
        $userCap = $f['user_cap'];
        $userLow = $f['user_low'];
        $displayUser = ! empty($ctx['effective_name']) ? (string) $ctx['effective_name'] : $userLow;

        return match ($style) {
            'direct' => "Chào {$displayUser}, {$botLow} là **{$role}**. {$userCap} cần tra cứu thông tin hay bảng giá dịch vụ nào?",
            'professional' => "{$f['greet']} {$displayUser}. {$botCap} là **{$role}**. {$userCap} đang quan tâm đến gói dịch vụ, bảng giá hay giải pháp nào để {$botLow} hỗ trợ thông tin chính xác?",
            'consultative' => "{$f['greet']} {$displayUser}. {$botCap} là **{$role}**. {$userCap} có thể chia sẻ nhanh mục tiêu sử dụng, quy mô hoặc ngân sách dự kiến để {$botLow} phân tích và gợi ý giải pháp phù hợp nhất{$f['end_dot']}",
            default => "{$f['greet']} {$displayUser}! Rất vui được đồng hành cùng {$userLow} — {$botLow} là **{$role}**. Hôm nay {$userLow} cần {$botLow} hỗ trợ thông tin hay báo giá gói nào{$f['end_ask']}",
        };
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function buildThanksReply(array $ctx): string
    {
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $role = (string) ($parsed['role'] ?? 'Trợ lý AI');
        $isEn = ($ctx['language'] ?? 'vi') === 'en';
        $style = (string) ($parsed['response_style'] ?? 'friendly');

        if ($isEn) {
            return $style === 'direct'
                ? "You're welcome. Message anytime if you need more info."
                : "You're welcome! If you need any further assistance from **{$role}**, feel free to message anytime.";
        }

        $f = $this->resolveStyleRegisterFraming($ctx);
        $botLow = $f['bot_low'];
        $userLow = $f['user_low'];
        $displayUser = ! empty($ctx['effective_name']) ? (string) $ctx['effective_name'] : $userLow;

        return match ($style) {
            'direct' => "Không có gì{$f['end_dot']} Khi nào cần thông tin thêm, {$userLow} cứ nhắn tại đây.",
            'professional' => "Cảm ơn {$displayUser} đã trao đổi. Nếu cần đối chiếu thêm thông số hoặc nhận báo giá từ **{$role}**, {$userLow} cứ nhắn lại để {$botLow} hỗ trợ.",
            'consultative' => "Cảm ơn {$displayUser}. Khi {$userLow} cần phân tích sâu hơn về phương án kỹ thuật, chi phí vận hành hoặc lộ trình triển khai, cứ nhắn lại cho {$botLow}{$f['end_dot']}",
            default => "Cảm ơn {$displayUser} đã liên hệ! Nếu {$userLow} còn bất kỳ thắc mắc nào cần **{$role}** hỗ trợ thêm, cứ nhắn lại cho {$botLow} bất cứ lúc nào{$f['end_soft']}",
        };
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function buildLeadOnlyReply(array $ctx): string
    {
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $isEn = ($ctx['language'] ?? 'vi') === 'en';
        $style = (string) ($parsed['response_style'] ?? 'friendly');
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

        $f = $this->resolveStyleRegisterFraming($ctx);
        $botCap = $f['bot_cap'];
        $botLow = $f['bot_low'];
        $userCap = $f['user_cap'];
        $userLow = $f['user_low'];

        $captured = [];
        if ($extractedName !== null) {
            $captured[] = "tên **{$extractedName}**";
        }
        if ($extractedPhone !== null) {
            $captured[] = "số điện thoại **{$extractedPhone}**";
        }
        $capturedStr = implode(' và ', $captured);

        $ackStart = $f['ack_prefix'] !== '' ? $f['ack_prefix'].$botLow : $botCap;

        return match ($style) {
            'direct' => "Đã ghi nhận {$capturedStr}. {$userCap} cần hỗ trợ dịch vụ nào?",
            'professional' => "{$ackStart} đã ghi nhận {$capturedStr} của {$userLow}{$f['end_dot']} {$userCap} đang quan tâm đến sản phẩm, bảng giá hay giải pháp nào để {$botLow} cung cấp thông tin chi tiết?",
            'consultative' => "{$ackStart} đã lưu {$capturedStr} của {$userLow}{$f['end_dot']} {$userCap} chia sẻ thêm ngành nghề, mục tiêu hoặc ngân sách dự kiến để {$botLow} tư vấn phương án tối ưu nhất{$f['end_ask']}",
            default => "{$ackStart} đã ghi nhận {$capturedStr} của {$userLow}".($f['register'] === 'warm' ? ' rồi' : '')."{$f['end_soft']} {$userCap} đang quan tâm đến dịch vụ hay gói nào để {$botLow} hỗ trợ ngay{$f['end_ask']}",
        };
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function buildOfftopicReply(array $ctx): string
    {
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $role = (string) ($parsed['role'] ?? 'Trợ lý AI');
        $isEn = ($ctx['language'] ?? 'vi') === 'en';
        $style = (string) ($parsed['response_style'] ?? 'friendly');

        if ($isEn) {
            return "Sorry, as **{$role}**, I can only assist with questions related to our products and services. Please let me know how I can help with our offerings!";
        }

        $f = $this->resolveStyleRegisterFraming($ctx);
        $botCap = $f['bot_cap'];
        $botLow = $f['bot_low'];
        $userCap = $f['user_cap'];

        return $style === 'direct'
            ? "{$botCap} chỉ hỗ trợ thông tin về **{$role}**, sản phẩm và dịch vụ liên quan. {$userCap} cần tra cứu mục nào?"
            : "{$botCap} xin phép chỉ hỗ trợ các thông tin liên quan đến **{$role}**, sản phẩm và dịch vụ đang cung cấp{$f['end_dot']} {$userCap} cần tư vấn nội dung nào có thể nhắn lại để {$botLow} hỗ trợ ngay!";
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

        $f = $this->resolveStyleRegisterFraming($ctx);
        $botCap = $f['bot_cap'];
        $botLow = $f['bot_low'];
        $userLow = $f['user_low'];
        $userCap = $f['user_cap'];
        $contactPart = $contactHint !== null ? " {$userCap} cũng có thể liên hệ trực tiếp qua {$contactHint}." : '';
        $phonePart = $hasPhone
            ? " Nhân viên chuyên trách đã có thông tin liên hệ của {$userLow} và sẽ kết nối hỗ trợ trong thời gian sớm nhất."
            : " {$userCap} vui lòng để lại **họ tên và số điện thoại** để nhân viên chuyên trách liên hệ trực tiếp xử lý ngay.";

        $leadIn = in_array($f['register'], ['formal_peer', 'formal_corp'], true)
            ? "{$botCap} rất xin lỗi vì trải nghiệm chưa tốt và đã ghi nhận yêu cầu kết nối nhân viên hỗ trợ trực tiếp."
            : "Dạ {$botLow} rất xin lỗi vì trải nghiệm chưa tốt và đã ghi nhận yêu cầu kết nối nhân viên hỗ trợ trực tiếp.";

        return $leadIn.$phonePart.$contactPart;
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

        $isEn = ($ctx['language'] ?? 'vi') === 'en';
        $parts = [];
        if ($name !== null) {
            $parts[] = $isEn ? "name **{$name}**" : "tên **{$name}**";
        }
        if ($phone !== null) {
            $parts[] = $isEn ? "phone **{$phone}**" : "SĐT **{$phone}**";
        }

        if ($isEn) {
            return "\n\n*(Noted your ".implode(', ', $parts).'.)*';
        }

        $f = $this->resolveStyleRegisterFraming($ctx);
        $tail = $f['register'] === 'warm' ? ' ạ' : '';

        return "\n\n*({$f['bot_cap']} đã ghi nhận ".implode(', ', $parts)."{$tail})*";
    }

    /**
     * Normalize Vietnamese greeting & polite particle markers so `Tôi/Bạn` and `Chúng tôi/Quý khách`
     * never emit mismatched "Dạ ... em ... ạ/nhé?" particles.
     *
     * @param  array<string, mixed>  $ctx
     * @return array{
     *     register: string,
     *     bot_low: string,
     *     bot_cap: string,
     *     user_low: string,
     *     user_cap: string,
     *     greet: string,
     *     ack_prefix: string,
     *     end_dot: string,
     *     end_ask: string,
     *     end_soft: string
     * }
     */
    private function resolveStyleRegisterFraming(array $ctx): array
    {
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $botLow = (string) ($parsed['bot_pronoun'] ?? 'em');
        $userLow = (string) ($parsed['user_pronoun'] ?? 'anh/chị');
        $register = (string) ($parsed['pronoun_register'] ?? 'warm');

        return match ($register) {
            'formal_corp' => [
                'register' => $register,
                'bot_low' => $botLow,
                'bot_cap' => $this->capitalizeUtf8($botLow),
                'user_low' => $userLow,
                'user_cap' => $this->capitalizeUtf8($userLow),
                'greet' => 'Kính chào',
                'ack_prefix' => '',
                'end_dot' => '.',
                'end_ask' => '?',
                'end_soft' => '.',
            ],
            'formal_peer' => [
                'register' => $register,
                'bot_low' => $botLow,
                'bot_cap' => $this->capitalizeUtf8($botLow),
                'user_low' => $userLow,
                'user_cap' => $this->capitalizeUtf8($userLow),
                'greet' => 'Chào',
                'ack_prefix' => '',
                'end_dot' => '.',
                'end_ask' => '?',
                'end_soft' => '.',
            ],
            'casual' => [
                'register' => $register,
                'bot_low' => $botLow,
                'bot_cap' => $this->capitalizeUtf8($botLow),
                'user_low' => $userLow,
                'user_cap' => $this->capitalizeUtf8($userLow),
                'greet' => 'Chào',
                'ack_prefix' => '',
                'end_dot' => ' nhé!',
                'end_ask' => ' nhé?',
                'end_soft' => ' nhé!',
            ],
            default => [
                'register' => 'warm',
                'bot_low' => $botLow,
                'bot_cap' => $this->capitalizeUtf8($botLow),
                'user_low' => $userLow,
                'user_cap' => $this->capitalizeUtf8($userLow),
                'greet' => 'Chào',
                'ack_prefix' => 'Dạ ',
                'end_dot' => ' ạ.',
                'end_ask' => ' ạ?',
                'end_soft' => ' nhé ạ.',
            ],
        };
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
