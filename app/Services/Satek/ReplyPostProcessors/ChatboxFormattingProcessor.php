<?php

namespace App\Services\Satek\ReplyPostProcessors;

/**
 * Deterministic Chatbox formatting hygiene (E7, E9, text-only media):
 * - Strips markdown images when text-only media guard is active
 * - Unescapes accidental double-escaped literal "\n" sequences from JSON LLM outputs
 * - Splits inline packed "- **A** - **B**" bullets onto distinct lines for narrow chatboxes
 * - Normalizes Unicode thin/NBSP spaces in currency figures, phone numbers, and units
 */
class ChatboxFormattingProcessor implements ReplyPostProcessorInterface
{
    public function process(string $reply, array $ctx): string
    {
        $candidate = $reply;
        if (trim($candidate) === '') {
            return $candidate;
        }

        if (config('cloudflare.text_only_media_guard', true)) {
            $candidate = $this->stripMarkdownImages($candidate, $ctx);
        }

        $candidate = $this->unescapeLiteralNewlines($candidate);
        $candidate = $this->stripLeakedInternalXmlTags($candidate);
        $candidate = $this->stripRoboticMetaParentheticals($candidate);
        $candidate = $this->normalizeUnicodeSpacesAndNumbers($candidate, $ctx);
        $candidate = $this->splitPackedInlineBullets($candidate);

        return trim($candidate) !== '' ? trim($candidate) : $reply;
    }

    /**
     * Strip markdown images on text-only channels.
     * Bug 4 fix: NEVER return the raw leaked `![alt](url)` if stripping leaves empty text.
     *
     * @param  array<string, mixed>  $ctx
     */
    public function stripMarkdownImages(string $reply, array $ctx = []): string
    {
        if (! str_contains($reply, '![')) {
            return $reply;
        }

        $stripped = preg_replace('/!\[[^\]]*\]\([^\)]+\)/u', '', $reply) ?? $reply;
        $stripped = preg_replace('/\R{3,}/u', "\n\n", trim($stripped)) ?? trim($stripped);

        if ($stripped !== '') {
            return $stripped;
        }

        return ($ctx['language'] ?? 'vi') === 'en'
            ? 'Our chat channel supports text messages only and cannot display images directly. Please let me know if you need the details described in text.'
            : 'Hiện kênh chat chỉ hỗ trợ nội dung văn bản nên không hiển thị được hình ảnh trực tiếp. Vui lòng cho biết nếu cần mô tả thêm chi tiết bằng chữ.';
    }

    /**
     * Strip accidental internal prompt XML tags (`<knowledge_base>`, `<catalog_index>`, `<qna_list>`, `<file>`)
     * if a lightweight model ever echoes them in customer-facing text.
     */
    private function stripLeakedInternalXmlTags(string $text): string
    {
        if (! str_contains($text, '<')) {
            return $text;
        }

        return (string) preg_replace(
            '/<\/?\s*(?:knowledge_base|qna_list|catalog_index|file)\b[^>]*>/i',
            '',
            $text
        );
    }

    /**
     * Remove leaked AI meta-references such as "(được liệt kê trong kho kiến thức)" or "(theo tài liệu nguồn)"
     * so customer-facing replies sound like a natural human consultant across any industry.
     */
    private function stripRoboticMetaParentheticals(string $text): string
    {
        $cleaned = preg_replace(
            '/\s*\((?:được\s+)?(?:liệt\s+kê|nêu|ghi|trình\s+bày|đề\s+cập|có\s+sẵn|tham\s+khảo)\s+(?:trong|ở|tại)\s+(?:kho\s+kiến\s+thức|tài\s+liệu(?:\s+nguồn)?|trang\s+web|hệ\s+thống|Q&A|bảng\s+giá)[^)\r\n]{0,40}\)/ui',
            '',
            $text
        ) ?? $text;

        $cleaned = preg_replace(
            '/\s*\((?:theo|từ|xem\s+trong)\s+(?:kho\s+kiến\s+thức|tài\s+liệu(?:\s+nguồn)?|hệ\s+thống\s+KB|qna_list|knowledge_base)[^)\r\n]{0,30}\)/ui',
            '',
            $cleaned
        ) ?? $cleaned;

        return trim((string) preg_replace('/[ \t]+([.,;:!?])/u', '$1', $cleaned));
    }

    private function unescapeLiteralNewlines(string $text): string
    {
        if (! str_contains($text, '\\n') && ! str_contains($text, '\\r')) {
            return $text;
        }

        // Convert double-escaped JSON "\n" / "\r\n" outside URLs/Windows paths into real newlines
        $fixed = str_replace(['\\r\\n', '\\n', '\\r'], "\n", $text);

        return (string) preg_replace('/\R{3,}/u', "\n\n", $fixed);
    }

