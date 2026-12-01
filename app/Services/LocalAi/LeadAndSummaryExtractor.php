<?php

namespace App\Services\LocalAi;

class LeadAndSummaryExtractor
{
    /** @var list<string> */
    private const INVALID_NAME_KEYWORDS = [
        'gi', 'sao', 'nao', 'bao nhieu', 'tu van', 'ho tro', 'gia', 'goi',
        'dich', 'vu', 'dich vu', 'san', 'pham', 'san pham', 'website', 'web',
        'crm', 'hosting', 'ten', 'khach', 'ban', 'minh', 'toi', 'em', 'anh',
        'chi', 'shop', 'admin', 'bot', 'ai', 'mien', 'domain', 'cong', 'ty',
        'hang', 'cua', 'tai', 'khoan', 'dn', 'khoa', 'hoc', 'du', 'an',
        'mon', 'phong', 'thuoc', 'xe', 'thuong', 'hieu', 'benh', 'vien',
    ];

    public function __construct(private readonly VietnameseTextHelper $text) {}

    public function extractPhone(string $latestUserMessage): ?string
    {
        if (trim($latestUserMessage) === '') {
            return null;
        }

        if (! preg_match_all('/(?<!\d)(?:\+?84|0)(?:[\s.\-]?\d){8,10}(?!\d)/u', $latestUserMessage, $matches)) {
            return null;
        }

        foreach ($matches[0] as $raw) {
            $digits = preg_replace('/\D+/u', '', $raw) ?? '';
            if (str_starts_with($digits, '84')) {
                $digits = '0'.substr($digits, 2);
            }

            if (preg_match('/^0(?:3|5|7|8|9)\d{8}$/', $digits) || preg_match('/^02\d{8,9}$/', $digits)) {
                return $digits;
            }
        }

        return null;
    }

    public function extractName(string $latestUserMessage): ?string
    {
        $trimmed = trim($latestUserMessage);
        if ($trimmed === '') {
            return null;
        }

        $patterns = [
            '/(?:tên\s+(?:của\s+)?(?:mình|tôi|em|anh|chị|khách)\s*(?:là|:)|họ\s*(?:và\s*)?tên\s*(?:là|:)|(?:mình|tôi|em)\s+tên(?:\s+là)?)\s+([^\d,.!?\n;:]{2,40})/ui',
            '/(?:^|[,.!?]\s*)(?:mình|tôi|em)\s+là\s+([^\d,.!?\n;:]{2,35})/ui',
            '/(?:^|[,.!?]\s*|\b(?:chào|alo|shop|ad|bạn|em|anh|chị)\s*,?\s*)tên(?:\s+là)?\s+([^\d,.!?\n;:]{2,35})/ui',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $trimmed, $m)) {
                $candidate = $this->sanitizeNameCandidate($m[1]);
                if ($candidate !== null) {
                    return $candidate;
                }
            }
        }

        // Handle "Nguyễn Văn An 0912345678" or "An - 0912345678"
        if ($this->extractPhone($trimmed) !== null) {
            $withoutPhone = trim((string) preg_replace('/(?:\+?84|0)(?:[\s.\-]?\d){8,10}/u', ' ', $trimmed));
            $withoutPhone = trim((string) preg_replace('/[-:|,]+/', ' ', $withoutPhone));
            if ($withoutPhone !== '' && preg_match('/^(\p{Lu}[\p{L}]+(?:\s+\p{Lu}[\p{L}]+){0,3})$/u', $withoutPhone, $cap)) {
                $candidate = $this->sanitizeNameCandidate($cap[1]);
                if ($candidate !== null) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    public function buildSummary(
        ?string $previousSummary,
        ?string $knownName,
        ?string $knownPhone,
        ?string $extractedName,
        ?string $extractedPhone,
        string $latestUserMessage,
        string $replyTopic,
    ): ?string {
        $name = $extractedName ?: $knownName;
        $phone = $extractedPhone ?: $knownPhone;

        $segments = [];
        $leadParts = [];
        if ($name !== null && $name !== '') {
            $leadParts[] = $name;
        }
        if ($phone !== null && $phone !== '') {
            $leadParts[] = $phone;
        }
        if ($leadParts !== []) {
            $segments[] = 'Khách: '.implode(' - ', $leadParts);
        }

        $cleanQuestion = preg_replace('/\s+/u', ' ', trim($latestUserMessage)) ?? '';
        if ($cleanQuestion !== '') {
            $segments[] = 'Nhu cầu mới nhất: '.mb_substr($cleanQuestion, 0, 120);
        }

        if ($replyTopic !== '') {
            $segments[] = 'Đã phản hồi: '.mb_substr($replyTopic, 0, 100);
        }

        $prev = $previousSummary !== null ? trim($previousSummary) : '';
        if ($prev !== '' && $cleanQuestion !== '' && ! str_contains($prev, mb_substr($cleanQuestion, 0, 40))) {
            $segments[] = 'Trước đó: '.mb_substr($prev, 0, 120);
        }

        if ($segments === []) {
            return null;
        }

        return mb_substr(implode(' | ', $segments), 0, 450);
    }

    private function sanitizeNameCandidate(string $raw): ?string
    {
        $clean = preg_replace('/\b(?:nhé|nha|ạ|nhá|ad|shop|bạn|nhắn|cần|muốn|đang|hỏi|tư vấn|sđt|sdt|số|điện thoại)\b.*$/ui', '', trim($raw)) ?? $raw;
        $clean = trim($clean, " \t\n\r\0\x0B.,:;-!?\"'");

        if ($clean === '' || mb_strlen($clean) < 2 || mb_strlen($clean) > 35) {
            return null;
        }

        $words = preg_split('/\s+/u', $clean) ?: [];
        if (count($words) > 4 || count($words) === 0) {
            return null;
        }

        $ascii = $this->text->normalizeForSearch($clean);
        if ($ascii === '') {
            return null;
        }

        foreach (explode(' ', $ascii) as $w) {
            if (in_array($w, self::INVALID_NAME_KEYWORDS, true)) {
                return null;
            }
        }

        return mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
    }
}
