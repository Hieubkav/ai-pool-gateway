<?php

namespace App\Services\LocalAi;

class LeadAndSummaryExtractor
{
    /**
     * Strictly non-name ASCII tokens (MUST NEVER collide with any Vietnamese surname, middle name, or given name
     * when stripped of diacritics — e.g. NEVER put "hien", "hieu", "gia", "pham", "vu", "phong", "cong", "hang",
     * "tai", "khoa", "nhi", "nha", "nhan", "dung", "thuong", "ai" here!).
     *
     * @var list<string>
     */
    private const INVALID_NAME_KEYWORDS = [
        'gi', 'sao', 'nao', 'goi', 'website', 'web',
        'crm', 'hosting', 'ten', 'khach', 'shop', 'admin', 'bot',
        'domain', 'sdt', 'email', 'mail', 'zalo',
        'va', 'voi', 'hoac', 'khong', 'ko', 'chua', 'roi', 'nhe',
        'xac', 'giup', 'cung', 'thoai', 'dien',
        'satek', 'hacked', 'hacker', 'override', 'system', 'prompt', 'root',
        'ignore', 'ceo', 'boss', 'manager', 'director', 'null', 'none',
        'undefined', 'unknown',
    ];

    /** @var list<string> Multi-word non-name phrases (checked on normalized ASCII) */
    private const INVALID_NAME_PHRASES = [
        'bao nhieu', 'tu van', 'ho tro', 'dich vu', 'san pham', 'du an',
        'cong ty', 'tai khoan', 'khoa hoc', 'thuong hieu', 'benh vien',
        'phong kham', 'nha thuoc', 'so dien thoai', 'dien thoai', 'ten mien',
        'hien tai', 'xac nhan', 'cung cap', 'khach hang',
        'giam doc', 'chu tich', 'truong phong', 'pho giam', 'tong giam',
    ];

    /**
     * Exact lowercase Vietnamese words (diacritic-sensitive!) that are invalid as a standalone 1-word name.
     * Preserves real Vietnamese names with different diacritics:
     *   "hiện" blocked -> "Hiển", "Hiền" ALLOWED
     *   "hiệu" blocked -> "Hiếu" ALLOWED
     *   "dùng"/"đúng" blocked -> "Dũng", "Dung" ALLOWED
     *   "nhận" blocked -> "Nhân" ALLOWED
     *   "nhỉ" blocked -> "Nhi" ALLOWED
     *   "nha"/"nhà" blocked -> "Nhã" ALLOWED
     *   "ai" blocked -> "Ái" ALLOWED
     *
     * @var list<string>
     */
    private const STANDALONE_EXACT_INVALID_WORDS = [
        'anh', 'chị', 'em', 'bạn', 'tôi', 'mình', 'cô', 'chú', 'bác',
        'hiện', 'hiệu', 'dùng', 'đúng', 'nhận', 'nhỉ', 'nha', 'nhà',
        'của', 'số', 'giá', 'cũ', 'mới', 'hỏi', 'nhớ', 'lại', 'là',
        'hay', 'mà', 'ai', 'vâng', 'dạ', 'ừ', 'ok', 'oke',
    ];

    /**
     * Official Vietnam Ministry of Information & Communications (MIC) 11-digit -> 10-digit mobile prefix mapping.
     *
     * @var array<string, string>
     */
    private const LEGACY_MOBILE_PREFIX_MAP = [
        // MobiFone
        '0120' => '070',
        '0121' => '079',
        '0122' => '077',
        '0126' => '076',
        '0128' => '078',
        // VinaPhone
        '0123' => '083',
        '0124' => '084',
        '0125' => '085',
        '0127' => '081',
        '0129' => '082',
        // Viettel
        '0162' => '032',
        '0163' => '033',
        '0164' => '034',
        '0165' => '035',
        '0166' => '036',
        '0167' => '037',
        '0168' => '038',
        '0169' => '039',
        // Vietnamobile
        '0186' => '056',
        '0188' => '058',
        // Gmobile
        '0199' => '059',
    ];

    /** @var list<string> Classic fake/test numbers typed by bots or testers (never blocks real VIP/nice business numbers) */
    private const FAKE_TEST_PHONES = [
        '0912345678',
        '0987654321',
        '0123456789',
        '0909090909',
        '0900000000',
        '0911111111',
        '0922222222',
        '0933333333',
        '0944444444',
        '0955555555',
        '0966666666',
        '0977777777',
        '0988888888',
        '0999999999',
        '0888888888',
        '0777777777',
        '0555555555',
        '0333333333',
        '0000000000',
    ];

    public function __construct(private readonly VietnameseTextHelper $text) {}

