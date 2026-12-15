<?php

namespace App\Services\Satek;

class SatekHallucinationGuardService
{
    public function __construct(
        private readonly SatekChatGuardService $chatGuard,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) config('cloudflare.hallucination_guard_enabled', true);
    }

    public function isAutoRepairEnabled(): bool
    {
        return (bool) config('cloudflare.hallucination_auto_repair', true);
    }

    /**
     * Deterministically verify every price figure, URL, contact (email/hotline), and promo discount %
     * in the LLM reply against the full source KB/Q&A.
     * Works across ANY industry (IT, Dental, Real Estate, E-commerce, Education, etc.).
     *
     * @return array{
     *     ok: bool,
     *     ungrounded_prices: list<string>,
     *     ungrounded_urls: list<string>,
     *     ungrounded_contacts: list<string>,
     *     ungrounded_discounts: list<string>,
     *     language_mismatch: bool
     * }
     */
    public function auditReply(string $reply, string $sourceKnowledgeText, string $expectedLanguage = 'vi'): array
    {
        $empty = [
            'ok' => true,
            'ungrounded_prices' => [],
            'ungrounded_urls' => [],
            'ungrounded_contacts' => [],
            'ungrounded_discounts' => [],
            'language_mismatch' => false,
        ];

        if (trim($reply) === '' || trim($sourceKnowledgeText) === '') {
            return $empty;
        }

        // 1. Price Grounding Audit (source prices + exact multi-month / valid-discount derived totals)
        $sourcePriceEntries = $this->extractPriceEntries($sourceKnowledgeText);
        $sourcePrices = [];
        foreach ($sourcePriceEntries as $sp) {
            $sourcePrices[$sp['key']] = true;
        }
        $sourcePercents = $this->extractNormalizedPercents($sourceKnowledgeText);
        $derivedPrices = $this->buildDerivedSafePriceMap($sourcePriceEntries, $sourcePercents, $reply);

        $replyPrices = $this->extractPriceEntries($reply);
        $ungroundedPrices = [];

        foreach ($replyPrices as $entry) {
            $key = $entry['key'];
            // Free / 0đ is always grounded as a non-price indicator
            if ($entry['amount'] === 0) {
                continue;
            }
            if (! isset($sourcePrices[$key]) && ! isset($derivedPrices[$key])) {
                $ungroundedPrices[$entry['raw']] = true;
            }
        }

        // 2. URL Grounding Audit
        $sourceUrls = $this->extractNormalizedUrls($sourceKnowledgeText);
        $sourceOrigins = $this->extractOrigins($sourceUrls);
        $replyUrls = $this->extractUrlEntries($reply);
        $ungroundedUrls = [];

        // Only enforce strict URL grounding when source text actually contains URLs
        if ($sourceUrls !== []) {
            foreach ($replyUrls as $urlEntry) {
                $norm = $urlEntry['normalized'];
                if (isset($sourceUrls[$norm]) || isset($sourceOrigins[$norm])) {
                    continue;
                }
                $ungroundedUrls[$urlEntry['raw']] = true;
            }
        }

        // 3. Contact Grounding Audit (Emails & Hotlines/Phones) — only enforced when source contains them
        $ungroundedContacts = [];
        $sourceEmails = $this->extractNormalizedEmails($sourceKnowledgeText);
        if ($sourceEmails !== []) {
            foreach ($this->extractEmailEntries($reply) as $emailEntry) {
                if (! isset($sourceEmails[$emailEntry['normalized']])) {
                    $ungroundedContacts[$emailEntry['raw']] = true;
                }
            }
        }

        $sourcePhones = $this->extractNormalizedContactPhones($sourceKnowledgeText);
        if ($sourcePhones !== []) {
            foreach ($this->extractContactPhoneEntries($reply) as $phoneEntry) {
                if (! isset($sourcePhones[$phoneEntry['normalized']])) {
                    $ungroundedContacts[$phoneEntry['raw']] = true;
                }
            }
        }

        // 4. Promotional Discount % Grounding Audit (only for affirmative promo/discount claims)
        $ungroundedDiscounts = [];
        foreach ($this->extractPromoDiscountEntries($reply) as $discEntry) {
            if ($discEntry['normalized'] === '0') {
                continue;
            }
            if (! isset($sourcePercents[$discEntry['normalized']])) {
                $ungroundedDiscounts[$discEntry['raw']] = true;
            }
        }

        // 5. Language Consistency Audit (catches Vietnamese KB copy-paste leaking into English replies)
        $languageMismatch = $expectedLanguage === 'en'
            && config('cloudflare.language_consistency_guard', true)
            && $this->hasUnexpectedVietnameseInEnglishReply($reply, $sourceKnowledgeText);

        $badPrices = array_keys($ungroundedPrices);
        $badUrls = array_keys($ungroundedUrls);
        $badContacts = array_keys($ungroundedContacts);
        $badDiscounts = array_keys($ungroundedDiscounts);

        return [
            'ok' => $badPrices === []
                && $badUrls === []
                && $badContacts === []
                && $badDiscounts === []
                && ! $languageMismatch,
            'ungrounded_prices' => $badPrices,
            'ungrounded_urls' => $badUrls,
            'ungrounded_contacts' => $badContacts,
            'ungrounded_discounts' => $badDiscounts,
            'language_mismatch' => $languageMismatch,
        ];
    }

    /**
     * Audit a full OpenAI-compatible response body containing Satek JSON `{name, phone, summary, reply}`.
     *
     * @param  array<string, mixed>  $responseBody
     * @param  array<string, mixed>  $ctx
     * @return array{
     *     ok: bool,
     *     reply: string,
     *     ungrounded_prices: list<string>,
     *     ungrounded_urls: list<string>,
     *     ungrounded_contacts: list<string>,
     *     ungrounded_discounts: list<string>,
     *     language_mismatch: bool
     * }
     */
    public function auditResponseBody(array $responseBody, array $ctx): array
    {
        $empty = [
            'ok' => true,
            'reply' => '',
            'ungrounded_prices' => [],
            'ungrounded_urls' => [],
            'ungrounded_contacts' => [],
            'ungrounded_discounts' => [],
            'language_mismatch' => false,
        ];

        $rawContent = $responseBody['choices'][0]['message']['content'] ?? null;
        if (! is_string($rawContent) || trim($rawContent) === '') {
            return $empty;
        }

        $decoded = $this->chatGuard->decodeJsonContent($rawContent);
        if (! is_array($decoded) || ! is_string($decoded['reply'] ?? null)) {
            return $empty;
        }

        $sourceText = (string) ($ctx['parsed']['system_prompt'] ?? '');
        $historyUsers = is_array($ctx['parsed']['history_user_messages'] ?? null)
            ? $ctx['parsed']['history_user_messages']
            : [];
        foreach ($historyUsers as $histMsg) {
            $histTrim = trim((string) $histMsg);
            if ($histTrim !== '' && ! $this->chatGuard->isPromptInjectionAttempt($histTrim)) {
                // Whitelist numbers/emails/budgets/phones provided by the customer in earlier turns (e.g. Turn 1 phone with dots)
                $sourceText .= "\n".$histTrim;
            }
        }
        $latestUser = trim((string) ($ctx['latest_user_message'] ?? ''));
        if ($latestUser !== '' && empty($ctx['is_prompt_injection'])) {
            $sourceText .= "\n".$latestUser;
        }
        $effectivePhone = is_string($ctx['effective_phone'] ?? null) ? trim($ctx['effective_phone']) : '';
        if ($effectivePhone !== '') {
            // Always allow confirming the customer's own known phone number
            $sourceText .= "\n".$effectivePhone;
        }

        $expectedLanguage = (string) ($ctx['language'] ?? 'vi');
        $audit = $this->auditReply($decoded['reply'], $sourceText, $expectedLanguage);

        return [
            'ok' => $audit['ok'],
            'reply' => $decoded['reply'],
            'ungrounded_prices' => $audit['ungrounded_prices'],
            'ungrounded_urls' => $audit['ungrounded_urls'],
            'ungrounded_contacts' => $audit['ungrounded_contacts'],
            'ungrounded_discounts' => $audit['ungrounded_discounts'],
            'language_mismatch' => $audit['language_mismatch'],
        ];
    }

    /**
     * Build a focused 1-shot self-correction payload asking the LLM to remove ungrounded figures/URLs.
     *
     * @param  array<string, mixed>  $upstreamPayload
     * @param  array{ungrounded_prices: list<string>, ungrounded_urls: list<string>}  $audit
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function buildRepairPayload(array $upstreamPayload, string $badReply, array $audit, array $ctx): array
    {
        $hasFactErrors = ($audit['ungrounded_prices'] ?? []) !== []
            || ($audit['ungrounded_urls'] ?? []) !== []
            || ($audit['ungrounded_contacts'] ?? []) !== []
            || ($audit['ungrounded_discounts'] ?? []) !== [];
        $langMismatch = ! empty($audit['language_mismatch']);

        if ($langMismatch && ! $hasFactErrors) {
            // Pure English repair prompt so Groq/CF never gets primed back into Vietnamese
            $correctionPrompt = implode("\n", [
                '[CRITICAL LANGUAGE VIOLATION - REWRITE IN ENGLISH ONLY]',
                'Your previous draft contained Vietnamese text even though the customer asked in ENGLISH.',
                'Requirements:',
                '1. Translate and rewrite the ENTIRE JSON `reply` and `summary` fields in 100% natural ENGLISH ONLY.',
                '2. Do NOT output any Vietnamese sentences or phrases (except exact Vietnamese proper addresses or decree IDs if needed).',
                '3. Keep all grounded prices, conditions, and URLs strictly accurate to <knowledge_base> / <qna_list>.',
            ]);
        } else {
            $issues = [];
            if (($audit['ungrounded_prices'] ?? []) !== []) {
                $issues[] = 'Mức giá KHÔNG tồn tại trong tài liệu nguồn: '.implode(', ', $audit['ungrounded_prices']);
            }
            if (($audit['ungrounded_urls'] ?? []) !== []) {
                $issues[] = 'Đường dẫn URL KHÔNG tồn tại trong tài liệu nguồn: '.implode(', ', $audit['ungrounded_urls']);
            }
            if (($audit['ungrounded_contacts'] ?? []) !== []) {
                $issues[] = 'Email/Hotline KHÔNG tồn tại trong tài liệu nguồn: '.implode(', ', $audit['ungrounded_contacts']);
            }
            if (($audit['ungrounded_discounts'] ?? []) !== []) {
                $issues[] = 'Mức % giảm giá/khuyến mãi KHÔNG tồn tại trong tài liệu nguồn: '.implode(', ', $audit['ungrounded_discounts']);
            }
            if ($langMismatch) {
                $issues[] = 'CRITICAL: Customer asked in ENGLISH -> rewrite the ENTIRE reply and summary 100% in natural ENGLISH ONLY.';
            }

            $langNote = ($ctx['language'] ?? 'vi') === 'en'
                ? 'Rewrite the ENTIRE `reply` and `summary` strictly in 100% natural ENGLISH ONLY.'
                : 'Viết lại trường `reply` bằng tiếng Việt tự nhiên.';

            $correctionPrompt = implode("\n", [
                '[KIỂM ĐỊNH CHỐNG BỊA DỮ LIỆU - BẮT BUỘC SỬA NGAY]',
                'Bản nháp trước vi phạm quy tắc trung thực vì chứa thông tin KHÔNG CÓ trong <knowledge_base> / <qna_list>:',
                '- '.implode("\n- ", $issues),
                'Yêu cầu bắt buộc:',
                '1. XÓA HOÀN TOÀN các mức giá, cấu hình hoặc đường dẫn bị cảnh báo ở trên.',
                '2. GIỮ NGUYÊN toàn bộ các tên gói, thông số và mức giá HỢP LỆ xuất hiện nguyên văn trong <knowledge_base> / <qna_list>; KHÔNG xóa cả câu trả lời thành "chưa có thông tin" nếu tài liệu có sẵn gói khách hỏi.',
                '3. CHỈ khi tài liệu thực sự không có gói hoặc mức giá khách hỏi, mới thông báo thẳng thắn rằng hệ thống hiện chưa có thông tin/bảng giá niêm yết cho mục đó. Tuyệt đối không suy diễn hay bịa số.',
                '4. '.$langNote,
            ]);
        }

        $messages = is_array($upstreamPayload['messages'] ?? null) ? $upstreamPayload['messages'] : [];
        $messages[] = [
            'role' => 'assistant',
            'content' => $badReply,
        ];
        $messages[] = [
            'role' => 'user',
            'content' => $correctionPrompt,
        ];

        $upstreamPayload['messages'] = $messages;
        $upstreamPayload['temperature'] = 0.0;

        return $upstreamPayload;
    }

    /**
     * Safe abstention fallback: strip lines/sentences containing still-ungrounded prices or URLs
     * so 0% invented figures can ever leak to end customers.
     *
     * @param  array<string, mixed>  $responseBody
     * @param  array{ungrounded_prices: list<string>, ungrounded_urls: list<string>}  $audit
     * @return array<string, mixed>
     */
    public function applySafeAbstentionToBody(array $responseBody, array $audit, string $language = 'vi'): array
    {
        $rawContent = $responseBody['choices'][0]['message']['content'] ?? null;
        if (! is_string($rawContent) || trim($rawContent) === '') {
            return $responseBody;
        }

        $decoded = $this->chatGuard->decodeJsonContent($rawContent);
        if (! is_array($decoded) || ! is_string($decoded['reply'] ?? null)) {
            return $responseBody;
        }

        $decoded['reply'] = $this->applySafeAbstention($decoded['reply'], $audit, $language);

        $encoded = json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        if (is_string($encoded) && $encoded !== '') {
            $responseBody['choices'][0]['message']['content'] = $encoded;
        }

        return $responseBody;
    }

    /**
     * @param  array{ungrounded_prices: list<string>, ungrounded_urls: list<string>}  $audit
     */
    public function applySafeAbstention(string $reply, array $audit, string $language = 'vi'): string
    {
        $badTokens = array_merge(
            $audit['ungrounded_prices'] ?? [],
            $audit['ungrounded_urls'] ?? [],
            $audit['ungrounded_contacts'] ?? [],
            $audit['ungrounded_discounts'] ?? []
        );
        if ($badTokens === []) {
            return $reply;
        }

        $lines = preg_split('/\R/u', trim($reply)) ?: [$reply];
        $keptLines = [];

        foreach ($lines as $line) {
            // Normalize thin/non-breaking spaces (\u202F, \u00A0, \u2009) so gpt-oss-120b formatting always matches
            $normLine = preg_replace('/[\x{00A0}\x{202F}\x{2009}]+/u', ' ', $line) ?? $line;
            $containsBad = false;
            foreach ($badTokens as $tok) {
                $normTok = preg_replace('/[\x{00A0}\x{202F}\x{2009}]+/u', ' ', $tok) ?? $tok;
                if ($normTok !== '' && mb_stripos($normLine, $normTok, 0, 'UTF-8') !== false) {
                    $containsBad = true;
                    break;
                }
            }
            if (! $containsBad) {
                $keptLines[] = $line;
            }
        }

        $clean = trim(implode("\n", $keptLines));
        $clean = preg_replace('/\R{3,}/u', "\n\n", $clean) ?? $clean;

        $disclaimer = $language === 'en'
            ? 'Some specific pricing or package details for your request are not listed in our official documentation yet. Our consultant will review and share the exact quotation with you.'
            : 'Hiện bảng giá hoặc thông tin chi tiết cho mục bạn hỏi chưa được niêm yết đầy đủ trong tài liệu chính thức. Chuyên viên tư vấn sẽ kiểm tra và gửi báo giá chính xác nhất cho bạn.';

        if ($clean === '' || mb_strlen($clean, 'UTF-8') < 15) {
            return $disclaimer;
        }

        return $clean."\n\n".$disclaimer;
    }

    /**
     * @return array<string, true>
     */
    public function extractPriceMap(string $text): array
    {
        $map = [];
        foreach ($this->extractPriceEntries($text) as $entry) {
            $map[$entry['key']] = true;
        }

        return $map;
    }

    /**
     * Extract and normalize all monetary figures from text across VND and USD formats.
     *
     * @return list<array{raw: string, currency: string, amount: int, key: string}>
     */
    public function extractPriceEntries(string $text): array
    {
        $entries = [];
        // Normalize thin spaces / non-breaking spaces (e.g. \u202f used by gpt-oss-120b)
        $clean = preg_replace('/[\x{00A0}\x{202F}\x{2009}]+/u', ' ', $text) ?? $text;

        $patterns = [
            // 1. VND with tỷ / billion (e.g. 2.5 tỷ, 1,8 ty, 2 billion VND)
            [
                'regex' => '/(?<![\d.,])(\d{1,4}(?:[.,]\d{1,2})?)\s*(?:tỷ|ty|tỉ|ti|billion(?:\s+vnd)?)\b/iu',
                'currency' => 'VND',
                'multiplier' => 1_000_000_000,
                'decimal' => true,
            ],
            // 2. VND with triệu / tr / million (e.g. 7.9 triệu, 14,9tr, 4.9 million VND)
            [
                'regex' => '/(?<![\d.,])(\d{1,4}(?:[.,]\d{1,3})?)\s*(?:triệu|trieu|tr(?![a-zà-ỹ])|million(?:\s+vnd)?)\b/iu',
                'currency' => 'VND',
                'multiplier' => 1_000_000,
                'decimal' => true,
            ],
            // 3. VND with k / nghìn / ngàn (e.g. 900k, 300k/tháng, 150 nghìn)
            [
                'regex' => '/(?<![\d.,$])(\d{1,5}(?:[.,]\d{1,2})?)\s*(?:k(?:\s*vnd|\s*đ)?(?=\b|\/|$|\s|[,.;:!?)\]])|nghìn|nghin|ngàn|ngan)\b/iu',
                'currency' => 'VND',
                'multiplier' => 1_000,
                'decimal' => true,
            ],
            // 4. Full VND numbers with currency unit (e.g. 19.000đ, 4,900,000 VND, 1.200.000 đồng)
            [
                'regex' => '/(?<![\d.,])(\d{1,3}(?:[.,]\d{3})+|\d{1,9})\s*(?:đ(?:ồng)?|dong|vnđ|vnd)(?=\b|\/|$|\s|[,.;:!?)\]])/iu',
                'currency' => 'VND',
                'multiplier' => 1,
                'decimal' => false,
            ],
            // 5. USD with leading $ (e.g. $99, $1,200, NOT "$900k VND")
            [
                'regex' => '/\$\s*(\d{1,3}(?:,\d{3})+|\d{1,6}(?:\.\d{1,2})?)(?!\s*(?:k|tr|triệu|vnd|vnđ|đ))/iu',
                'currency' => 'USD',
                'multiplier' => 1,
                'decimal' => true,
            ],
            // 6. USD with trailing USD (e.g. 99 USD, 1,500 USD)
            [
                'regex' => '/(?<![\d.,])(\d{1,3}(?:[.,]\d{3})+|\d{1,6})\s*usd\b/iu',
                'currency' => 'USD',
                'multiplier' => 1,
                'decimal' => false,
            ],
        ];

        foreach ($patterns as $spec) {
            if (! preg_match_all($spec['regex'], $clean, $matches, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($matches as $m) {
                $raw = trim($m[0]);
                $numStr = trim($m[1]);
                $amount = $this->parseMoneyNumber($numStr, $spec['multiplier'], $spec['decimal']);
                if ($amount === null) {
                    continue;
                }
                // Guard: ignore tiny bare numbers like "0đ" handled separately or false positive "1k" if not currency? No, 1k = 1000 is valid.
                $entries[] = [
                    'raw' => $raw,
                    'currency' => $spec['currency'],
                    'amount' => $amount,
                    'key' => $spec['currency'].':'.$amount,
                ];
            }
        }

        return $entries;
    }

    private function parseMoneyNumber(string $numStr, int $multiplier, bool $allowDecimal): ?int
    {
        if ($numStr === '') {
            return null;
        }

        if (! $allowDecimal) {
            $digits = preg_replace('/[.,]/', '', $numStr) ?? '';
            if ($digits === '' || ! ctype_digit($digits)) {
                return null;
            }

            return (int) $digits * $multiplier;
        }

        // Handle thousand separators like "1,200" (USD / k) vs decimal fractions of million/billion like "3.588 triệu" (= 3,588,000, NEVER 3.588 billion!)
        $isThousandGrouped = (bool) preg_match('/^\d{1,3}(?:[.,]\d{3})+$/', $numStr);
        $hasMultipleGroups = (bool) preg_match('/^\d{1,3}(?:[.,]\d{3}){2,}$/', $numStr);
        if ($isThousandGrouped && ($multiplier < 1_000_000 || $hasMultipleGroups)) {
            $digits = preg_replace('/[.,]/', '', $numStr) ?? '';

            return (int) $digits * $multiplier;
        }

        $normalized = str_replace(',', '.', $numStr);
        if (! is_numeric($normalized)) {
            return null;
        }

        return (int) round((float) $normalized * $multiplier);
    }

    /**
     * Allow exact multi-period / valid-discount mathematical totals derived from real listed VND prices
     * (e.g. 69.000đ/mo x 12 = 828.000đ/yr, or with 30% discount ≈ 580.000đ/yr) ONLY when the reply
     * discusses period/discount context, never allowing arbitrary fabricated prices.
     *
     * @param  list<array{raw: string, currency: string, amount: int, key: string}>  $sourcePriceEntries
     * @param  array<string, true>  $sourcePercents
     * @return array<string, true>
     */
    private function buildDerivedSafePriceMap(array $sourcePriceEntries, array $sourcePercents, string $reply): array
    {
        if (! preg_match('/(?:năm|tháng|thời\s*hạn|tổng|giảm|tiết\s*kiệm|year|month|annual|total|discount)/ui', $reply)) {
            return [];
        }

        $hasDiscountContext = preg_match('/(?:\d+\s*%|giảm|ưu\s*đãi|discount|save)/ui', $reply) === 1;
        $validPercents = [];
        if ($hasDiscountContext) {
            foreach (array_keys($sourcePercents) as $pctStr) {
                $pct = (float) $pctStr;
                if ($pct > 0.0 && $pct <= 90.0) {
                    $validPercents[] = $pct;
                }
            }
        }

        $hasVatContext = preg_match('/\bVAT\b|thuế\s+giá\s+trị\s+gia\s+tăng/ui', $reply) === 1;

        $derived = [];
        foreach ($sourcePriceEntries as $sp) {
            if ($sp['currency'] !== 'VND' || $sp['amount'] <= 0 || $sp['amount'] > 50_000_000) {
                continue;
            }

            $base = $sp['amount'];
            if ($hasVatContext) {
                foreach ([1.08, 1.10] as $vatFactor) {
                    $withVat = (int) round($base * $vatFactor);
                    $derived['VND:'.$withVat] = true;
                    $derived['VND:'.(int) (round($withVat / 1000) * 1000)] = true;
                }
            }

            foreach ([3, 6, 12, 24, 36] as $months) {
                $periodTotal = $base * $months;
                $derived['VND:'.$periodTotal] = true;

                // Also allow per-month vs per-year discount math when a grounded discount % exists in KB
                foreach ($validPercents as $pct) {
                    $factor = (100.0 - $pct) / 100.0;
                    foreach ([$base * $factor, $periodTotal * $factor] as $discounted) {
                        $exact = (int) round($discounted);
                        $roundedK = (int) (round($discounted / 1000) * 1000);
                        $ceilK = (int) (ceil($discounted / 1000) * 1000);
                        $floorK = (int) (floor($discounted / 1000) * 1000);
                        foreach ([$exact, $roundedK, $ceilK, $floorK] as $val) {
                            if ($val > 0) {
                                $derived['VND:'.$val] = true;
                            }
                        }
                    }
                }
            }
        }

        return $derived;
    }

    /**
     * @return list<array{raw: string, normalized: string}>
     */
    private function extractUrlEntries(string $text): array
    {
        // Prevent literal JSON "\n" / "\r" / "\t" escape artifacts or markdown tokens from sticking onto a valid URL
        $cleanText = str_replace(['\\n', '\\r', '\\t'], "\n", $text);
        if (! preg_match_all('/https?:\/\/[^\s\\\\\)\]>,"\'\`\*\x{3002}]+/iu', $cleanText, $matches)) {
            return [];
        }

        $entries = [];
        foreach ($matches[0] as $raw) {
            $cleanRaw = rtrim($raw, '.,;:!?`*\\');
            $normalized = $this->normalizeUrl($cleanRaw);
            if ($normalized !== '') {
                $entries[] = ['raw' => $cleanRaw, 'normalized' => $normalized];
            }
        }

        return $entries;
    }

    /**
     * @return array<string, true>
     */
    private function extractNormalizedUrls(string $text): array
    {
        $map = [];
        foreach ($this->extractUrlEntries($text) as $entry) {
            $map[$entry['normalized']] = true;
        }

        return $map;
    }

    /**
     * @param  array<string, true>  $normalizedUrls
     * @return array<string, true>
     */
    private function extractOrigins(array $normalizedUrls): array
    {
        $origins = [];
        foreach (array_keys($normalizedUrls) as $url) {
            $parts = parse_url($url);
            if (is_array($parts) && ! empty($parts['scheme']) && ! empty($parts['host'])) {
                $origins[strtolower($parts['scheme'].'://'.$parts['host'])] = true;
            }
        }

        return $origins;
    }

    private function normalizeUrl(string $url): string
    {
        $parts = parse_url(trim($url));
        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return '';
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        $path = isset($parts['path']) ? rtrim($parts['path'], '/') : '';
        $query = isset($parts['query']) && $parts['query'] !== '' ? '?'.$parts['query'] : '';

        return "{$scheme}://{$host}{$path}{$query}";
    }

    /**
     * @return list<array{raw: string, normalized: string}>
     */
    private function extractEmailEntries(string $text): array
    {
        if (! preg_match_all('/\b[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}\b/i', $text, $matches)) {
            return [];
        }

        $entries = [];
        foreach ($matches[0] as $raw) {
            $entries[] = ['raw' => $raw, 'normalized' => strtolower(trim($raw))];
        }

        return $entries;
    }

    /**
     * @return array<string, true>
     */
    private function extractNormalizedEmails(string $text): array
    {
        $map = [];
        foreach ($this->extractEmailEntries($text) as $entry) {
            $map[$entry['normalized']] = true;
        }

        return $map;
    }

    /**
     * Extract hotline & contact phone numbers (VN mobile, landline 02x, toll-free 1800/1900).
     *
     * @return list<array{raw: string, normalized: string}>
     */
    private function extractContactPhoneEntries(string $text): array
    {
        $clean = preg_replace('/[\x{00A0}\x{202F}\x{2009}]+/u', ' ', $text) ?? $text;
        $pattern = '/(?<!\d)(?:(?:\+?84|0)(?:[\s.\-()]?\d){8,10}|(?:1800|1900)(?:[\s.\-]?\d){4,6})(?!\d)/u';
        if (! preg_match_all($pattern, $clean, $matches)) {
            return [];
        }

        $entries = [];
        foreach ($matches[0] as $raw) {
            $digits = preg_replace('/\D+/', '', $raw) ?? '';
            if (str_starts_with($digits, '84') && strlen($digits) >= 11 && strlen($digits) <= 12) {
                $digits = '0'.substr($digits, 2);
            }

            $isValid = (bool) preg_match('/^(?:0(?:3|5|7|8|9)\d{8}|02\d{9}|(?:1800|1900)\d{4,6})$/', $digits);
            if ($isValid) {
                $entries[] = ['raw' => trim($raw), 'normalized' => $digits];
            }
        }

        return $entries;
    }

    /**
     * @return array<string, true>
     */
    private function extractNormalizedContactPhones(string $text): array
    {
        $map = [];
        foreach ($this->extractContactPhoneEntries($text) as $entry) {
            $map[$entry['normalized']] = true;
        }

        return $map;
    }

    /**
     * @return array<string, true>
     */
    private function extractNormalizedPercents(string $text): array
    {
        if (! preg_match_all('/(\d+(?:[.,]\d+)?)\s*%/u', $text, $matches)) {
            return [];
        }

        $map = [];
        foreach ($matches[1] as $num) {
            $norm = $this->normalizePercentNumber($num);
            if ($norm !== '') {
                $map[$norm] = true;
            }
        }

        return $map;
    }

    private function normalizePercentNumber(string $num): string
    {
        $norm = str_replace(',', '.', trim($num));
        if (str_contains($norm, '.')) {
            $norm = rtrim(rtrim($norm, '0'), '.');
        }

        return $norm;
    }

    /**
     * Extract promotional discount percentage claims (e.g. "giảm 50%", "chiết khấu 25%", "50% off")
     * while ignoring negated refusals ("không có giảm giá 50%") and technical specs ("99.9% uptime").
     *
     * @return list<array{raw: string, normalized: string}>
     */
    private function extractPromoDiscountEntries(string $reply): array
    {
        $entries = [];
        $sentences = preg_split('/(?<=[.!?\r\n])\s+/u', $reply) ?: [$reply];
        $pattern = '/(?:(?:giảm(?:\s+(?:giá|đến|tới|thêm|ngay))?|ưu\s+đãi(?:\s+giảm)?|chiết\s+khấu|khuyến\s+mãi|discount(?:ed)?|save)\s*(?:up\s+to\s+|tới\s+|đến\s+)?(\d+(?:[.,]\d+)?)\s*%|(\d+(?:[.,]\d+)?)\s*%\s*(?:off|discount))/ui';

        foreach ($sentences as $sentence) {
            if (preg_match('/(?:không\s+(?:có|áp\s+dụng|hỗ\s+trợ|thể\s+(?:xác\s+nhận|giảm))|chưa\s+(?:có|áp\s+dụng)|no\s+discount|do\s+not\s+offer|cannot\s+(?:confirm|apply|grant))/ui', $sentence)) {
                continue;
            }

            if (preg_match_all($pattern, $sentence, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $num = ($m[1] !== '' ? $m[1] : ($m[2] ?? ''));
                    $norm = $this->normalizePercentNumber($num);
                    if ($norm !== '') {
                        $entries[] = ['raw' => trim($m[0]), 'normalized' => $norm];
                    }
                }
            }
        }

        return $entries;
    }

    private function hasUnexpectedVietnameseInEnglishReply(string $reply, string $sourceKnowledgeText = ''): bool
    {
        // Strip generic Vietnamese legal acronyms & major national cities (no tenant-specific addresses!)
        $stripped = preg_replace('/(?:NĐ-CP|Nghị\s*định|VNNIC|CCCD|CMND|Hồ\s+Chí\s+Minh|Hà\s+Nội|Việt\s+Nam|Đà\s+Nẵng|Cần\s+Thơ|Hải\s+Phòng)/ui', '', $reply) ?? $reply;

        // Dynamically whitelist verbatim Vietnamese proper addresses/office names quoted from the tenant's own KB
        if ($sourceKnowledgeText !== '' && preg_match_all('/(?:địa\s*chỉ|văn\s*phòng|trụ\s*sở|chi\s*nhánh|address)\s*[:\-]\s*([^\r\n]{4,140})/ui', $sourceKnowledgeText, $addrMatches)) {
            foreach ($addrMatches[1] as $addrLine) {
                foreach (preg_split('/[,;|\-]+/u', $addrLine) ?: [] as $part) {
                    $cleanPart = trim($part);
                    if (mb_strlen($cleanPart, 'UTF-8') >= 4) {
                        $stripped = str_ireplace($cleanPart, ' ', $stripped);
                    }
                }
            }
        }

        $viCount = preg_match_all('/\b(?:của|không|được|vui\s+lòng|chúng\s+tôi|dịch\s+vụ|liên\s+hệ|hồ\s+sơ|giấy\s+phép|bản\s+khai|đại\s+diện|trụ\s+sở|tiến\s+hành|kích\s+hoạt|hỗ\s+trợ|bạn\s+cần|gói\s+dịch|bảng\s+giá|tư\s+vấn|quý\s+khách|công\s+ty|gói|tặng|miễn\s+phí|hằng\s+tuần|hoặc|nếu\s+cần|chuyển\s+sang|mua|riêng|tất\s+cả|cho\s+tôi\s+biết|họ\s+tên|để\s+chúng\s+tôi)\b/ui', $stripped);

        return $viCount >= 3;
    }
}
