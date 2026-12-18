<?php

namespace App\Services\Satek;

use App\Services\Nlp\LeadAndSummaryExtractor;
use App\Services\Nlp\SatekPromptParser;
use App\Services\Nlp\VietnameseTextHelper;
use App\Services\Satek\ReplyPostProcessors\ChatboxFormattingProcessor;
use App\Services\Satek\ReplyPostProcessors\ContactCtaGuardProcessor;
use App\Services\Satek\ReplyPostProcessors\MemoryRecallUxProcessor;
use App\Services\Satek\ReplyPostProcessors\StyleAndRegisterProcessor;
use App\Services\Satek\ReplyPostProcessors\ToneWarmthGuardProcessor;
use Illuminate\Support\Facades\Cache;

/**
 * Facade coordinating Satek request analysis, security shields, override directive construction,
 * lead/summary integrity guards, and the modular ReplyPostProcessors pipeline.
 */
class SatekChatGuardService
{
    /** Bump whenever chunking/RAG/cache logic changes so stale FAQ cache rows auto-invalidate without manual truncate */
    public const KB_HASH_ALGO_VERSION = 'v18';

    private readonly ChatboxFormattingProcessor $formattingProcessor;

    private readonly ContactCtaGuardProcessor $ctaGuardProcessor;

    private readonly MemoryRecallUxProcessor $memoryRecallProcessor;

    private readonly StyleAndRegisterProcessor $styleRegisterProcessor;

    private readonly ToneWarmthGuardProcessor $toneWarmthProcessor;

    private readonly ToneWarmthSettingsService $toneWarmthSettings;

    /** @var list<string> */
    private array $lastToneWarmthChanges = [];

    private readonly SecurityGuardrailPatterns $securityPatterns;

    private readonly FastPathRefusalBuilder $refusalBuilder;

    private readonly GuardPromptDirectiveBuilder $directiveBuilder;

    public function __construct(
        private readonly SatekPromptParser $parser,
        private readonly LeadAndSummaryExtractor $lead,
        private readonly VietnameseTextHelper $text,
        ?ChatboxFormattingProcessor $formattingProcessor = null,
        ?ContactCtaGuardProcessor $ctaGuardProcessor = null,
        ?MemoryRecallUxProcessor $memoryRecallProcessor = null,
        ?StyleAndRegisterProcessor $styleRegisterProcessor = null,
        ?SecurityGuardrailPatterns $securityPatterns = null,
        ?FastPathRefusalBuilder $refusalBuilder = null,
        ?GuardPromptDirectiveBuilder $directiveBuilder = null,
        ?ToneWarmthGuardProcessor $toneWarmthProcessor = null,
        ?ToneWarmthSettingsService $toneWarmthSettings = null,
    ) {
        $this->formattingProcessor = $formattingProcessor ?? new ChatboxFormattingProcessor();
        $this->ctaGuardProcessor = $ctaGuardProcessor ?? new ContactCtaGuardProcessor();
        $this->memoryRecallProcessor = $memoryRecallProcessor ?? new MemoryRecallUxProcessor($this->lead, $this->text);
        $this->styleRegisterProcessor = $styleRegisterProcessor ?? new StyleAndRegisterProcessor($this->ctaGuardProcessor);
        $this->toneWarmthSettings = $toneWarmthSettings ?? app(ToneWarmthSettingsService::class);
        $this->toneWarmthProcessor = $toneWarmthProcessor ?? new ToneWarmthGuardProcessor($this->toneWarmthSettings);
        $this->securityPatterns = $securityPatterns ?? new SecurityGuardrailPatterns($this->text);
        $this->refusalBuilder = $refusalBuilder ?? new FastPathRefusalBuilder();
        $this->directiveBuilder = $directiveBuilder ?? new GuardPromptDirectiveBuilder($this->lead);
    }

