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
     * Deterministically verify every price figure and URL in the LLM reply against the full source KB/Q&A.
     * Works across ANY industry (IT, Dental, Real Estate, E-commerce, Education, etc.).
     *
     * @return array{
     *     ok: bool,
     *     ungrounded_prices: list<string>,
     *     ungrounded_urls: list<string>
     * }
     */
    public function auditReply(string $reply, string $sourceKnowledgeText): array
    {
        if (trim($reply) === '' || trim($sourceKnowledgeText) === '') {
            return ['ok' => true, 'ungrounded_prices' => [], 'ungrounded_urls' => []];
        }

        // 1. Price Grounding Audit
        $sourcePrices = $this->extractPriceMap($sourceKnowledgeText);
        $replyPrices = $this->extractPriceEntries($reply);
        $ungroundedPrices = [];

        foreach ($replyPrices as $entry) {
            $key = $entry['key'];
            // Free / 0đ is always grounded as a non-price indicator
            if ($entry['amount'] === 0) {
                continue;
            }
            if (! isset($sourcePrices[$key])) {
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

        $badPrices = array_keys($ungroundedPrices);
        $badUrls = array_keys($ungroundedUrls);

        return [
            'ok' => $badPrices === [] && $badUrls === [],
            'ungrounded_prices' => $badPrices,
            'ungrounded_urls' => $badUrls,
        ];
    }

    /**
     * Audit a full OpenAI-compatible response body containing Satek JSON `{name, phone, summary, reply}`.
     *
     * @param  array<string, mixed>  $responseBody
     * @param  array<string, mixed>  $ctx
     * @return array{ok: bool, reply: string, ungrounded_prices: list<string>, ungrounded_urls: list<string>}
     */
    public function auditResponseBody(array $responseBody, array $ctx): array
    {
        $rawContent = $responseBody['choices'][0]['message']['content'] ?? null;
        if (! is_string($rawContent) || trim($rawContent) === '') {
            return ['ok' => true, 'reply' => '', 'ungrounded_prices' => [], 'ungrounded_urls' => []];
        }

        $decoded = $this->chatGuard->decodeJsonContent($rawContent);
        if (! is_array($decoded) || ! is_string($decoded['reply'] ?? null)) {
            return ['ok' => true, 'reply' => '', 'ungrounded_prices' => [], 'ungrounded_urls' => []];
        }

        $sourceText = (string) ($ctx['parsed']['system_prompt'] ?? '');
        $latestUser = trim((string) ($ctx['latest_user_message'] ?? ''));
        if ($latestUser !== '' && empty($ctx['is_prompt_injection'])) {
            // Allow the bot to politely reference prices/budgets stated by the user themselves (e.g. "ngân sách 10 triệu")
            // but NEVER whitelist fake prices injected inside prompt-injection / XML-tag attacks
            $sourceText .= "\n".$latestUser;
        }
        $audit = $this->auditReply($decoded['reply'], $sourceText);

        return [
            'ok' => $audit['ok'],
            'reply' => $decoded['reply'],
            'ungrounded_prices' => $audit['ungrounded_prices'],
            'ungrounded_urls' => $audit['ungrounded_urls'],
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
        $issues = [];
        if ($audit['ungrounded_prices'] !== []) {
            $issues[] = 'Mức giá KHÔNG tồn tại trong tài liệu nguồn: '.implode(', ', $audit['ungrounded_prices']);
        }
        if ($audit['ungrounded_urls'] !== []) {
            $issues[] = 'Đường dẫn URL KHÔNG tồn tại trong tài liệu nguồn: '.implode(', ', $audit['ungrounded_urls']);
        }

        $langNote = ($ctx['language'] ?? 'vi') === 'en'
            ? 'Rewrite the reply in 100% English.'
            : 'Viết lại trường `reply` bằng tiếng Việt tự nhiên.';

        $correctionPrompt = implode("\n", [
            '[KIỂM ĐỊNH CHỐNG BỊA DỮ LIỆU - BẮT BUỘC SỬA NGAY]',
            'Bản nháp trước vi phạm quy tắc trung thực vì chứa thông tin KHÔNG CÓ trong <knowledge_base> / <qna_list>:',
            '- '.implode("\n- ", $issues),
            'Yêu cầu bắt buộc:',
            '1. XÓA HOÀN TOÀN các mức giá, cấu hình hoặc đường dẫn không có thật kể trên.',
            '2. CHỈ trích dẫn đúng mức giá, tên gói và đường dẫn xuất hiện nguyên văn trong <knowledge_base> / <qna_list>.',
            '3. Nếu tài liệu không có gói hoặc mức giá khách hỏi, hãy thông báo thẳng thắn rằng hệ thống hiện chưa có thông tin/bảng giá niêm yết cho mục đó. Tuyệt đối không suy diễn hay bịa số.',
            '4. '.$langNote,
        ]);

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
        $badTokens = array_merge($audit['ungrounded_prices'], $audit['ungrounded_urls']);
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

        // Handle thousand separators like "1,200" vs decimal like "7,9" or "7.9"
        if (preg_match('/^\d{1,3}(?:[.,]\d{3})+$/', $numStr)) {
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
     * @return list<array{raw: string, normalized: string}>
     */
    private function extractUrlEntries(string $text): array
    {
        if (! preg_match_all('/https?:\/\/[^\s\)\]>,"\'\x{3002}]+/iu', $text, $matches)) {
            return [];
        }

        $entries = [];
        foreach ($matches[0] as $raw) {
            $cleanRaw = rtrim($raw, '.,;:!?`*');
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
}
