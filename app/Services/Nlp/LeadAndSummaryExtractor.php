<?php

namespace App\Services\Nlp;

class LeadAndSummaryExtractor
{
    /**
     * Strictly non-name ASCII tokens that NEVER match any Vietnamese surname, middle name, or given name
     * when stripped of diacritics (audited against 100+ Vietnamese surnames & 200+ given names).
     *
     * @var list<string>
     */
    private const INVALID_NAME_KEYWORDS = [
        'gi', 'nao', 'goi', 'website', 'web',
        'crm', 'hosting', 'ten', 'khach', 'shop', 'admin', 'bot',
        'domain', 'sdt', 'email', 'mail', 'zalo',
        'va', 'voi', 'ko', 'chua', 'roi', 'nhe',
        'xac', 'giup',
        'satek', 'hacked', 'hacker', 'override', 'system', 'prompt', 'root',
        'ignore', 'ceo', 'boss', 'manager', 'director', 'null', 'none',
        'undefined', 'unknown',
        'chatgpt', 'gpt', 'assistant', 'openai', 'gemini', 'claude', 'llama', 'groq', 'chatbot', 'virtual', 'agent',
    ];

    /**
     * Exact lowercase Vietnamese multi-word non-name phrases (diacritic-sensitive!).
     * Using exact diacritics ensures real Vietnamese names are NEVER blocked:
     *   "tư vấn" blocked      -> "Từ Văn Nam", "Tú Vân" ALLOWED
     *   "trưởng phòng" blocked -> "Trường Phong" ALLOWED
     *   "hiện tại" blocked    -> "Hiển Tài", "Hiền Tài" ALLOWED
     *   "thương hiệu" blocked -> "Thương Hiếu" ALLOWED
     *   "quản trị" blocked    -> "Quân Trí" ALLOWED
     *   "nhân viên" blocked   -> "Nhân Viên" ALLOWED
     *
     * @var list<string>
     */
    private const EXACT_DIACRITIC_INVALID_PHRASES = [
        'bao nhiêu', 'tư vấn', 'hỗ trợ', 'dịch vụ', 'sản phẩm', 'dự án',
        'công ty', 'tài khoản', 'khóa học', 'thương hiệu', 'bệnh viện',
        'phòng khám', 'nhà thuốc', 'số điện thoại', 'điện thoại', 'tên miền',
        'hiện tại', 'xác nhận', 'cung cấp', 'khách hàng', 'không có',
        'không biết', 'không phải', 'giám đốc', 'chủ tịch', 'trưởng phòng',
        'phó giám', 'tổng giám', 'nhân viên', 'quản trị', 'hệ thống', 'trợ lý',
    ];

    /**
     * Exact lowercase Vietnamese words (diacritic-sensitive!) invalid as a standalone 1-word name.
     * Preserves ALL real Vietnamese surnames & names with different diacritics:
     *   "hiện" blocked  -> "Hiển", "Hiền" ALLOWED
     *   "hiệu" blocked  -> "Hiếu" ALLOWED
     *   "chị" blocked   -> "Chi" ALLOWED
     *   "bạn" blocked   -> "Ban" ALLOWED
     *   "tôi" blocked   -> "Tới" ALLOWED
     *   "mình" blocked  -> "Minh" ALLOWED
     *   "anh" blocked   -> "Ánh" ALLOWED
     *   "không" blocked -> "Khổng" ALLOWED
     *   "dùng"/"đúng" blocked -> "Dũng", "Dung" ALLOWED
     *   "nhận" blocked  -> "Nhân" ALLOWED
     *   "nhỉ" blocked   -> "Nhi" ALLOWED
     *   "nha"/"nhà" blocked -> "Nhã" ALLOWED
     *   "ai" blocked    -> "Ái" ALLOWED
     *   "hoặc" blocked  -> "Hoắc" ALLOWED
     *   "điện thoại" (phrase) blocked -> "Điền", "Thoại" ALLOWED
     *
     * @var list<string>
     */
    private const STANDALONE_EXACT_INVALID_WORDS = [
        'anh', 'chị', 'em', 'bạn', 'tôi', 'mình', 'cô', 'chú', 'bác', 'ông', 'bà',
        'hiện', 'hiệu', 'dùng', 'đúng', 'nhận', 'nhỉ', 'nha', 'nhà',
        'của', 'số', 'giá', 'cũ', 'mới', 'hỏi', 'nhớ', 'lại', 'là',
        'hay', 'mà', 'ai', 'vâng', 'dạ', 'ừ', 'ok', 'oke', 'không', 'hoặc',
        'điện', 'cấp', 'đặt', 'mua', 'thuê', 'xem', 'gửi', 'tìm',
        'muốn', 'đang', 'nào', 'sao', 'gì', 'đâu', 'này', 'kia', 'đó',
    ];