    /**
     * Normalize Unicode thin/non-breaking spaces (U+202F, U+00A0, U+2009) produced by some LLM keys:
     * - "7\u202f900\u202f000" -> "7.900.000"
     * - "1,188.000đ" -> "1.188.000đ"
     * - Customer's own phone formatted with thin spaces ("0939\u202f112\u202f233") -> "0939112233"
     * - Remaining thin/NBSP spaces -> standard ASCII space
     *
     * @param  array<string, mixed>  $ctx
     */
    private function normalizeUnicodeSpacesAndNumbers(string $text, array $ctx): string
    {
        $candidate = $text;

        // 1. Preserve/restore customer's known phone cleanly if model injected thin spaces inside digits
        $effectivePhone = is_string($ctx['effective_phone'] ?? null) ? trim((string) $ctx['effective_phone']) : '';
        if ($effectivePhone !== '') {
            $phoneDigits = preg_replace('/\D+/', '', $effectivePhone) ?? '';
            if (strlen($phoneDigits) >= 9 && strlen($phoneDigits) <= 11) {
                $flexPattern = '/(?<!\d)'.implode('[\x{00A0}\x{202F}\x{2009}\s.\-]{0,2}', str_split($phoneDigits)).'(?!\d)/u';
                $candidate = preg_replace_callback($flexPattern, static function (array $m) use ($effectivePhone): string {
                    // Only collapse when thin/NBSP spaces were actually inserted
                    if (preg_match('/[\x{00A0}\x{202F}\x{2009}]/u', $m[0])) {
                        return $effectivePhone;
                    }

                    return $m[0];
                }, $candidate) ?? $candidate;
            }
        }

        // 2. Convert Unicode thin/NBSP thousand separators inside currency figures into standard VN dots (e.g. "7 900 000 đ" -> "7.900.000 đ")
        $candidate = preg_replace_callback(
            '/(?<![\d.])(\d{1,3}(?:[\x{00A0}\x{202F}\x{2009}]\d{3})+)([\x{00A0}\x{202F}\x{2009}\s]*(?:đ(?:ồng)?|dong|vnđ|vnd)\b)/iu',
            static function (array $m): string {
                $dotted = preg_replace('/[\x{00A0}\x{202F}\x{2009}]/u', '.', $m[1]) ?? $m[1];
                $unit = preg_replace('/[\x{00A0}\x{202F}\x{2009}]+/u', '', $m[2]) ?? $m[2];

                return $dotted.(str_starts_with(trim($unit), 'đ') && mb_strlen(trim($unit), 'UTF-8') === 1 ? 'đ' : ' '.trim($unit));
            },
            $candidate
        ) ?? $candidate;

        // 3. Fix mixed comma+dot thousand separators in VND figures ("1,188.000đ" -> "1.188.000đ")
        $candidate = preg_replace('/(?<!\d)(\d{1,3}),(\d{3})\.(\d{3})(?=\s*(?:đ|vnđ|vnd|\b))/iu', '$1.$2.$3', $candidate) ?? $candidate;

        // 4. Replace remaining invisible thin/non-breaking spaces with standard ASCII spaces
        return preg_replace('/[\x{00A0}\x{202F}\x{2009}]+/u', ' ', $candidate) ?? $candidate;
    }

    /**
     * When an LLM packs >= 2 markdown bullets onto a single horizontal line ("- **A**: ... - **B**: ..."),
     * split each bullet onto its own line so narrow chatbox viewports stay scannable.
     */
    private function splitPackedInlineBullets(string $text): string
    {
        $lines = preg_split('/\R/u', $text) ?: [$text];
        $out = [];

        foreach ($lines as $line) {
            // Only split when a line clearly contains >= 2 bold-labeled bullets packed horizontally
            if (preg_match_all('/(?:^|\s)-\s+\*\*[^*\r\n]{2,60}\*\*/u', $line) >= 2) {
                $split = preg_replace('/([.!?…\)])\s+(-\s+\*\*)/u', "$1\n$2", $line) ?? $line;
                $split = preg_replace('/(\S)\s+(-\s+\*\*[^*\r\n]{2,60}\*\*\s*:)/u', "$1\n$2", $split) ?? $split;
                foreach (preg_split('/\R/u', $split) ?: [$split] as $sub) {
                    $out[] = rtrim($sub);
                }
                continue;
            }

            $out[] = $line;
        }

        return implode("\n", $out);
    }
}