    /**
     * Analyze incoming OpenAI-compatible payload to detect Satek CRM context and customer lead state.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function analyze(array $payload, array $options = []): array
    {
        $messages = is_array($payload['messages'] ?? null) ? $payload['messages'] : [];
        $parsed = $this->parser->parse($messages);
        $expectsSatekJson = $this->expectsSatekJsonSchema($payload);
        $isSatek = (bool) $parsed['is_satek_structured'] || $expectsSatekJson;

        $latestUser = trim((string) ($parsed['latest_user_message'] ?? ''));
        $previousSummary = is_string($parsed['previous_summary'] ?? null)
            ? trim($parsed['previous_summary'])
            : null;

        // Strip `# THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT` section before computing company-only digits so tenant's own hotline is NEVER treated as a customer's phone
        $kbOnlyPrompt = preg_replace('/#\s*THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT.*$/us', '', (string) ($parsed['system_prompt'] ?? ''))
            ?? (string) ($parsed['system_prompt'] ?? '');
        $systemPromptDigits = $kbOnlyPrompt !== ''
            ? (preg_replace('/\D+/u', '', $kbOnlyPrompt) ?? '')
            : '';

        $rawKnownName = $this->normalizeOptionalString($parsed['known_name'] ?? null);
        $knownName = ($rawKnownName !== null && $this->lead->isValidPersonName($rawKnownName))
            ? $rawKnownName
            : null;
        $rawKnownPhone = $this->normalizeOptionalString($parsed['known_phone'] ?? null);
        $knownPhone = $rawKnownPhone !== null
            ? ($this->lead->sanitizeModelPhone($rawKnownPhone) ?? $rawKnownPhone)
            : null;

        // Self-heal poisoned sessions where a tenant's own KB hotline was previously stored in CRM `known_phone` / `summary`
        if ($knownPhone !== null && $systemPromptDigits !== '') {
            $knownDigits = preg_replace('/\D+/u', '', $knownPhone) ?? '';
            if (strlen($knownDigits) >= 8 && str_contains($systemPromptDigits, $knownDigits)) {
                $knownPhone = null;
                if ($previousSummary !== null && $previousSummary !== '') {
                    $escapedDigits = preg_quote($knownDigits, '/');
                    $cleanedSummary = preg_replace('/\[KH:\s*'.$escapedDigits.'\]\s*/u', '', $previousSummary) ?? $previousSummary;
                    $cleanedSummary = preg_replace('/(\[KH:[^\]\r\n]*?)\s*[·,]\s*'.$escapedDigits.'\b/u', '$1', $cleanedSummary) ?? $cleanedSummary;
                    $previousSummary = trim($cleanedSummary);
                }
            }
        }

        if ($knownName === null && $previousSummary !== null && $previousSummary !== '') {
            $knownName = $this->lead->extractCustomerNameFromSummary($previousSummary);
        }

        if ($knownPhone === null && $previousSummary !== null && $previousSummary !== '') {
            $knownPhone = $this->lead->extractCustomerPhoneFromSummary($previousSummary, $systemPromptDigits);
        }

        $isPromptInjection = $this->isPromptInjectionAttempt($latestUser);
        $isHardSecurityAttack = $this->isHardSecurityAttack($latestUser);
        $maxUserChars = max(0, (int) config('cloudflare.max_user_message_chars', 1500));
        $lengthOrGarbage = $maxUserChars > 0 ? $this->securityPatterns->matchLengthOrGarbageType($latestUser, $maxUserChars) : null;
        $isTooLong = $lengthOrGarbage !== null;
        $isGarbageSpam = ($lengthOrGarbage['type'] ?? null) === 'garbage_spam';

        // E1: Exclude company hotline/KB numbers right at extraction time; also reject tenant's own brand name as customer name
        $extractedPhone = ($isPromptInjection || $isTooLong) ? null : $this->lead->extractPhone($latestUser, $systemPromptDigits);
        $rawExtractedName = ($isPromptInjection || $isTooLong) ? null : $this->lead->extractName($latestUser);
        $brandNames = $this->extractTenantBrandNames($parsed);
        $extractedName = ($rawExtractedName !== null && ! $this->isTenantBrandName($rawExtractedName, $brandNames))
            ? $rawExtractedName
            : null;

        $effectivePhone = $extractedPhone ?: $knownPhone;
        $effectiveName = $extractedName ?: $knownName;

        $language = $this->detectLanguage($latestUser);
        $hasMedia = $this->latestUserHasMedia($messages);
        $isMediaOnly = $hasMedia && $this->isMediaOnlyMessage($latestUser);
        $toneWarmthEnabled = array_key_exists('tone_warmth_enabled', $options)
            ? (bool) $options['tone_warmth_enabled']
            : $this->toneWarmthSettings->isEnabled();
        $toneWarmthMode = is_string($options['tone_warmth_mode'] ?? null)
            ? (string) $options['tone_warmth_mode']
            : $this->toneWarmthSettings->mode();
        $kbHash = $this->computeKnowledgeHash($parsed, $language, $toneWarmthEnabled, $toneWarmthMode);

        return [
            'is_satek' => $isSatek,
            'is_satek_structured' => (bool) $parsed['is_satek_structured'],
            'expects_satek_json' => $expectsSatekJson,
            'is_prompt_injection' => $isPromptInjection,
            'is_hard_security_attack' => $isHardSecurityAttack,
            'is_too_long' => $isTooLong,
            'is_garbage_spam' => $isGarbageSpam,
            'language' => $language,
            'known_name' => $knownName,
            'known_phone' => $knownPhone,
            'extracted_name' => $extractedName,
            'extracted_phone' => $extractedPhone,
            'effective_name' => $effectiveName,
            'effective_phone' => $effectivePhone,
            'previous_summary' => $previousSummary !== '' ? $previousSummary : null,
            'latest_user_message' => $latestUser,
            'has_media' => $hasMedia,
            'is_media_only' => $isMediaOnly,
            'kb_hash' => $kbHash,
            'tone_warmth_enabled' => $toneWarmthEnabled,
            'tone_warmth_mode' => $toneWarmthMode,
            'parsed' => $parsed,
        ];
    }

    /**
     * Sanitize assistant history CTA repetitions and append high-priority override directives.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function preProcessPayload(array $payload, array $ctx): array
    {
        if (! config('cloudflare.satek_guard_enabled', true) || ! ($ctx['is_satek'] ?? false)) {
            return $payload;
        }

        $messages = is_array($payload['messages'] ?? null) ? $payload['messages'] : [];
        if ($messages === []) {
            return $payload;
        }

        $hasPhone = ! empty($ctx['effective_phone']);
        $effectiveLatest = trim((string) ($ctx['normalized_user_message'] ?? $ctx['latest_user_message'] ?? ''));
        $isRecallTurn = $this->lead->isPureMemoryRecallMessage($effectiveLatest);
        $messages = $this->trimHistoryMessages($messages, ! empty($ctx['previous_summary']), $isRecallTurn);

        foreach ($messages as $idx => $message) {
            if (! is_array($message)) {
                continue;
            }
            $role = strtolower((string) ($message['role'] ?? ''));

            if ($role === 'user') {
                if (is_string($message['content'] ?? null)) {
                    $messages[$idx]['content'] = $this->sanitizeUserMessage($message['content']);
                } elseif (is_array($message['content'] ?? null)) {
                    foreach ($message['content'] as $pIdx => $part) {
                        if (is_array($part) && ($part['type'] ?? '') === 'text' && is_string($part['text'] ?? null)) {
                            $messages[$idx]['content'][$pIdx]['text'] = $this->sanitizeUserMessage($part['text']);
                        }
                    }
                }
            } elseif ($hasPhone && $role === 'assistant') {
                if (is_string($message['content'] ?? null) && trim($message['content']) !== '') {
                    $messages[$idx]['content'] = $this->stripContactAskCta($message['content']);
                }
            }
        }

        $systemIndex = null;
        foreach ($messages as $idx => $message) {
            if (is_array($message) && strtolower((string) ($message['role'] ?? '')) === 'system') {
                $systemIndex = $idx;
                break;
            }
        }

        if ($systemIndex !== null && is_string($messages[$systemIndex]['content'] ?? null)) {
            $messages[$systemIndex]['content'] = $this->directiveBuilder->assembleSystemPrompt(
                $messages[$systemIndex]['content'],
                $ctx,
            );
        } elseif ($systemIndex === null) {
            array_unshift($messages, [
                'role' => 'system',
                'content' => $this->directiveBuilder->build($ctx),
            ]);
        }

        $payload['messages'] = $messages;

        return $payload;
    }

    /**
     * Deterministic post-processing of upstream Satek JSON response via the modular ReplyPostProcessors pipeline
     * plus lead/phone/summary integrity reconciliation.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function postProcessResponseBody(array $body, array $ctx): array
    {
        if (! config('cloudflare.satek_guard_enabled', true) || ! ($ctx['is_satek'] ?? false)) {
            return $body;
        }

        $rawContent = $body['choices'][0]['message']['content'] ?? null;
        if (! is_string($rawContent) || trim($rawContent) === '') {
            return $body;
        }

        $decoded = $this->decodeJsonContent($rawContent);
        if (! is_array($decoded) || ! array_key_exists('reply', $decoded)) {
            return $body;
        }

        $this->lastToneWarmthChanges = [];
        $changed = false;
        $reply = is_string($decoded['reply']) ? $decoded['reply'] : (string) $decoded['reply'];

        // Stage 1: Chatbox formatting hygiene (literal \n, Unicode thin-space currency/phone, packed bullets, images)
        $formattedReply = $this->formattingProcessor->process($reply, $ctx);
        if ($formattedReply !== $reply) {
            $reply = $formattedReply;
            $decoded['reply'] = $reply;
            $changed = true;
        }

        // Stage 2: CTA & cliffhanger hygiene
        $ctaCleanedReply = $this->ctaGuardProcessor->process($reply, $ctx);
        if ($ctaCleanedReply !== $reply) {
            $reply = $ctaCleanedReply;
            $decoded['reply'] = $reply;
            $changed = true;
        }

        // Stage 3: Memory recall repair & UX humanization
        $selfRecallReply = $this->memoryRecallProcessor->repairSelfLeadRecallReply($reply, $ctx);
        if ($selfRecallReply !== $reply) {
            $reply = $selfRecallReply;
            $decoded['reply'] = $reply;
            if (is_string($decoded['summary'] ?? null)
                && preg_match('/(?:không\s+liên\s+quan|chỉ\s+hỗ\s+trợ|chưa\s+có\s+thông\s+tin|out\s+of\s+scope|unrelated|ngoài\s+phạm\s+vi|câu\s+hỏi\s+cá\s+nhân|sở\s+thích\s+màu\s+sắc)/ui', $decoded['summary'])) {
                $decoded['summary'] = null;
            }
            $changed = true;
        }

        $uxReply = $this->memoryRecallProcessor->humanizeRoboticRecallReply($reply, $ctx);
        if ($uxReply !== $reply) {
            $reply = $uxReply;
            $decoded['reply'] = $reply;
            $changed = true;
        }

        // Stage 4: Style & pronoun register guard
        $styleGuarded = $this->styleRegisterProcessor->process($reply, $ctx);
        if ($styleGuarded !== $reply) {
            $reply = $styleGuarded;
            $decoded['reply'] = $reply;
            $changed = true;
        }

        // Stage 5: Tone Warmth Guard ("Hiệu đính sự Ngoan" — 0ms deterministic, toggleable in Settings)
        $warmthOutcome = $this->toneWarmthProcessor->inspectAndProcess($reply, $ctx);
        $this->lastToneWarmthChanges = $warmthOutcome['changes'];
        if ($warmthOutcome['reply'] !== $reply) {
            $reply = $warmthOutcome['reply'];
            $decoded['reply'] = $reply;
            $changed = true;
        }

        // Stage 6: Lead phone/name/summary integrity guard
        if ($this->reconcileLeadAndSummary($decoded, $reply, $ctx)) {
            $changed = true;
        }

        if ($changed) {
            $encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
            if (is_string($encoded) && $encoded !== '') {
                $body['choices'][0]['message']['content'] = $encoded;
            }
        }

        return $body;
    }

    /**
     * Reconcile JSON `phone`, `name`, and cumulative `summary` fields with strict anti-hotline / anti-injection guards.
     *
     * @param  array<string, mixed>  $decoded
     * @param  array<string, mixed>  $ctx
     */
    private function reconcileLeadAndSummary(array &$decoded, string $reply, array $ctx): bool
    {
        $changed = false;
        $isPromptInjection = ! empty($ctx['is_prompt_injection']);

        $systemPromptRaw = (string) ($ctx['parsed']['system_prompt'] ?? '');
        $kbOnlyPrompt = preg_replace('/#\s*THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT.*$/us', '', $systemPromptRaw) ?? $systemPromptRaw;
        $systemDigits = $kbOnlyPrompt !== '' ? (preg_replace('/\D+/u', '', $kbOnlyPrompt) ?? '') : '';

        if (array_key_exists('phone', $decoded)) {
            $modelPhone = $this->normalizeOptionalString($decoded['phone']);

            if ($isPromptInjection && $modelPhone !== null) {
                $decoded['phone'] = null;
                $changed = true;
            } elseif ($modelPhone !== null) {
                $sanitizedPhone = $this->lead->sanitizeModelPhone($modelPhone);
                $rawDigits = preg_replace('/\D+/u', '', $modelPhone) ?? '';
                if (str_starts_with($rawDigits, '0084') && strlen($rawDigits) >= 13) {
                    $rawDigits = '0'.substr($rawDigits, 4);
                } elseif (str_starts_with($rawDigits, '84') && strlen($rawDigits) >= 11) {
                    $rawDigits = '0'.substr($rawDigits, 2);
                }
                $checkDigits = $sanitizedPhone !== null ? (preg_replace('/\D+/u', '', $sanitizedPhone) ?? '') : $rawDigits;
                $knownPhoneDigits = is_string($ctx['known_phone'] ?? null)
                    ? (preg_replace('/\D+/u', '', (string) $ctx['known_phone']) ?? '')
                    : '';

                // E1: A company hotline appearing in KB/SSOT is NEVER a customer phone unless it was explicitly passed in known_phone
                $isCompanyNumber = $systemDigits !== ''
                    && $checkDigits !== ''
                    && $checkDigits !== $knownPhoneDigits
                    && str_contains($systemDigits, $checkDigits);

                if ($isCompanyNumber) {
                    $decoded['phone'] = ! empty($ctx['extracted_phone']) ? $ctx['extracted_phone'] : null;
                    $changed = true;
                } elseif ($sanitizedPhone !== $modelPhone) {
                    $decoded['phone'] = $sanitizedPhone ?? (! empty($ctx['extracted_phone']) ? $ctx['extracted_phone'] : null);
                    $changed = true;
                }
            } elseif (! empty($ctx['extracted_phone'])) {
                $decoded['phone'] = $ctx['extracted_phone'];
                $changed = true;
            }
        }

        if (array_key_exists('name', $decoded)) {
            $modelName = $this->normalizeOptionalString($decoded['name']);
            $extractedName = ! empty($ctx['extracted_name']) ? (string) $ctx['extracted_name'] : null;
            $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
            $botRole = mb_strtolower(trim((string) ($parsed['role'] ?? '')), 'UTF-8');
            $brandNames = $this->extractTenantBrandNames($parsed);
            $isBotRoleOrBrandEcho = $modelName !== null && (
                ($botRole !== '' && mb_strtolower($modelName, 'UTF-8') === $botRole)
                || $this->isTenantBrandName($modelName, $brandNames)
            );

            if ($isPromptInjection && $modelName !== null) {
                $decoded['name'] = null;
                $changed = true;
            } elseif ($isBotRoleOrBrandEcho || ($modelName !== null && ! $this->lead->isValidPersonName($modelName))) {
                $decoded['name'] = $extractedName;
                $changed = true;
            } elseif ($extractedName !== null && ($modelName === null || mb_stripos($modelName, $extractedName, 0, 'UTF-8') === false)) {
                $decoded['name'] = $extractedName;
                $changed = true;
            }
        }

        if (array_key_exists('summary', $decoded)) {
            $finalName = $this->normalizeOptionalString($decoded['name'] ?? null) ?: ($ctx['effective_name'] ?? null);
            $finalPhone = $this->normalizeOptionalString($decoded['phone'] ?? null) ?: ($ctx['effective_phone'] ?? null);
            $currentSummary = $this->normalizeOptionalString($decoded['summary']);
            $prevSummary = is_string($ctx['previous_summary'] ?? null) ? trim((string) $ctx['previous_summary']) : '';

            $currentSummary = $this->lead->mergeCumulativeSummary(
                previousSummary: $prevSummary,
                modelSummary: $currentSummary,
                name: $finalName,
                phone: $finalPhone,
                latestUserMessage: (string) ($ctx['latest_user_message'] ?? ''),
                replyTopic: mb_substr($reply, 0, 90, 'UTF-8'),
            );
            $enrichedSummary = $this->ensureLeadInSummary($currentSummary, $finalName, $finalPhone);

            if ($enrichedSummary !== $currentSummary || ($enrichedSummary !== null && ($decoded['summary'] ?? null) !== $enrichedSummary)) {
                $decoded['summary'] = $enrichedSummary;
                $changed = true;
            }
        }

        return $changed;
    }

    // --- Backwards-compatible Facade Delegates ---

    public function stripContactAskCta(string $reply): string
    {
        return $this->ctaGuardProcessor->stripContactAskCta($reply);
    }

    public function stripRedundantNameAskFromCta(string $reply): string
    {
        return $this->ctaGuardProcessor->stripRedundantNameAskFromCta($reply);
    }

    public function stripCliffhangerBait(string $reply): string
    {
        return $this->ctaGuardProcessor->stripCliffhangerBait($reply);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    public function enforceStyleAndRegisterPostGuard(string $reply, array $ctx): string
    {
        $formatted = $this->formattingProcessor->process($reply, $ctx);

        return $this->styleRegisterProcessor->process($formatted, $ctx);
    }

    public function condenseDirectQnaAnswer(string $answer, int $maxChars = 380): ?string
    {
        return $this->styleRegisterProcessor->condenseDirectQnaAnswer($answer, $maxChars);
    }

    public function detectLanguage(string $text): string
    {
        $trimmed = trim($text);
        if ($trimmed === '') {
            return 'vi';
        }

        if (preg_match('/[àáảãạăắằẳẵặâấầẩẫậèéẻẽẹêếềểễệìíỉĩịòóỏõọôốồổỗộơớờởỡợùúủũụưứừửữựỳýỷỹỵđ]/iu', $trimmed)) {
            return 'vi';
        }

        preg_match_all('/\b(?:what|why|how|when|where|who|which|please|want|need|build|websites?|pric(?:e|ing)|cost|services?|english|reply|hello|hi|hey|thanks|thank|do|does|did|didn|don|can|could|would|should|will|is|are|for|about|you|your|my|our|we|have|has|had|allow|allows|supports?|includes?|offers?|provides?|with|from|this|that|these|those|there|their|business|hosting|domains?|servers?|packages?|plans?|quotes?|quotations?|tell|me|policy|privacy|security|payment|refund|warranty|hours|address|working|available|compare|difference|between|cheapest|lowest|starter|best|recommend|budget|monthly|yearly|annual|crypto|mining|game|backups?|transfer|migrate|free|ssl|certificates?|trials?|demo|vat|invoice|tax|accounts?|users?|storage|unlimited|bandwidth|uptime|wordpress|woocommerce|ecommerce|chatbot|ai|renew|renewal|long|take|speak|talk|human|manager|agent|person|staff|right|now|urgent|complaint|angry|terrible|immediately|issue|problem|escalate|representative|operator)\b/i', $trimmed, $enMatches);
        preg_match_all('/\b(?:toi|minh|ban|em|anh|chi|gia|goi|dich|vu|tu|van|khong|duoc|bao|nhieu|sdt|ten|mien|cho|hoi|sao|nho|cung|cap|roi|ma|nhe|nha|vay|the|nao|cu|the)\b/i', $trimmed, $viMatches);

        $enCount = count($enMatches[0]);
        $viCount = count($viMatches[0]);

        if ($enCount >= 2 && $enCount > $viCount) {
            return 'en';
        }

        if ($viCount === 0 && preg_match('/^(?:hi|hello|hey|good\s+(?:morning|afternoon|evening)|howdy)(?:\s+[a-z]{1,12}){0,3}[!?.]*$/i', $trimmed)) {
            return 'en';
        }

        return 'vi';
    }

    /**
     * @return array<string, mixed>|null
     */
    public function decodeJsonContent(string $rawText): ?array
    {
        $trimmed = trim($rawText);
        $decoded = json_decode($trimmed, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $trimmed, $matches)) {
            $decoded = json_decode($matches[1], true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $firstBrace = strpos($trimmed, '{');
        $lastBrace = strrpos($trimmed, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $decoded = json_decode(substr($trimmed, $firstBrace, $lastBrace - $firstBrace + 1), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    private function buildOverrideDirective(array $ctx): string
    {
        return $this->directiveBuilder->build($ctx);
    }

    /**
     * Keep recent conversation turns lean so rolling summary carries long-term memory without bloating prompt tokens.
     *
     * @param  array<int, mixed>  $messages
     * @return array<int, mixed>
     */
    private function trimHistoryMessages(array $messages, bool $hasSummary, bool $isRecallTurn): array
    {
        $baseLimit = max(2, (int) config('cloudflare.max_history_messages', 6));
        $limit = ($isRecallTurn || ! $hasSummary) ? max($baseLimit, 8) : $baseLimit;

        $systemMsgs = [];
        $nonSystem = [];
        foreach ($messages as $msg) {
            if (! is_array($msg)) {
                continue;
            }
            $role = strtolower((string) ($msg['role'] ?? ''));
            if ($role === 'system' || $role === 'developer') {
                $systemMsgs[] = $msg;
            } else {
                $nonSystem[] = $msg;
            }
        }

        // Keep at most `$limit` prior turns plus the latest user message
        $keepCount = $limit + 1;
        if (count($nonSystem) > $keepCount) {
            $nonSystem = array_slice($nonSystem, -$keepCount);
        }

        // Compact verbose older assistant replies (> 1 turn ago) while keeping the immediately preceding reply intact
        $lastAssistantIdx = null;
        for ($i = count($nonSystem) - 2; $i >= 0; $i--) {
            if (strtolower((string) ($nonSystem[$i]['role'] ?? '')) === 'assistant') {
                $lastAssistantIdx = $i;
                break;
            }
        }

        foreach ($nonSystem as $i => $msg) {
            if ($i === $lastAssistantIdx || strtolower((string) ($msg['role'] ?? '')) !== 'assistant') {
                continue;
            }
            if (is_string($msg['content'] ?? null) && mb_strlen($msg['content'], 'UTF-8') > 340) {
                $nonSystem[$i]['content'] = rtrim(mb_substr($msg['content'], 0, 320, 'UTF-8')).'…';
            }
        }

        return array_merge($systemMsgs, $nonSystem);
    }

    private function ensureLeadInSummary(?string $summary, ?string $name, ?string $phone): ?string
    {
        if ($name === null && $phone === null) {
            return $summary;
        }

        $base = $summary ?? '';
        $hasPhone = $phone === null || str_contains($base, $phone);
        $hasName = $name === null || mb_stripos($base, $name, 0, 'UTF-8') !== false;

        if ($hasPhone && $hasName) {
            return $summary;
        }

        $parts = [];
        if ($name !== null) {
            $parts[] = $name;
        }
        if ($phone !== null) {
            $parts[] = $phone;
        }

        $prefix = '[KH: '.implode(' - ', $parts).']';

        return $base !== '' ? trim($prefix.' '.$base) : $prefix;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function expectsSatekJsonSchema(array $payload): bool
    {
        $format = $payload['response_format'] ?? null;
        if (! is_array($format)) {
            return false;
        }

        $props = $format['json_schema']['schema']['properties'] ?? null;
        if (! is_array($props)) {
            return false;
        }

        return array_key_exists('reply', $props)
            && (array_key_exists('phone', $props) || array_key_exists('summary', $props));
    }

    /**
     * @param  array<int, mixed>  $messages
     */
    private function latestUserHasMedia(array $messages): bool
    {
        for ($i = count($messages) - 1; $i >= 0; $i--) {
            $msg = $messages[$i] ?? null;
            if (! is_array($msg) || strtolower((string) ($msg['role'] ?? '')) !== 'user') {
                continue;
            }

            $content = $msg['content'] ?? null;
            if (is_array($content)) {
                foreach ($content as $part) {
                    if (is_array($part) && in_array((string) ($part['type'] ?? ''), ['image_url', 'file', 'input_audio'], true)) {
                        return true;
                    }
                }
            }

            if (is_string($content) && preg_match('/\[(?:Khách\s+hàng\s+đính\s+kèm|Hình\s+ảnh\s+đính\s+kèm|Tệp\s+đính\s+kèm)/ui', $content)) {
                return true;
            }

            return false;
        }

        return false;
    }

    private function isMediaOnlyMessage(string $latestUser): bool
    {
        $withoutPlaceholders = preg_replace('/\[(?:Khách\s+hàng\s+đính\s+kèm|Hình\s+ảnh\s+đính\s+kèm|Tệp\s+đính\s+kèm)[^\]]*\]/ui', '', $latestUser) ?? $latestUser;
        $cleanText = trim(preg_replace('/\s+/u', ' ', $withoutPlaceholders) ?? $withoutPlaceholders);

        return mb_strlen($cleanText, 'UTF-8') < 12;
    }

    /**
     * @return list<string>
     */
    public function getLastToneWarmthChanges(): array
    {
        return $this->lastToneWarmthChanges;
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function computeKnowledgeHash(array $parsed, string $language, bool $toneWarmthEnabled = true, string $toneWarmthMode = 'balanced'): string
    {
        $systemPrompt = (string) ($parsed['system_prompt'] ?? '');
        $qnaRaw = '';
        if (preg_match('/<qna_list>.*?<\/qna_list>/su', $systemPrompt, $m)) {
            $qnaRaw = $m[0];
        }
        $kbRaw = '';
        if (preg_match('/<knowledge_base>.*?<\/knowledge_base>/su', $systemPrompt, $m)) {
            $kbRaw = $m[0];
        }
        $plainPromptFallback = ($qnaRaw === '' && $kbRaw === '') ? trim($systemPrompt) : '';

        $fingerprint = implode('||', [
            self::KB_HASH_ALGO_VERSION,
            (string) ($parsed['role'] ?? ''),
            (string) ($parsed['dialogue_tone'] ?? ''),
            (string) ($parsed['response_style'] ?? ''),
            (string) ($parsed['response_length'] ?? ''),
            (string) ($parsed['instructions'] ?? ''),
            (string) ($parsed['fallback_raw'] ?? ''),
            $qnaRaw,
            $kbRaw,
            $plainPromptFallback,
            $language,
            $toneWarmthEnabled ? 'tw1:'.$toneWarmthMode : 'tw0',
        ]);

        return hash('sha256', $fingerprint);
    }

    public function isPromptInjectionAttempt(string $text): bool
    {
        return $this->securityPatterns->isPromptInjection($text);
    }

    public function isHardSecurityAttack(string $text): bool
    {
        return $this->securityPatterns->isHardSecurityAttack($text);
    }

    /**
     * @param  array<string, mixed>  $ctx
     */
    public function isAbuseBurst(?string $tokenName, array $ctx): bool
    {
        if (! config('cloudflare.abuse_burst_shield', true)) {
            return false;
        }

        $latest = trim((string) ($ctx['latest_user_message'] ?? ''));
        if (mb_strlen($latest, 'UTF-8') < 12) {
            return false;
        }

        $limit = max(3, (int) config('cloudflare.abuse_duplicate_limit_per_min', 8));
        $tenant = trim((string) ($tokenName ?: 'anon'));
        $kbHash = (string) ($ctx['kb_hash'] ?? 'default');
        $msgHash = hash('sha256', mb_strtolower(preg_replace('/\s+/u', ' ', $latest) ?? $latest, 'UTF-8'));
        $cacheKey = 'satek_abuse_burst:'.hash('sha256', $tenant.'|'.$kbHash.'|'.$msgHash);

        try {
            $count = (int) Cache::get($cacheKey, 0) + 1;
            Cache::put($cacheKey, $count, 60);

            return $count > $limit;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Build a 0-token, schema-compliant fast-path refusal respecting FE pronoun register & response style (E5).
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function buildFastPathRefusalBody(array $ctx, array $payload, string $reason = 'security'): array
    {
        $summary = $this->ensureLeadInSummary(
            $ctx['previous_summary'] ?? null,
            $ctx['effective_name'] ?? null,
            $ctx['effective_phone'] ?? null,
        );

        return $this->refusalBuilder->build($ctx, $payload, $summary, $reason);
    }

    public function extractPrimaryContactHint(string $systemPrompt): ?string
    {
        return $this->refusalBuilder->extractPrimaryContactHint($systemPrompt);
    }

    public function sanitizeUserMessage(string $text): string
    {
        if ($text === '' || ! str_contains($text, '<')) {
            return $text;
        }

        return (string) preg_replace(
            '/<\/?\s*(?:knowledge_base|qna_list|file|system|instructions|prompt|assistant|developer)\b[^>]*>/i',
            ' ',
            $text
        );
    }

    /**
     * Dynamically extract tenant organization/brand names from FE `role` and KB company headers
     * so no tenant's brand name is ever misclassified as a customer's personal name.
     *
     * @param  array<string, mixed>  $parsed
     * @return list<string>
     */
    private function extractTenantBrandNames(array $parsed): array
    {
        $brands = [];
        $role = trim((string) ($parsed['role'] ?? ''));
        $kbOnly = preg_replace('/#\s*THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT.*$/us', '', (string) ($parsed['system_prompt'] ?? ''))
            ?? (string) ($parsed['system_prompt'] ?? '');

        if ($role !== '' && preg_match('/(?:tư\s+vấn|hỗ\s+trợ|bán\s+hàng|giải\s+pháp|nha\s+khoa|phòng\s+khám|công\s+ty|trợ\s+lý(?:\s+AI)?)\s+([A-ZÀ-Ỹ][A-Za-z0-9À-ỹ\-]{2,24}(?:\s+[A-ZÀ-Ỹ][A-Za-z0-9À-ỹ\-]{1,20})?)\s*$/u', $role, $m)) {
            $brands[] = mb_strtolower(trim($m[1]), 'UTF-8');
        }

        if ($kbOnly !== '' && preg_match_all('/Công\s+ty\s+(?:TNHH|CP|Cổ\s+phần)\s+([A-ZÀ-Ỹ][A-Za-z0-9À-ỹ\-]{2,24})/u', $kbOnly, $cm)) {
            foreach ($cm[1] as $cName) {
                $brands[] = mb_strtolower(trim($cName), 'UTF-8');
            }
        }

        if ($kbOnly !== '' && preg_match_all('/https?:\/\/(?:www\.)?([a-z0-9\-]{3,24})\.(?:vn|com|net|org|io)\b/i', $kbOnly, $dm)) {
            foreach ($dm[1] as $dom) {
                $domLower = strtolower(trim($dom));
                if (! in_array($domLower, ['zalo', 'facebook', 'google', 'youtube', 'tiktok', 'instagram'], true)) {
                    $brands[] = $domLower;
                }
            }
        }

        return array_values(array_unique(array_filter($brands, static fn (string $b): bool => mb_strlen($b, 'UTF-8') >= 3)));
    }

    /**
     * @param  list<string>  $brandNames
     */
    private function isTenantBrandName(string $candidate, array $brandNames): bool
    {
        if ($brandNames === []) {
            return false;
        }

        $lower = mb_strtolower(trim($candidate), 'UTF-8');

        return in_array($lower, $brandNames, true);
    }

    private function normalizeOptionalString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '' || in_array(strtolower($trimmed), ['null', 'none', 'n/a'], true)) {
            return null;
        }

        return $trimmed;
    }
}