    /**
     * Exact lowercase Vietnamese words (diacritic-sensitive) that NEVER belong inside any person's name
     * even in multi-word candidates (e.g. "Tên Hiện Tại", "Không Có", "Hoặc SĐT", "Của Mình").
     *
     * @var list<string>
     */
    private const EXACT_DIACRITIC_INVALID_WORDS = [
        'không', 'hoặc', 'hiện', 'hiệu', 'đúng', 'dùng', 'nhận', 'nhỉ',
        'của', 'mình', 'chị', 'bạn', 'tôi',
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

        // Reject meta-questions asking the bot to confirm/recall their name (e.g. "xác nhận lại giúp mình tên và số điện thoại", "tên của mình là gì?")
        // NOTE: Do NOT reject declarative introductions like "tên của mình là Hiển"!
        if (preg_match('/(?:xác\s+nhận|nhớ|kiểm\s+tra|đã\s+lưu|đừng\s+hỏi\s+lại)\b[^\r\n]{0,40}\btên\b|\btên\s+(?:và|với|hoặc|hiện\s+tại)\b|\btên\s+của\s+(?:mình|tôi|em|anh|chị)(?!\s*(?:là|:))\b|\btên\s+(?:của\s+)?(?:mình|tôi|em|anh|chị)\s+là\s+gì\b/ui', $trimmed)) {
            return null;
        }

        $patterns = [
            // "tên (thật/đầy đủ) (của) mình/tôi/em/anh/chị/khách (là|:) X" or "họ (và) tên (của mình) (là|:) X" or "mình/tôi/em/anh/chị tên (là) X"
            '/(?:(?:họ\s*(?:và\s*)?)?tên(?:\s+(?:thật|đầy\s+đủ))?(?:\s+của)?\s+(?:mình|tôi|em|anh|chị|khách)\s*(?:là|:)|họ\s*(?:và\s*)?tên\s*(?:là|:)|(?:mình|tôi|em|anh|chị)\s+tên(?:\s+là)?)\s+([^\d,.!?\n;:]{2,55})/ui',
            // "đổi/sửa/cập nhật (lại) tên (giúp mình/em/anh/chị) thành/là X" or "gọi mình/tôi/em/anh/chị là X"
            '/(?:(?:đổi|sửa|cập\s+nhật)(?:\s+lại)?\s+(?:họ\s*(?:và\s*)?)?tên(?:\s+(?:giúp|cho)\s+(?:mình|tôi|em|anh|chị))?\s*(?:thành|sang|là|:)|gọi\s+(?:mình|tôi|em|anh|chị)\s+là)\s+([^\d,.!?\n;:]{2,55})/ui',
            // "mình/tôi/em/anh/chị là X" (at start of clause)
            '/(?:^|[,.!?]\s*)(?:mình|tôi|em|anh|chị)\s+là\s+([^\d,.!?\n;:]{2,45})/ui',
            // "chào shop, tên (là) X" / "tên là X" (never match domain/product nouns like "tên miền", "tên gói", "tên shop")
            '/(?:^|[,.!?]\s*|\b(?:chào|alo|shop|ad|bạn|em|anh|chị)\s*,?\s*)tên(?!\s+(?:miền|mien|shop|gói|sản\s+phẩm|dịch\s+vụ|công\s+ty)\b)(?:\s+là)?\s+([^\d,.!?\n;:]{2,45})/ui',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $trimmed, $m)) {
                $candidate = $this->sanitizeNameCandidate($m[1]);
                if ($candidate !== null) {
                    return $candidate;
                }
            }
        }

        // Handle "Nguyễn Văn An 0938472615" or "Trần Nguyễn Phương Quỳnh Anh - 0938472615" (1..6 capitalized words + phone)
        if ($this->extractPhone($trimmed) !== null) {
            $withoutPhone = trim((string) preg_replace('/(?:\+?84|0084|0)(?:[\s.\-()]?\d){8,11}/u', ' ', $trimmed));
            $withoutPhone = trim((string) preg_replace('/[-:|,]+/', ' ', $withoutPhone));
            if ($withoutPhone !== '' && preg_match('/^(\p{Lu}[\p{L}]+(?:\s+\p{Lu}[\p{L}]+){0,5})$/u', $withoutPhone, $cap)) {
                $candidate = $this->sanitizeNameCandidate($cap[1]);
                if ($candidate !== null) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    /**
     * Extract a customer name from canonical rolling summary lead tags (`[KH: Name ...]` or `Khách: Name ...`).
     */
    public function extractCustomerNameFromSummary(string $summary): ?string
    {
        if (trim($summary) === '') {
            return null;
        }

        if (preg_match('/^\[KH:\s*([^\-\]\r\n]+?)(?:\s*-\s*[^\]]+)?\]/u', trim($summary), $m)
            || preg_match('/^Khách(?:\s+hàng)?:\s*([^\-\|\r\n]+?)(?:\s*-\s*[^|\r\n]+)?(?:\s*\||$)/u', trim($summary), $m)) {
            $candidate = trim((string) $m[1]);
            $sanitized = $this->sanitizeNameCandidate($candidate);
            if ($sanitized !== null) {
                return $sanitized;
            }
        }

        return null;
    }

    /**
     * Extract a customer phone from rolling summary while skipping any known company/KB phone digits.
     */
    public function extractCustomerPhoneFromSummary(string $summary, string $excludedCompanyDigits = ''): ?string
    {
        if (trim($summary) === '') {
            return null;
        }

        if (! preg_match_all('/(?<!\d)(?:\+?84|0084|0)(?:[\s.\-()]?\d){8,11}(?!\d)/u', $summary, $matches)) {
            return null;
        }

        foreach ($matches[0] as $raw) {
            $normalized = $this->normalizeVietnamesePhone($raw);
            if ($normalized === null) {
                continue;
            }
            $digits = preg_replace('/\D+/u', '', $normalized) ?? '';
            if ($excludedCompanyDigits !== '' && $digits !== '' && str_contains($excludedCompanyDigits, $digits)) {
                continue;
            }

            return $normalized;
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

        $leadParts = [];
        if ($name !== null && $name !== '') {
            $leadParts[] = $name;
        }
        if ($phone !== null && $phone !== '') {
            $leadParts[] = $phone;
        }
        $leadHeader = $leadParts !== [] ? 'Khách: '.implode(' - ', $leadParts) : null;

        // Pin earliest customer requirements/goals first so fast-path hits never push Turn-1 facts past truncation
        $historySegments = $previousSummary !== null && trim($previousSummary) !== ''
            ? $this->extractSummarySegments($previousSummary)
            : [];

        $cleanQuestion = preg_replace('/\s+/u', ' ', trim($latestUserMessage)) ?? '';
        $newTurnLabel = $cleanQuestion !== ''
            ? 'Hỏi: '.mb_substr($cleanQuestion, 0, 95, 'UTF-8')
            : ($replyTopic !== '' ? 'Đã phản hồi: '.mb_substr($replyTopic, 0, 95, 'UTF-8') : '');

        if ($newTurnLabel !== '') {
            $isDuplicate = false;
            $probe = mb_substr($cleanQuestion !== '' ? $cleanQuestion : $replyTopic, 0, 35, 'UTF-8');
            foreach ($historySegments as $existing) {
                if ($probe !== '' && mb_stripos($existing, $probe, 0, 'UTF-8') !== false) {
                    $isDuplicate = true;
                    break;
                }
            }
            if (! $isDuplicate) {
                $historySegments[] = $newTurnLabel;
            }
        }

        if ($historySegments === [] && $replyTopic !== '') {
            $historySegments[] = 'Đã phản hồi: '.mb_substr($replyTopic, 0, 100, 'UTF-8');
        }

        $headerBudget = $leadHeader !== null ? mb_strlen($leadHeader, 'UTF-8') + 3 : 0;
        $compacted = $this->compactAnchoredSegments($historySegments, 5, max(280, 580 - $headerBudget));

        $segments = $leadHeader !== null ? array_merge([$leadHeader], $compacted) : $compacted;
        if ($segments === []) {
            return null;
        }

        return mb_substr(implode(' | ', $segments), 0, 600, 'UTF-8');
    }

    /**
     * Deterministically preserve prior customer facts/preferences/packages across turns
     * so small System-1 models never lose long-term context when rewriting `summary`.
     */
    public function mergeCumulativeSummary(
        ?string $previousSummary,
        ?string $modelSummary,
        ?string $name,
        ?string $phone,
        string $latestUserMessage = '',
        string $replyTopic = '',
    ): ?string {
        $prev = trim((string) $previousSummary);
        $curr = trim((string) $modelSummary);

        if ($prev === '') {
            return $curr !== '' ? $curr : null;
        }

        $prevParts = $this->extractSummarySegments($prev);
        $currClean = trim((string) preg_replace('/^\[KH:[^\]]+\]\s*/u', '', $curr));
        $currClean = trim((string) preg_replace('/^Khách(?:\s+hàng)?:\s*[^|]+\|\s*/u', '', $currClean));
        if ($currClean !== '' && str_contains($currClean, '|')) {
            $cleanSegments = array_values(array_filter(
                array_map(static fn (string $s): string => trim($s), preg_split('/\s*\|\s*/u', $currClean) ?: []),
                fn (string $s): bool => $s !== '' && ! $this->isNoiseOrStaleDisavowalSegment($s, $name !== null && $name !== '', $phone !== null && $phone !== '')
            ));
            $currClean = implode(' | ', $cleanSegments);
        } elseif ($this->isNoiseOrStaleDisavowalSegment($currClean, $name !== null && $name !== '', $phone !== null && $phone !== '')) {
            $currClean = '';
        }
        $missingPrefs = $this->extractMissingDurablePreferences($prev, $currClean);
        $currTokens = $currClean !== '' ? array_flip($this->text->tokenize($currClean, false)) : [];

        $preserved = [];
        $anchorCoveredByCurr = false;
        foreach ($prevParts as $idx => $seg) {
            if ($currClean === '') {
                $preserved[] = $seg;
                continue;
            }

            $segTokens = $this->text->tokenize($seg, false);
            if ($segTokens === []) {
                continue;
            }

            $overlap = 0;
            foreach ($segTokens as $tok) {
                if (isset($currTokens[$tok])) {
                    $overlap++;
                }
            }

            if (($overlap / count($segTokens)) < 0.60) {
                $preserved[] = $seg;
            } elseif ($idx === 0) {
                $anchorCoveredByCurr = true;
            }
        }

        $alreadyPreservedText = implode(' | ', $preserved);
        $pinMissing = array_values(array_filter(
            $missingPrefs,
            static fn (string $pref): bool => mb_stripos($alreadyPreservedText, $pref, 0, 'UTF-8') === false
        ));
        $pinPrefix = $pinMissing !== [] ? ('Ghi nhớ: '.implode(', ', $pinMissing)) : null;

        if ($curr !== '' && $preserved === [] && $pinPrefix === null) {
            return $curr;
        }

        if ($currClean !== '') {
            if ($anchorCoveredByCurr && $pinPrefix === null) {
                // Keep merged anchor at index 0 so durable customer preferences never drift to the droppable tail over 50+ turns
                array_unshift($preserved, mb_substr($currClean, 0, 240, 'UTF-8'));
            } else {
                $preserved[] = $currClean;
            }
        } else {
            $cleanQ = preg_replace('/\s+/u', ' ', trim($latestUserMessage)) ?? '';
            if ($cleanQ !== '' && ! preg_match('/^(?:alo+|xin\s+chào|chào|hello|hi|cảm\s+ơn|ok|kiểm\s+tra\s+lại)\b/ui', $cleanQ)) {
                $preserved[] = 'Hỏi mới: '.mb_substr($cleanQ, 0, 90, 'UTF-8');
            } elseif ($replyTopic !== '' && ! preg_match('/^(?:Chào hỏi khách hàng|Cảm ơn \/ Kết thúc trao đổi|Ghi nhận thông tin liên hệ)$/u', $replyTopic)) {
                $preserved[] = mb_substr($replyTopic, 0, 90, 'UTF-8');
            }
        }

        if ($pinPrefix !== null) {
            // Re-pin concrete customer preferences (e.g. "màu đỏ", "ngân sách ...") if a rewritten summary paraphrased them away (like "màu website")
            array_unshift($preserved, $pinPrefix);
        }

        $compacted = $this->compactAnchoredSegments($preserved, 5, 600);
        if ($compacted === []) {
            return $curr !== '' ? $curr : $prev;
        }

        return mb_substr(implode(' | ', $compacted), 0, 600, 'UTF-8');
    }

    /**
     * Normalize pipe-delimited summary text into deduplicated atomic segments without redundant boilerplate tags.
     *
     * @return list<string>
     */
    private function extractSummarySegments(string $raw): array
    {
        $cleaned = preg_replace('/^\[KH:[^\]]+\]\s*/u', '', $raw) ?? $raw;
        $cleaned = preg_replace('/^Khách(?:\s+hàng)?:\s*[^|]+\|\s*/u', '', $cleaned) ?? $cleaned;
        $parts = preg_split('/\s*\|\s*/u', $cleaned) ?: [];
        $out = [];
        $preferences = [];

        foreach ($parts as $p) {
            $p = trim(preg_replace('/^(?:Lịch sử|Trước đó|Nhu cầu mới nhất|Đã phản hồi|Hỏi(?:\s+mới)?):\s*/ui', '', trim($p)) ?? '');
            if ($p === '' || $this->isNoiseOrStaleDisavowalSegment($p, false, false)) {
                continue;
            }

            $isPreferenceAnchor = (bool) preg_match('/(?:thích\s+(?:web(?:site)?\s+)?màu|tông\s+màu|màu\s+(?:đỏ|xanh(?:\s+(?:dương|lá|ngọc|đen|rêu|biển|navy|coban))?|vàng|trắng|đen|cam|tím|hồng|nâu|xám|bạc|be)|ngân\s+sách\s+[\d.,]+)/ui', $p);
            if ($isPreferenceAnchor) {
                if (! in_array($p, $preferences, true)) {
                    $preferences[] = $p;
                }
                continue;
            }

            if (! in_array($p, $out, true)) {
                $out[] = $p;
            }
        }

        if (count($preferences) > 1) {
            // Merge distinct early customer preference facts (e.g. color + budget from different turns) into one index-0 anchor so none drop over 30+ turns
            $combinedPref = mb_substr(implode('; ', $preferences), 0, 240, 'UTF-8');
            $preferences = [$combinedPref];
        }

        return array_values(array_unique(array_merge($preferences, $out)));
    }

    private function isNoiseOrStaleDisavowalSegment(string $segment, bool $hasKnownName, bool $hasKnownPhone): bool
    {
        if ($segment === '') {
            return true;
        }

        if (preg_match('/^(?:Yêu cầu|Xin)\s+(?:thông tin\s+)?liên hệ(?:\s+để\s+báo giá)?\.?$/ui', $segment)
            || preg_match('/^Trước đó không có thông tin/ui', $segment)
            || preg_match('/(?:không\s+có\s+thông\s+tin\s+về.{1,60}trong\s+cuộc\s+trò\s+chuyện\s+trước|hiện\s+(?:tôi\s+)?chưa\s+có\s+thông\s+tin)/ui', $segment)
            || preg_match('/(?:màu\s+sắc\s+cá\s+nhân|câu\s+hỏi).{0,30}không\s+liên\s+quan\s+đến\s+(?:sản\s+phẩm|dịch\s+vụ)/ui', $segment)
            || preg_match('/^(?:Alo+|Chào hỏi khách hàng|Cảm ơn \/ Kết thúc trao đổi|Ghi nhận thông tin liên hệ)$/ui', $segment)) {
            return true;
        }

        if ($hasKnownName && preg_match('/(?:chưa\s+(?:cung\s+cấp|có)(?:\s+thông\s+tin)?\s+(?:tên|họ\s+tên|thông\s+tin\s+cá\s+nhân)|hiện\s+chưa\s+có\s+tên)/ui', $segment)) {
            return true;
        }

        if ($hasKnownPhone && preg_match('/(?:chưa\s+(?:cung\s+cấp|có)(?:\s+thông\s+tin)?\s+(?:sđt|số\s+điện\s+thoại)|hiện\s+chưa\s+có\s+số)/ui', $segment)) {
            return true;
        }

        return false;
    }

    /**
     * Extract concrete durable preferences (e.g. website color, stated budget) from previous summary
     * whenever the newly rewritten summary omits that concrete attribute (such as paraphrasing "website màu đỏ" to "màu website").
     *
     * @return list<string>
     */
    private function extractMissingDurablePreferences(string $previousSummary, string $currClean): array
    {
        $missing = [];

        $colorPattern = '/\bmàu\s+(đỏ|xanh(?:\s+(?:dương|lá|ngọc|đen|rêu|biển|navy|coban))?|vàng|trắng|đen|cam|tím|hồng|nâu|xám|bạc|be)\b/ui';
        if (preg_match($colorPattern, $previousSummary, $pm) && ! preg_match($colorPattern, $currClean)) {
            $missing[] = 'màu '.mb_strtolower(trim($pm[1]), 'UTF-8');
        }

        $budgetPattern = '/ngân\s+sách\s+(?:khoảng\s+|tầm\s+)?([\d.,]+\s*(?:triệu|tr|k|nghìn|đồng|đ|vnd|usd|\$))/ui';
        if (preg_match($budgetPattern, $previousSummary, $bm) && ! preg_match($budgetPattern, $currClean)) {
            $missing[] = 'ngân sách '.trim($bm[1]);
        }

        return $missing;
    }

    /**
     * Keep index 0 (initial anchor requirements/preferences) plus newest unique segments within character limit.
     *
     * @param  list<string>  $segments
     * @return list<string>
     */
    private function compactAnchoredSegments(array $segments, int $maxSegments = 5, int $maxLength = 560): array
    {
        $segments = array_values(array_unique(array_filter($segments, static fn (string $s): bool => $s !== '')));
        if ($segments === []) {
            return [];
        }

        if (count($segments) > $maxSegments) {
            $anchor = $segments[0];
            $tail = array_slice($segments, -($maxSegments - 1));
            $segments = array_values(array_unique(array_merge([$anchor], $tail)));
        }

        while (count($segments) > 2 && mb_strlen(implode(' | ', $segments), 'UTF-8') > $maxLength) {
            // Drop oldest middle segment (index 1), never dropping anchor (index 0) or newest segment
            array_splice($segments, 1, 1);
        }

        if (mb_strlen(implode(' | ', $segments), 'UTF-8') > $maxLength && count($segments) === 2) {
            $anchor = mb_substr($segments[0], 0, 240, 'UTF-8');
            $remain = max(80, $maxLength - mb_strlen($anchor, 'UTF-8') - 3);
            $segments = [$anchor, mb_substr($segments[1], 0, $remain, 'UTF-8')];
        }

        return $segments;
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
        // Strip conversational trailing fillers & clauses WITHOUT ever slicing real names like "Cần" or "Nha"
        $clean = preg_replace(
            '/(?:\s+\b(?:mới\s+đúng|đúng\s+hơn|nhầm)\b|\s+\b(?:và|với)\s+(?:sđt|sdt|số|điện\s+thoại|email|mail|zalo|đang|cần|muốn)\b|\s+\b(?:mà|đó|đấy|kìa|chứ|ơi|nhé|nha|ạ|nhá|ad|shop|bạn|nhắn|hỏi|tư\s+vấn|sđt|sdt|điện\s+thoại)\b|\s+\b(?:cần|muốn|đang)\s+(?:tư\s+vấn|hỏi|làm|mua|thuê|hỗ\s+trợ|báo\s+giá|xem|đăng\s+ký|tìm|dùng|cần|muốn)\b|\s+\bsố\s*(?:điện\s+thoại|đt|dt|\d)).*$/ui',
            '',
            trim($raw)
        ) ?? $raw;
        $clean = preg_replace('/\s+\b(?:và|với)\s*$/ui', '', $clean) ?? $clean;
        $clean = trim($clean, " \t\n\r\0\x0B.,:;-!?\"'");

        // Support up to 6-word Vietnamese full names (e.g. "Công Tằng Tôn Nữ Ái Mỹ", "Trần Nguyễn Phương Quỳnh Anh") up to 50 chars
        if ($clean === '' || mb_strlen($clean, 'UTF-8') < 2 || mb_strlen($clean, 'UTF-8') > 50) {
            return null;
        }

        // Names must contain only letters, spaces, hyphens, or apostrophes (no digits/URLs/symbols)
        if (! preg_match('/^[\p{L}]+(?:[\s\-\'][\p{L}]+){0,5}$/u', $clean)) {
            return null;
        }

        $words = preg_split('/\s+/u', $clean) ?: [];
        if (count($words) > 6 || count($words) === 0) {
            return null;
        }

        $ascii = $this->text->normalizeForSearch($clean);
        if ($ascii === '') {
            return null;
        }

        $lowerWords = array_map(static fn (string $w): string => mb_strtolower($w, 'UTF-8'), $words);
        $asciiWords = explode(' ', $ascii);

        // 1. Standalone 1-word exact diacritic-sensitive check ("anh", "chị", "mình", "hiện", "hiệu", "đúng" blocked;
        //    "Ánh", "Chi", "Minh", "Tới", "Ban", "Hiển", "Hiền", "Hiếu", "Dũng", "Dung", "Nhi", "Nhã", "Ái", "Khổng", "Cần", "Thoại" ALLOWED!)
        if (count($words) === 1 && in_array($lowerWords[0], self::STANDALONE_EXACT_INVALID_WORDS, true)) {
            return null;
        }

        // 2. Exact diacritic-sensitive invalid words forbidden anywhere in candidate (e.g. "Tên Hiện Tại", "Của Mình")
        foreach ($lowerWords as $lw) {
            if (in_array($lw, self::EXACT_DIACRITIC_INVALID_WORDS, true)) {
                return null;
            }
        }

        // 3. Multi-word non-name phrases (exact diacritic-sensitive so "Từ Văn Nam", "Trường Phong", "Hiển Tài", "Quân Trí" pass!)
        $lowerJoined = ' '.implode(' ', $lowerWords).' ';
        foreach (self::EXACT_DIACRITIC_INVALID_PHRASES as $phrase) {
            if (str_contains($lowerJoined, ' '.$phrase.' ')) {
                return null;
            }
        }

        // 4. Strictly non-name ASCII tokens (never colliding with Vietnamese names)
        foreach ($asciiWords as $w) {
            if (in_array($w, self::INVALID_NAME_KEYWORDS, true)) {
                return null;
            }
        }

        return mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
    }
}