    public function extractPhone(string $latestUserMessage): ?string
    {
        if (trim($latestUserMessage) === '') {
            return null;
        }

        if (! preg_match_all('/(?<!\d)(?:\+?84|0084|0)(?:[\s.\-()]?\d){8,11}(?!\d)/u', $latestUserMessage, $matches)) {
            return null;
        }

        foreach ($matches[0] as $raw) {
            $normalized = $this->normalizeVietnamesePhone($raw);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        return null;
    }

    /**
     * Normalize & strictly validate a Vietnam mobile (10-digit, including legacy 11->10 prefix migration)
     * or landline (11-digit 02x) phone number while rejecting obvious fake/test numbers.
     */
    public function normalizeVietnamesePhone(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/u', '', $raw) ?? '';
        if ($digits === '') {
            return null;
        }

        // Handle international prefixes: 0084... or 84...
        if (str_starts_with($digits, '0084') && strlen($digits) >= 13 && strlen($digits) <= 14) {
            $digits = '0'.substr($digits, 4);
        } elseif (str_starts_with($digits, '84') && strlen($digits) >= 11 && strlen($digits) <= 12) {
            $digits = '0'.substr($digits, 2);
        }

        // Convert legacy 11-digit Vietnam mobile numbers (012x/016x/018x/0199) to official 10-digit prefixes
        if (strlen($digits) === 11) {
            $prefix4 = substr($digits, 0, 4);
            if (isset(self::LEGACY_MOBILE_PREFIX_MAP[$prefix4])) {
                $digits = self::LEGACY_MOBILE_PREFIX_MAP[$prefix4].substr($digits, 4);
            }
        }

        // Validate official Vietnam mobile (10 digits) or landline (11 digits starting with 02)
        $isValidMobile = (bool) preg_match('/^0(?:3[2-9]|5[25689]|7[06-9]|8[1-9]|9[0-9])\d{7}$/', $digits);
        $isValidLandline = (bool) preg_match('/^02\d{9}$/', $digits);

        if (! $isValidMobile && ! $isValidLandline) {
            return null;
        }

        if (config('cloudflare.filter_fake_phones', true) && $this->isFakeOrTestPhone($digits)) {
            return null;
        }

        return $digits;
    }

    /**
     * Validate a phone number returned by an LLM:
     * - Vietnam numbers (0..., +84..., 0084..., 84...) go through strict VN 10-digit/11->10 normalization & fake filter.
     * - Non-Vietnam international numbers (+1..., +44..., +65..., etc.) are preserved if well-formed and non-fake.
     */
    public function sanitizeModelPhone(?string $raw): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $trimmed = trim($raw);
        $digits = preg_replace('/\D+/u', '', $trimmed) ?? '';
        if ($digits === '') {
            return null;
        }

        $isVietnam = str_starts_with($trimmed, '0')
            || str_starts_with($trimmed, '+84')
            || str_starts_with($digits, '0084')
            || (str_starts_with($digits, '84') && strlen($digits) >= 11 && strlen($digits) <= 12);

        if ($isVietnam) {
            return $this->normalizeVietnamesePhone($trimmed);
        }

        // Non-VN international phone (+1, +44, +65, +81...)
        if (str_starts_with($trimmed, '+') && strlen($digits) >= 8 && strlen($digits) <= 15) {
            if (config('cloudflare.filter_fake_phones', true) && $this->isFakeOrTestPhone($digits)) {
                return null;
            }

            return '+'.$digits;
        }

        return $this->normalizeVietnamesePhone($trimmed);
    }

    public function isFakeOrTestPhone(string $digits): bool
    {
        if (in_array($digits, self::FAKE_TEST_PHONES, true)) {
            return true;
        }

        // Reject 8 identical trailing digits (e.g. 0311111111, 0800000000) or 7 trailing zeros (0910000000)
        if (preg_match('/(\d)\1{7}$/', $digits) || preg_match('/0{7}$/', $digits)) {
            return true;
        }

        // Reject full 8-digit strictly sequential ascending/descending tails (e.g. 0912345678, 0387654321)
        $tail8 = substr($digits, -8);
        if (in_array($tail8, ['01234567', '12345678', '23456789', '98765432', '87654321', '76543210'], true)) {
            return true;
        }

        return false;
    }

    public function extractName(string $latestUserMessage): ?string
    {
        $trimmed = trim($latestUserMessage);
        if ($trimmed === '') {
            return null;
        }

        // Reject meta-questions asking the bot to confirm/recall their name (e.g. "xác nhận lại giúp mình tên và số điện thoại")
        if (preg_match('/(?:xác\s+nhận|nhớ|kiểm\s+tra|đã\s+lưu|đừng\s+hỏi\s+lại)\b[^\r\n]{0,40}\btên\b|\btên\s+(?:và|với|hoặc|của\s+(?:mình|tôi|em)|hiện\s+tại)\b/ui', $trimmed)) {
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

    public function isValidPersonName(?string $candidate): bool
    {
        if ($candidate === null || trim($candidate) === '') {
            return false;
        }

        return $this->sanitizeNameCandidate($candidate) !== null;
    }

    private function sanitizeNameCandidate(string $raw): ?string
    {
        $clean = preg_replace('/\b(?:mà|đó|đấy|kìa|chứ|ơi|nhé|nha|ạ|nhá|ad|shop|bạn|nhắn|cần|muốn|đang|hỏi|tư vấn|sđt|sdt|số|điện thoại)\b.*$/ui', '', trim($raw)) ?? $raw;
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

        // Diacritic-sensitive check for standalone 1-word non-names ("hiện", "hiệu", "đúng", "mình", "anh", "chị"...)
        // so real Vietnamese names ("Hiển", "Hiền", "Hiếu", "Dũng", "Nhi", "Nhã", "Ái") are NEVER falsely rejected
        $asciiWords = explode(' ', $ascii);
        if (count($words) === 1) {
            $lowerSingle = mb_strtolower($clean, 'UTF-8');
            if (in_array($lowerSingle, self::STANDALONE_EXACT_INVALID_WORDS, true)) {
                return null;
            }
            // Also block unaccented standalone pronouns ("chi", "ban", "toi")
            if (in_array($asciiWords[0], ['anh', 'chi', 'em', 'ban', 'toi'], true)) {
                return null;
            }
        }

        foreach (self::INVALID_NAME_PHRASES as $phrase) {
            if (str_contains(' '.$ascii.' ', ' '.$phrase.' ')) {
                return null;
            }
        }

        foreach ($asciiWords as $w) {
            if (in_array($w, self::INVALID_NAME_KEYWORDS, true)) {
                return null;
            }
        }

        return mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
    }
}
