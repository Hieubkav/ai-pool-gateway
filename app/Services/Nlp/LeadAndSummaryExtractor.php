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
        'hacked', 'hacker', 'override', 'system', 'prompt', 'root',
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
        'đầy đủ', 'chính xác',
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

    /**
     * Single Source of Truth export of live phone/name filtering constants for Admin inspection.
     *
     * @return array{
     *     legacy_mobile_prefix_map: array<string, string>,
     *     fake_test_phones: list<string>,
     *     invalid_name_keywords: list<string>,
     *     exact_diacritic_invalid_phrases: list<string>,
     *     standalone_exact_invalid_words: list<string>,
     *     exact_diacritic_invalid_words: list<string>
     * }
     */
    public static function describeConstants(): array
    {
        return [
            'legacy_mobile_prefix_map' => self::LEGACY_MOBILE_PREFIX_MAP,
            'fake_test_phones' => self::FAKE_TEST_PHONES,
            'invalid_name_keywords' => self::INVALID_NAME_KEYWORDS,
            'exact_diacritic_invalid_phrases' => self::EXACT_DIACRITIC_INVALID_PHRASES,
            'standalone_exact_invalid_words' => self::STANDALONE_EXACT_INVALID_WORDS,
            'exact_diacritic_invalid_words' => self::EXACT_DIACRITIC_INVALID_WORDS,
        ];
    }

    public function extractPhone(string $latestUserMessage, string $systemPromptDigits = ''): ?string
    {
        if (trim($latestUserMessage) === '') {
            return null;
        }

        if (! preg_match_all('/(?<!\d)(?:\+?84|0084|0)(?:[\s.\-()]?\d){8,11}(?!\d)/u', $latestUserMessage, $matches)) {
            return null;
        }

        // E1: Do not treat company hotline verification questions ("Số hotline 0988434937 có phải số của tôi không?") as customer phone capture
        $isHotlineQuestionWithoutSelfClaim = (bool) preg_match('/(?:(?:số\s+)?(?:hotline|tổng\s+đài|công\s+ty)|có\s+phải\s+số\s+của\s+(?:tôi|mình|em)\s+không)/ui', $latestUserMessage)
            && ! preg_match('/(?:số(?:\s+điện\s+thoại)?\s+(?:của\s+)?(?:tôi|mình|em)\s+là|liên\s+hệ\s+(?:tôi|mình|em)\s+(?:qua|theo)|đổi\s+(?:sang|lại)\s+số)/ui', $latestUserMessage);

        foreach ($matches[0] as $raw) {
            $normalized = $this->normalizeVietnamesePhone($raw);
            if ($normalized === null) {
                continue;
            }
            if ($systemPromptDigits !== '' && str_contains($systemPromptDigits, $normalized)) {
                continue;
            }
            if ($isHotlineQuestionWithoutSelfClaim) {
                continue;
            }

            return $normalized;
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
            '/(?:(?:họ\s*(?:và\s*)?)?tên(?:\s+(?:thật|đầy\s+đủ|chính\s+xác))?(?:\s+của)?\s+(?:mình|tôi|em|anh|chị|khách)\s*(?:là|:)|họ\s*(?:và\s*)?tên(?:\s+(?:thật|đầy\s+đủ))?\s*(?:là|:)|(?:mình|tôi|em|anh|chị)\s+tên(?:\s+(?:thật|đầy\s+đủ))?(?:\s+là)?)\s+([^\d,.!?\n;:]{2,55})/ui',
            // "đổi/sửa/cập nhật (lại) tên (giúp mình/em/anh/chị) thành/là X" or "gọi mình/tôi/em/anh/chị (tên đầy đủ) là X"
            '/(?:(?:đổi|sửa|cập\s+nhật)(?:\s+lại)?\s+(?:họ\s*(?:và\s*)?)?tên(?:\s+(?:giúp|cho)\s+(?:mình|tôi|em|anh|chị))?\s*(?:thành|sang|là|:)|gọi\s+(?:mình|tôi|em|anh|chị)\s+(?:tên(?:\s+(?:đầy\s+đủ|thật|chính\s+xác))?\s+)?(?:là|:))\s+([^\d,.!?\n;:]{2,55})/ui',
            // "mình/tôi/em/anh/chị là X" (at start of clause)
            '/(?:^|[,.!?]\s*)(?:mình|tôi|em|anh|chị)\s+là\s+([^\d,.!?\n;:]{2,45})/ui',
            // "chào shop, tên (đầy đủ) (là) X" / "tên là X" (never match domain/product nouns like "tên miền", "tên gói", "tên shop")
            '/(?:^|[,.!?]\s*|\b(?:chào|alo|shop|ad|bạn|em|anh|chị)\s*,?\s*)tên(?!\s+(?:miền|mien|shop|gói|sản\s+phẩm|dịch\s+vụ|công\s+ty)\b)(?:\s+(?:đầy\s+đủ|thật|chính\s+xác))?(?:\s+là)?\s+([^\d,.!?\n;:]{2,45})/ui',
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
        $leadHeader = $leadParts !== [] ? '[KH: '.implode(' - ', $leadParts).']' : null;
        if ($previousSummary !== null && preg_match('/^Khách(?:\s+hàng)?:\s*([^|\r\n]+)(?:\s*\||$)/u', trim($previousSummary))) {
            $leadHeader = $leadParts !== [] ? 'Khách: '.implode(' - ', $leadParts) : null;
        }

        // Pin earliest customer requirements/goals first so fast-path hits never push Turn-1 facts past truncation
        $historySegments = $previousSummary !== null && trim($previousSummary) !== ''
            ? $this->extractSummarySegments($previousSummary, $name, $phone)
            : [];

        $cleanQuestion = preg_replace('/\s+/u', ' ', trim($latestUserMessage)) ?? '';
        $isNoOpTurn = $cleanQuestion === ''
            || $replyTopic === 'Ghi nhận thông tin liên hệ'
            || preg_match('/^(?:alo+|xin\s+chào|chào(?:\s+(?:bạn|shop|ad|em|anh|chị))?|hello|hi|cảm\s+ơn|thanks|thank\s+you|ok|oke|dạ|vâng)\b[!?. ]*$/ui', $cleanQuestion)
            || $this->isPureMemoryRecallMessage($cleanQuestion);

        // Apply in-place lead/attribute cleanup even on pure-lead fast-router turns so stale phones never linger
        $historySegments = $this->applyInPlaceUpdatesToSegments(
            $historySegments,
            '',
            $isNoOpTurn ? '' : $cleanQuestion,
            $phone,
        );

        $candidateDelta = ! $isNoOpTurn
            ? 'Hỏi: '.mb_substr($cleanQuestion, 0, 95, 'UTF-8')
            : ($historySegments === [] && $replyTopic !== '' ? 'Đã phản hồi: '.mb_substr($replyTopic, 0, 95, 'UTF-8') : '');

        if ($candidateDelta !== '' && ! $this->isClauseAlreadyCovered($cleanQuestion !== '' ? $cleanQuestion : $candidateDelta, $historySegments)) {
            $historySegments[] = $candidateDelta;
        }

        if ($historySegments === [] && $replyTopic !== '' && ! $this->isPureMemoryRecallMessage($cleanQuestion)) {
            $historySegments[] = 'Đã phản hồi: '.mb_substr($replyTopic, 0, 100, 'UTF-8');
        }

        $maxBodyBudget = $leadHeader !== null ? max(220, 445 - mb_strlen($leadHeader, 'UTF-8')) : 450;
        $compacted = $this->compactAnchoredSegments($historySegments, 5, $maxBodyBudget);

        return $this->assembleSummaryString($leadHeader, $compacted, 'bracket', $name, $phone);
    }

    /**
     * Deterministically deduplicate and update customer facts/preferences/packages across turns:
     * keeps identity once, applies in-place updates on changed attributes, and appends only truly new facts.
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
            if ($curr === '') {
                return null;
            }
            if ($latestUserMessage !== '' && ! preg_match('/\bmẫu(?:\s+(?:web(?:site)?|giao\s+diện))?\b/ui', $latestUserMessage)) {
                $turn1State = (new CustomerSpecState())->applyTurnUpdate($latestUserMessage, $curr);
                if ($turn1State->slotCount() >= 2) {
                    return $turn1State->renderPinnedLine() ?? $curr;
                }
                $missingOnTurn1 = $this->extractMissingDurablePreferences($latestUserMessage, $curr);
                if ($missingOnTurn1 !== []) {
                    return $this->truncateCleanly($curr.', '.implode(', ', $missingOnTurn1), 450);
                }
            }

            return $curr;
        }

        $leadMeta = $this->resolveSingleLeadHeader($prev, $name, $phone);
        $leadHeader = $leadMeta['header'];
        $leadStyle = $leadMeta['style'];

        $prevSegments = $this->extractSummarySegments($prev, $name, $phone);
        $currBody = $this->cleanLeadAndNoiseFromModelSummary($curr, $name, $phone);

        // N3: Split durable spec segments vs non-spec topic segments and manage specs via 7-slot CustomerSpecState
        $prevSpecSegments = [];
        $prevTopicSegments = [];
        foreach ($prevSegments as $seg) {
            if ($this->isDurableSpecClause($seg)) {
                $prevSpecSegments[] = $seg;
            } else {
                $prevTopicSegments[] = $seg;
            }
        }

        $specState = CustomerSpecState::fromSegments($prevSpecSegments);
        $hadMultiSlotSpecs = $specState->slotCount() >= 2;

        if ($this->isPureMemoryRecallMessage($latestUserMessage)) {
            $hasExplicitNewChange = (bool) preg_match('/(?:đổi\s+(?:sang|qua|thành)|thêm\s+(?:tính\s+năng|ngôn\s+ngữ)|bỏ\s+(?:phần|đa\s+ngôn\s+ngữ|VAT)|chốt\s+gói|nâng\s+lên|tăng\s+ngân\s+sách)/ui', $latestUserMessage);
            if (! $hasExplicitNewChange) {
                $recalledSegments = $hadMultiSlotSpecs
                    ? array_values(array_filter(array_merge([$specState->renderPinnedLine()], $prevTopicSegments)))
                    : $this->applyInPlaceUpdatesToSegments($prevSegments, $currBody, $latestUserMessage, $phone);

                return $this->assembleSummaryString($leadHeader, $recalledSegments, $leadStyle, $name, $phone) ?? $prev;
            }
        }

        if ($currBody === '' && $this->isPureMemoryRecallMessage($latestUserMessage)) {
            return $this->assembleSummaryString($leadHeader, $prevSegments, $leadStyle, $name, $phone) ?? $prev;
        }

        $specState->applyTurnUpdate($latestUserMessage, $currBody);
        $useCanonicalSlots = $specState->slotCount() >= 2;

        if ($useCanonicalSlots) {
            $pinnedLine = $specState->renderPinnedLine();
            $baseSegments = $pinnedLine !== null ? array_merge([$pinnedLine], $prevTopicSegments) : $prevTopicSegments;

            // Only append genuinely non-spec topic deltas (never duplicate color/budget/industry/package updates already stored in the 7 slots)
            $novelSegments = [];
            if ($currBody !== '') {
                foreach ($this->extractNovelDeltaSegments($baseSegments, $currBody, $name, $phone) as $delta) {
                    if (! $this->isDurableSpecClause($delta)) {
                        $novelSegments[] = $delta;
                    }
                }
            }
            $merged = array_merge($baseSegments, $novelSegments);
        } else {
            $prevSegments = $this->applyInPlaceUpdatesToSegments(
                $prevSegments,
                $currBody,
                $latestUserMessage,
                $phone,
            );

            $novelSegments = $currBody !== ''
                ? $this->extractNovelDeltaSegments($prevSegments, $currBody, $name, $phone)
                : [];

            $merged = array_merge($prevSegments, $novelSegments);
        }

        if ($currBody === '' && $novelSegments === [] && ! $this->isPureMemoryRecallMessage($latestUserMessage)) {
            $cleanQ = preg_replace('/\s+/u', ' ', trim($latestUserMessage)) ?? '';
            if ($cleanQ !== ''
                && ! preg_match('/^(?:alo+|xin\s+chào|chào|hello|hi|cảm\s+ơn|ok|kiểm\s+tra\s+lại)\b/ui', $cleanQ)
                && ! $this->isClauseAlreadyCovered($cleanQ, $merged)) {
                $merged[] = 'Hỏi mới: '.mb_substr($cleanQ, 0, 90, 'UTF-8');
            } elseif ($merged === [] && $replyTopic !== '' && ! preg_match('/^(?:Chào hỏi khách hàng|Cảm ơn \/ Kết thúc trao đổi|Ghi nhận thông tin liên hệ)$/u', $replyTopic)) {
                $merged[] = mb_substr($replyTopic, 0, 90, 'UTF-8');
            }
        }

        // Preserve any missing concrete preference inside index 0 itself when NOT already governed by canonical 7-slot state
        if (! $useCanonicalSlots) {
            $missingPrefs = $this->extractMissingDurablePreferences($prev, implode(' | ', $merged));
            if ($missingPrefs !== []) {
                $missingStr = implode(', ', $missingPrefs);
                if ($merged !== [] && $this->isDurableSpecClause($merged[0])) {
                    $merged[0] = $this->truncateCleanly($merged[0], max(120, 230 - mb_strlen($missingStr, 'UTF-8') - 2)).', '.$missingStr;
                } else {
                    array_unshift($merged, 'Ghi nhớ: '.$missingStr);
                }
            }
        }

        $headerOverhead = $leadHeader !== null ? mb_strlen($leadHeader, 'UTF-8') + 3 : 0;
        $compacted = $this->compactAnchoredSegments($merged, 5, max(220, 450 - $headerOverhead));
        if ($compacted === [] && $leadHeader === null) {
            return $curr !== '' ? $curr : $prev;
        }

        return $this->assembleSummaryString($leadHeader, $compacted, $leadStyle, $name, $phone)
            ?? ($curr !== '' ? $curr : $prev);
    }

    /**
     * Normalize pipe-delimited summary text into deduplicated atomic segments without repeating lead boilerplate.
     *
     * @return list<string>
     */
    private function extractSummarySegments(string $raw, ?string $name = null, ?string $phone = null): array
    {
        $cleaned = preg_replace('/^\[KH:[^\]]+\]\s*/u', '', trim($raw)) ?? trim($raw);
        $cleaned = preg_replace('/^Khách(?:\s+hàng)?:\s*[^|\r\n]+(?:\s*\|\s*|$)/u', '', $cleaned) ?? $cleaned;
        $parts = preg_split('/\s*\|\s*/u', $cleaned) ?: [];
        $out = [];
        $preferences = [];

        foreach ($parts as $p) {
            $p = $this->cleanSegmentLeadBoilerplate(trim($p), $name, $phone);
            if ($p === '' || $this->isNoiseOrStaleDisavowalSegment($p, $name !== null && $name !== '', $phone !== null && $phone !== '')) {
                continue;
            }

            if ($this->isDurableSpecClause($p)) {
                if (! $this->isClauseAlreadyCovered($p, $preferences)) {
                    $preferences[] = $p;
                }
                continue;
            }

            if (! $this->isClauseAlreadyCovered($p, $out)) {
                $out[] = $p;
            }
        }

        if (count($preferences) > 1) {
            $combinedPref = $this->truncateCleanly(implode('; ', $preferences), 235);
            $preferences = [$combinedPref];
        }

        return array_values(array_merge($preferences, $out));
    }

    private function isNoiseOrStaleDisavowalSegment(string $segment, bool $hasKnownName, bool $hasKnownPhone): bool
    {
        if ($segment === '') {
            return true;
        }

        $isPureIdentityUpdateClause = (bool) preg_match('/^(?:đổi\s+tên(?:\s+thành)?|cập\s+nhật\s+(?:sđt|số\s+điện\s+thoại|tên)|ghi\s+nhận\s+(?:tên|sđt|số\s+điện\s+thoại)|(?:à\s+)?gọi\s+mình\s+là\b|số\s+(?:nãy|mới|đúng)\b)/ui', $segment);
        if ($isPureIdentityUpdateClause && ($hasKnownName || $hasKnownPhone) && ! $this->isDurableSpecClause($segment)) {
            return true;
        }

        if (preg_match('/^(?:Yêu cầu|Xin)\s+(?:thông tin\s+)?liên hệ(?:\s+để\s+báo giá)?\.?$/ui', $segment)
            || preg_match('/^(?:tên|họ\s+tên|sđt|số\s+điện\s+thoại)\s*:/ui', $segment)
            || preg_match('/^Trước đó không có thông tin/ui', $segment)
            || preg_match('/(?:không\s+có\s+thông\s+tin\s+về.{1,60}trong\s+cuộc\s+trò\s+chuyện\s+trước|hiện\s+(?:tôi\s+)?chưa\s+có\s+thông\s+tin)/ui', $segment)
            || preg_match('/(?:màu\s+sắc\s+cá\s+nhân|câu\s+hỏi).{0,30}không\s+liên\s+quan\s+đến\s+(?:sản\s+phẩm|dịch\s+vụ)/ui', $segment)
            || preg_match('/(?:out\s+of\s+scope|unrelated\s+to\s+[a-z0-9_\-\s]{2,24}|personal\s+color\s+preference|ngoài\s+phạm\s+vi(?:\s+hỗ\s+trợ)?|câu\s+hỏi\s+cá\s+nhân|off[\-\s]?topic|từ\s+chối\s+và\s+chuyển\s+hướng|chuyện\s+cười|thời\s+tiết|phở\s+bò|bún\s+chả|mèo\s+hay\s+chó)/ui', $segment)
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

        $industryPattern = '/\b(?:web(?:site)?|shop|ngành|lĩnh\s+vực)\s+(?:bán\s+|làm\s+|cho\s+)?(?:bán\s+hàng|thương\s+mại\s+điện\s+tử|tmđt|mỹ\s+phẩm|(?:phòng\s+khám\s+)?nha\s+khoa|phòng\s+khám|bất\s+động\s+sản|bđs|thời\s+trang|nội\s+thất|du\s+lịch|y\s+tế|thực\s+phẩm|xây\s+dựng|spa|thẩm\s+mỹ|nhà\s+hàng|f&b|giáo\s+dục)\b/ui';
        if (! preg_match('/\bmẫu(?:\s+(?:web(?:site)?|giao\s+diện))?\b/ui', $previousSummary)
            && preg_match($industryPattern, $previousSummary, $im)
            && ! preg_match($industryPattern, $currClean)) {
            $missing[] = mb_strtolower(trim($im[0]), 'UTF-8');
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
            if (count($segments) === 3) {
                $overflow = mb_strlen(implode(' | ', $segments), 'UTF-8') - $maxLength;
                $midLen = mb_strlen($segments[1], 'UTF-8');
                if ($midLen - $overflow >= 80) {
                    $segments[1] = $this->truncateCleanly($segments[1], $midLen - $overflow);
                    break;
                }
            }
            // Drop oldest middle segment (index 1), never dropping anchor (index 0) or newest segment
            array_splice($segments, 1, 1);
        }

        if (mb_strlen(implode(' | ', $segments), 'UTF-8') > $maxLength && count($segments) === 2) {
            $anchor = $this->truncateCleanly($segments[0], 240);
            $remain = max(80, $maxLength - mb_strlen($anchor, 'UTF-8') - 3);
            $segments = [$anchor, $this->truncateCleanly($segments[1], $remain)];
        }

        return $segments;
    }

    private function truncateCleanly(string $text, int $maxLength): string
    {
        $trimmed = trim($text);
        if (mb_strlen($trimmed, 'UTF-8') <= $maxLength) {
            return $trimmed;
        }

        $slice = mb_substr($trimmed, 0, $maxLength, 'UTF-8');
        $lastSep = max(
            (int) mb_strrpos($slice, ',', 0, 'UTF-8'),
            (int) mb_strrpos($slice, ';', 0, 'UTF-8'),
            (int) mb_strrpos($slice, ' ', 0, 'UTF-8')
        );
        if ($lastSep >= (int) floor($maxLength * 0.6)) {
            $slice = mb_substr($slice, 0, $lastSep, 'UTF-8');
        }

        return trim($slice, " \t\n\r\0\x0B,;:");
    }

    /**
     * @return array{header: ?string, style: 'pipe'|'bracket'}
     */
    private function resolveSingleLeadHeader(string $raw, ?string $name, ?string $phone): array
    {
        $trimmed = trim($raw);
        $leadParts = array_values(array_filter([
            $name !== null && trim($name) !== '' ? trim($name) : null,
            $phone !== null && trim($phone) !== '' ? trim($phone) : null,
        ]));

        if (preg_match('/^Khách(?:\s+hàng)?:\s*([^|\r\n]+)(?:\s*\||$)/u', $trimmed, $m)) {
            $existingHeader = trim((string) $m[1]);
            if ($leadParts === []) {
                return ['header' => 'Khách: '.$existingHeader, 'style' => 'pipe'];
            }

            return ['header' => 'Khách: '.implode(' - ', $leadParts), 'style' => 'pipe'];
        }

        if ($leadParts !== []) {
            return ['header' => '[KH: '.implode(' - ', $leadParts).']', 'style' => 'bracket'];
        }

        if (preg_match('/^\[KH:\s*([^\]]+)\]/u', $trimmed, $bm)) {
            return ['header' => '[KH: '.trim((string) $bm[1]).']', 'style' => 'bracket'];
        }

        return ['header' => null, 'style' => 'bracket'];
    }

    /**
     * @param  list<string>  $segments
     */
    private function assembleSummaryString(
        ?string $leadHeader,
        array $segments,
        string $style,
        ?string $name,
        ?string $phone,
    ): ?string {
        $segments = array_values(array_filter(array_map('trim', $segments), static fn (string $s): bool => $s !== ''));
        $body = implode(' | ', $segments);

        if ($leadHeader === null || $leadHeader === '') {
            return $body !== '' ? mb_substr($body, 0, 600, 'UTF-8') : null;
        }

        if ($body === '') {
            return $leadHeader;
        }

        if ($style === 'pipe') {
            return mb_substr($leadHeader.' | '.$body, 0, 600, 'UTF-8');
        }

        return mb_substr($leadHeader.' '.$body, 0, 600, 'UTF-8');
    }

    private function cleanLeadAndNoiseFromModelSummary(string $curr, ?string $name, ?string $phone): string
    {
        if ($curr === '') {
            return '';
        }

        $clean = trim((string) preg_replace('/^\[KH:[^\]]+\]\s*/u', '', $curr));
        $clean = trim((string) preg_replace('/^Khách(?:\s+hàng)?:\s*[^|\r\n]+(?:\s*\|\s*|$)/u', '', $clean));
        if ($clean === '') {
            return '';
        }

        $parts = array_map(static fn (string $s): string => trim($s), preg_split('/\s*\|\s*/u', $clean) ?: []);
        $kept = [];
        $hasName = $name !== null && $name !== '';
        $hasPhone = $phone !== null && $phone !== '';

        foreach ($parts as $part) {
            $cleanedPart = $this->cleanSegmentLeadBoilerplate($part, $name, $phone);
            if ($cleanedPart === '' || $this->isNoiseOrStaleDisavowalSegment($cleanedPart, $hasName, $hasPhone)) {
                continue;
            }
            $kept[] = $cleanedPart;
        }

        return implode(' | ', $kept);
    }

    private function cleanSegmentLeadBoilerplate(string $segment, ?string $name, ?string $phone): string
    {
        $clean = ltrim(trim($segment), "-•* \t");
        $clean = trim((string) preg_replace('/^(?:Lịch sử|Trước đó|Nhu cầu mới nhất|Đã phản hồi|Hỏi(?:\s+mới)?|Ghi nhớ):\s*/ui', '', $clean));
        if ($clean === '') {
            return '';
        }

        if ($name !== null && trim($name) !== '') {
            $escapedName = preg_quote(trim($name), '/');
            $stripped = preg_replace(
                '/^(?:Khách(?:\s+hàng)?\s+)?(?:(?:anh|chị|bạn|em)\s+)?'.$escapedName.'(?:\s*\([^)]*\))?(?:\s*[-–:]\s*(?:\+?84|0)\d{8,11})?\s*(?:(?:đã|vừa|muốn|đang)\s+)?(?:hỏi(?:\s+lại)?(?:\s+về)?|quan\s+tâm(?:\s+đến)?|yêu\s+cầu|cần\s+tìm\s+hiểu)?\s*[:,]?\s*/ui',
                '',
                $clean
            );
            if (is_string($stripped) && trim($stripped) !== '') {
                $clean = trim($stripped);
            }
        }

        $strippedGeneric = preg_replace(
            '/^(?:Khách(?:\s+hàng)?)\s+(?:\([^)]*\)\s+)?(?:(?:đã|vừa|muốn|đang)\s+)?(?:hỏi(?:\s+lại)?(?:\s+về)?|quan\s+tâm(?:\s+đến)?|yêu\s+cầu|cần\s+tìm\s+hiểu)\s*/ui',
            '',
            $clean
        );
        if (is_string($strippedGeneric) && trim($strippedGeneric) !== '') {
            $clean = trim($strippedGeneric);
        }

        if ($phone !== null && trim($phone) !== '') {
            $escapedPhone = preg_quote(trim($phone), '/');
            $clean = trim((string) preg_replace('/\(\s*'.$escapedPhone.'\s*\)/u', '', $clean));
        }

        // Strip trailing KB answer repetition prose ("Đã trả lời Zalo OA...", "Chúng tôi cung cấp...") when preceding question/topic exists
        $withoutKbEcho = preg_replace('/^(.{16,}?)\.\s*(?:Chúng\s+tôi|Trợ\s+lý|Đã)\s+(?:trả\s+lời|cung\s+cấp|xác\s+nhận|từ\s+chối|nêu)\b[^|]*$/ui', '$1', $clean);
        if (is_string($withoutKbEcho) && trim($withoutKbEcho) !== '') {
            $clean = trim($withoutKbEcho);
        }

        // Preserve neutral sample-browsing label explicitly as "Tham khảo mẫu..." so model never treats it as customer's active industry
        if (preg_match('/^(?:Yêu cầu|Hỏi)\s+(mẫu(?:\s+(?:web(?:site)?|giao\s+diện))?.*)$/ui', $clean, $sampleMatch)) {
            $clean = 'Tham khảo '.$sampleMatch[1];
        }

        // Prevent neutral sample-browsing questions ("xem mẫu web / mẫu giao diện màu vàng") from polluting summary with non-chosen colors
        if (preg_match('/\b(?:xem\s+mẫu|mẫu(?:\s+(?:web(?:site)?|giao\s+diện))?)\b/ui', $clean)
            && ! preg_match('/(?:đổi\s+sang|chọn\s+tông|thích\s+(?:web(?:site)?\s+)?màu|ngân\s+sách|\d+\s*trang|\bVAT\b|đa\s+ngôn\s+ngữ)/ui', $clean)) {
            $clean = trim((string) preg_replace('/\s*\bmàu\s+(?:đỏ|xanh(?:\s+(?:dương|lá|ngọc|đen|rêu|biển|navy|coban))?|vàng|trắng|đen|cam|tím|hồng|nâu|xám|bạc|be)\b/ui', '', $clean));
        }

        return trim((string) preg_replace('/\s{2,}/u', ' ', $clean), " \t\n\r\0\x0B,;:");
    }

    private function isDurableSpecClause(string $text): bool
    {
        if (preg_match('/\b(?:xem\s+mẫu|mẫu(?:\s+(?:web(?:site)?|giao\s+diện))?)\b/ui', $text)
            && ! preg_match('/(?:đổi\s+sang|ngân\s+sách|\d+\s*trang|\bVAT\b|đa\s+ngôn\s+ngữ)/ui', $text)) {
            return false;
        }

        return (bool) preg_match(
            '/(?:thích\s+(?:web(?:site)?\s+)?màu|tông\s+màu|màu\s+(?:đỏ|xanh(?:\s+(?:dương|lá|ngọc|đen|rêu|biển|navy|coban))?|vàng|trắng|đen|cam|tím|hồng|nâu|xám|bạc|be)|ngân\s+sách\s+[\d.,]+|(?:web(?:site)?|shop|dự\s+án|ngành|lĩnh\s+vực)\s+(?:bán\s+|cho\s+|về\s+)?(?:mỹ\s+phẩm|nha\s+khoa|bất\s+động\s+sản|bđs|thời\s+trang|nội\s+thất|du\s+lịch|y\s+tế|phòng\s+khám|thực\s+phẩm|xây\s+dựng|spa|thẩm\s+mỹ|nhà\s+hàng|f&b|giáo\s+dục|bán\s+hàng|giới\s+thiệu|tmđt|thương\s+mại\s+điện\s+tử)|(?:chọn|chốt|đổi\s+(?:sang|lên)|nâng\s+(?:lên|sang))\s+(?:gói\s+[\p{L}\p{N}]{2,}|[A-Za-z]{2,12}\s*\d{1,3}\b)|\d+\s*(?:trang|nhân\s+viên|tài\s+khoản|user)|(?:xuất|không(?:\s+cần)?)\s+(?:hóa\s+đơn\s+)?VAT|đa\s+ngôn\s+ngữ|chỉ\s+tiếng\s+Việt)/ui',
            $text
        );
    }

    /**
     * Rule "2 là cập nhật cái cũ": replace stale color, budget, industry, package, page/user counts, feature toggles, or phone
     * inside existing segments ONLY when the customer explicitly signals an update (never overwriting on neutral KB queries).
     *
     * @param  list<string>  $segments
     * @return list<string>
     */
    private function applyInPlaceUpdatesToSegments(
        array $segments,
        string $currBody,
        string $latestUserMessage,
        ?string $newPhone,
    ): array {
        $updateSignal = trim($latestUserMessage.' '.$currBody);

        $colorPattern = '/\bmàu\s+(đỏ|xanh(?:\s+(?:dương|lá|ngọc|đen|rêu|biển|navy|coban))?|vàng|trắng|đen|cam|tím|hồng|nâu|xám|bạc|be)\b/ui';
        $explicitColorUpdatePattern = '/(?:đổi|chuyển|thích|chọn|muốn|tông|sửa(?:\s+lại)?|chốt|làm)\s*(?:(?:sang|qua|về|lại)\s+)?(?:làm\s+)?(?:web(?:site)?\s+)?màu\s+(đỏ|xanh(?:\s+(?:dương|lá|ngọc|đen|rêu|biển|navy|coban))?|vàng|trắng|đen|cam|tím|hồng|nâu|xám|bạc|be)\b/ui';
        $newColor = null;
        if (! preg_match('/\bmẫu\b.{0,24}\bmàu\b|\b(?:đẹp|có\s+sẵn|xem\s+mẫu|hợp)\s+không\b/ui', $latestUserMessage)) {
            if (preg_match($explicitColorUpdatePattern, $latestUserMessage, $ncm)) {
                $newColor = 'màu '.mb_strtolower(trim($ncm[1]), 'UTF-8');
            } elseif (preg_match($explicitColorUpdatePattern, $currBody, $ccm)) {
                $newColor = 'màu '.mb_strtolower(trim($ccm[1]), 'UTF-8');
            }
        }

        $budgetPattern = '/ngân\s+sách\s+(?:khoảng\s+|tầm\s+|lên\s+|xuống\s+|mới\s+)?([\d.,]+\s*(?:triệu|tr|k|nghìn|đồng|đ|vnd|usd|\$))/ui';
        $newBudget = null;
        if (preg_match($budgetPattern, $updateSignal, $nbm)) {
            $newBudget = mb_strtolower(trim($nbm[1]), 'UTF-8');
        }

        $industryBody = '\b(?:web(?:site)?|shop|ngành|lĩnh\s+vực)\s+(?:bán\s+|làm\s+|cho\s+)?(bán\s+hàng|thương\s+mại\s+điện\s+tử|tmđt|mỹ\s+phẩm|(?:phòng\s+khám\s+)?nha\s+khoa|phòng\s+khám|bất\s+động\s+sản|bđs|thời\s+trang|nội\s+thất|du\s+lịch|y\s+tế|thực\s+phẩm|xây\s+dựng|spa|thẩm\s+mỹ|nhà\s+hàng|f&b|giáo\s+dục)\b';
        $industryPattern = '/'.$industryBody.'/ui';
        $newIndustry = null;
        if ($latestUserMessage !== ''
            && preg_match('/(?:đổi|chuyển|không\s+làm|sửa(?:\s+lại)?)\s+(?:sang\s+|qua\s+)?/ui', $latestUserMessage)
            && preg_match($industryPattern, $latestUserMessage, $indHit)) {
            $newIndustry = trim($indHit[0]);
        } elseif ($latestUserMessage === '' && preg_match('/(?:đổi|chuyển)\s+(?:sang\s+|qua\s+)?(?:làm\s+)?('.$industryBody.')/ui', $currBody, $cim)) {
            $newIndustry = trim($cim[1]);
        }

        // Industry-agnostic package choice capture: matches any tenant package after "chốt/chọn/đổi sang gói <Name>" or alphanumeric SKU ("chốt Web2", "chọn Pro1")
        $packageChoicePattern = '/(?:chọn|chốt|đổi\s+(?:sang|lên)|nâng\s+(?:lên|sang)|chuyển\s+(?:sang|qua)|lấy)\s*:?\s*(?:gói\s+([\p{L}\p{N}][\p{L}\p{N}\s\-\/]{1,34}?)|([A-Za-z]{2,12}\s*\d{1,3}))(?=\s*(?:[,.;|!?]|với\b|giá\b|cho\b|nhé\b|nha\b|ạ\b|đi\b|luôn\b|nhưng\b|thôi\b|vì\b|nhờ\b|$))/ui';
        $isPackageComparisonQuestion = $latestUserMessage !== ''
            && (bool) preg_match('/(?:nên\s+(?:chọn|dùng|lấy)|so\s+sánh|\bhay\b|\bhoặc\b).*\?/ui', $latestUserMessage);
        $newPackage = null;
        if (! $isPackageComparisonQuestion && preg_match($packageChoicePattern, $updateSignal, $npm)) {
            $candidatePkg = trim(($npm[1] ?? '') !== '' ? $npm[1] : ($npm[2] ?? ''));
            if ($candidatePkg !== '' && ! preg_match('/^(?:nào|gì|rẻ\s+nhất|tốt\s+nhất|phù\s+hợp|cơ\s+bản|nâng\s+cao)$/ui', $candidatePkg)) {
                $newPackage = $candidatePkg;
            }
        }

        $pagePattern = '/\b(\d+)\s*trang\b/ui';
        $newPageCount = null;
        if (preg_match('/(?:tăng|nâng|giảm|đổi|cần|làm|sửa(?:\s+lại)?)\s+(?:lên\s+|xuống\s+|thành\s+|khoảng\s+|tầm\s+)?(\d+)\s*trang\b/ui', $updateSignal, $npgm)) {
            $newPageCount = $npgm[1].' trang';
        }

        $dropMultiLang = (bool) preg_match('/(?:bỏ|không\s+(?:cần|làm|dùng|lấy)|hủy)(?:\s+(?:phần|tính\s+năng|mục|yêu\s+cầu|chế\s+độ))?\s+(?:web\s+)?đa\s+ngôn\s+ngữ/ui', $updateSignal);
        $dropVat = (bool) preg_match('/(?:không\s+(?:cần|xuất|lấy)|bỏ)\s+(?:hóa\s+đơn\s+)?VAT\b/ui', $updateSignal);

        $updated = [];
        $appliedIndustryUpdate = false;
        $appliedPackageUpdate = false;
        foreach ($segments as $idx => $seg) {
            $next = $seg;
            $isSpecSeg = $this->isDurableSpecClause($seg);

            if ($isSpecSeg && $newColor !== null && preg_match($colorPattern, $next, $ocm)) {
                $oldColor = 'màu '.mb_strtolower(trim($ocm[1]), 'UTF-8');
                if ($oldColor !== $newColor) {
                    $next = (string) preg_replace($colorPattern, $newColor, $next);
                }
            }

            if ($isSpecSeg && $newBudget !== null && preg_match($budgetPattern, $next, $obm)) {
                $oldBudget = mb_strtolower(trim($obm[1]), 'UTF-8');
                if ($oldBudget !== $newBudget) {
                    $next = (string) preg_replace($budgetPattern, 'ngân sách '.$newBudget, $next);
                }
            }

            if ($isSpecSeg && $newIndustry !== null) {
                if (preg_match($industryPattern, $next, $oim)) {
                    if (mb_strtolower($oim[0], 'UTF-8') !== mb_strtolower($newIndustry, 'UTF-8')) {
                        $next = (string) preg_replace($industryPattern, $newIndustry, $next);
                    }
                    $appliedIndustryUpdate = true;
                } elseif ($idx === 0 && ! $appliedIndustryUpdate && mb_stripos($next, $newIndustry, 0, 'UTF-8') === false) {
                    $next = trim($next, " \t\n\r\0\x0B,;:").', '.$newIndustry;
                    $appliedIndustryUpdate = true;
                }
                $newIndustryLower = mb_strtolower($newIndustry, 'UTF-8');
                foreach (['mỹ phẩm', 'bất động sản', 'thời trang', 'nội thất', 'du lịch', 'thực phẩm', 'xây dựng', 'giáo dục'] as $oldInd) {
                    if (! str_contains($newIndustryLower, $oldInd)) {
                        $next = (string) preg_replace('/(?:^|,\s*)'.preg_quote($oldInd, '/').'(?=\s*[,;]|$)/ui', '', $next);
                    }
                }
            }

            if ($isSpecSeg && $newPackage !== null) {
                $next = (string) preg_replace('/(?:,\s*)?hỏi\s+nên\s+(?:chọn|chốt)\s+gói\s+[^;|]+/ui', '', $next);
                $bareSkuPattern = '/\b[A-Za-z]{2,12}\s*\d{1,3}(?:\s+trọn\s+gói)?\b/ui';
                $colonPackagePattern = '/(?:chọn|chốt)\s*:\s*([^,;|\r\n]{2,36}?(?:\s+trọn\s+gói)?)(?=\s*[,;|]|$)/ui';
                if (preg_match($packageChoicePattern, $next, $opm)) {
                    $oldPkg = trim(($opm[1] ?? '') !== '' ? $opm[1] : ($opm[2] ?? ''));
                    if (mb_strtolower($oldPkg, 'UTF-8') !== mb_strtolower($newPackage, 'UTF-8')) {
                        $next = (string) preg_replace($packageChoicePattern, 'chốt gói '.$newPackage, $next);
                    }
                    $appliedPackageUpdate = true;
                }
                if (preg_match($colonPackagePattern, $next, $cpm)) {
                    $oldColonPkg = trim($cpm[1]);
                    if (mb_strtolower($oldColonPkg, 'UTF-8') !== mb_strtolower($newPackage, 'UTF-8')
                        && ! preg_match('/^(?:ngành|màu|ngân\s+sách|\d+\s*trang)/ui', $oldColonPkg)) {
                        $next = (string) preg_replace($colonPackagePattern, 'chốt gói '.$newPackage, $next);
                        $appliedPackageUpdate = true;
                    }
                }
                if (! $appliedPackageUpdate && preg_match($bareSkuPattern, $next, $bpm)) {
                    if (mb_strtolower(trim($bpm[0]), 'UTF-8') !== mb_strtolower($newPackage, 'UTF-8')) {
                        $next = (string) preg_replace($bareSkuPattern, 'chốt gói '.$newPackage, $next, 1);
                    }
                    $appliedPackageUpdate = true;
                } elseif ($idx === 0 && ! $appliedPackageUpdate && $latestUserMessage !== '' && preg_match($packageChoicePattern, $latestUserMessage)) {
                    $next = trim($next, " \t\n\r\0\x0B,;:").', chốt gói '.$newPackage;
                    $appliedPackageUpdate = true;
                }
            }

            if ($isSpecSeg && $newPageCount !== null && preg_match($pagePattern, $next, $opgm)) {
                if (($opgm[1].' trang') !== $newPageCount) {
                    $next = (string) preg_replace($pagePattern, $newPageCount, $next);
                }
            }

            if ($isSpecSeg && $dropMultiLang) {
                $next = trim((string) preg_replace('/,?\s*(?:có\s+|hỗ\s+trợ\s+|web\s+)?đa\s+ngôn\s+ngữ(?:\s*(?:EN[\s\-\x{2010}-\x{2015}]+VI|VI[\s\-\x{2010}-\x{2015}]+EN|Anh[\s\-\x{2010}-\x{2015}]+Việt|Việt[\s\-\x{2010}-\x{2015}]+Anh))?/ui', '', $next));
                $next = trim((string) preg_replace('/,?\s*(?:song\s+ngữ|bilingual|EN[\s\-\x{2010}-\x{2015}]+VI|VI[\s\-\x{2010}-\x{2015}]+EN|Anh[\s\-\x{2010}-\x{2015}]+Việt|Việt[\s\-\x{2010}-\x{2015}]+Anh)/ui', '', $next));
                if (! preg_match('/chỉ\s+tiếng\s+Việt/ui', $next)) {
                    $next .= ', chỉ tiếng Việt';
                }
            }

            if ($isSpecSeg && $dropVat) {
                $next = trim((string) preg_replace('/\b(?:cần\s+)?xuất\s+(?:hóa\s+đơn\s+)?VAT\b/ui', 'không VAT', $next));
            }

            if ($newPhone !== null && preg_match_all('/(?<!\d)(?:\+?84|0)\d{8,11}(?!\d)/u', $next, $pm)) {
                foreach ($pm[0] as $foundPhone) {
                    $normFound = $this->normalizeVietnamesePhone($foundPhone);
                    if ($normFound !== null && $normFound !== $newPhone) {
                        $next = trim(str_replace([$foundPhone, '()'], ['', ''], $next));
                    }
                }
            }

            $next = trim((string) preg_replace('/\s{2,}/u', ' ', $next), " \t\n\r\0\x0B,;:");
            if ($next !== '' && ! $this->isClauseAlreadyCovered($next, $updated)) {
                $updated[] = $next;
            }
        }

        return $updated;
    }

    /**
     * Rule "1 là mới": extract strictly novel clauses/comma-items from model summary, dropping repeated topics and vague paraphrases.
     *
     * @param  list<string>  $existingSegments
     * @return list<string>
     */
    private function extractNovelDeltaSegments(
        array $existingSegments,
        string $currBody,
        ?string $name,
        ?string $phone,
    ): array {
        $candidates = [];
        $rawParts = preg_split('/\s*[|;]\s*|(?<=[.!?])\s+(?=\p{Lu})/u', $currBody) ?: [];
        foreach ($rawParts as $part) {
            $cleaned = $this->cleanSegmentLeadBoilerplate($part, $name, $phone);
            if ($cleaned === '' || $this->isNoiseOrStaleDisavowalSegment($cleaned, $name !== null, $phone !== null)) {
                continue;
            }
            $candidates[] = $cleaned;
        }

        $novel = [];
        foreach ($candidates as $cand) {
            $alreadyAll = array_merge($existingSegments, $novel);
            $commaItems = preg_split('/\s*,\s*/u', $cand) ?: [];

            if (count($commaItems) >= 2) {
                $freshItems = [];
                foreach ($commaItems as $item) {
                    $itemClean = $this->cleanSegmentLeadBoilerplate($item, $name, $phone);
                    if ($itemClean === '' || preg_match('/^(?:bỏ|hủy)(?:\s+phần|\s+tính\s+năng)?\s+(?:web\s+)?đa\s+ngôn\s+ngữ\b/ui', $itemClean)) {
                        continue;
                    }
                    if (! $this->isClauseAlreadyCovered($itemClean, array_merge($alreadyAll, $freshItems))) {
                        $freshItems[] = $itemClean;
                    }
                }
                if ($freshItems !== []) {
                    $novel[] = implode(', ', $freshItems);
                }

                continue;
            }

            if (! $this->isClauseAlreadyCovered($cand, $alreadyAll)) {
                $novel[] = $cand;
            }
        }

        return $novel;
    }

    /**
     * Determine whether a candidate clause is already represented in existing summary segments
     * without falsely swallowing distinct numbers, domains, or SKUs (e.g. "lượt #1" vs "lượt #2").
     *
     * @param  list<string>  $existingSegments
     */
    private function isClauseAlreadyCovered(string $clause, array $existingSegments): bool
    {
        if ($existingSegments === []) {
            return false;
        }

        $normClause = $this->text->normalizeForSearch($clause);
        if ($normClause === '') {
            return true;
        }

        // Never overwrite/duplicate concrete color/budget anchors with generic phrases like "màu website" or "hỏi ngân sách"
        $joinedExisting = $this->text->normalizeForSearch(implode(' | ', $existingSegments));
        if (preg_match('/^(?:hoi\s+(?:ve\s+)?)?mau(?:\s+sac)?(?:\s+(?:web|website|ca\s+nhan))?$/u', $normClause)
            && preg_match('/\bmau\s+(?:do|xanh|vang|trang|den|cam|tim|hong|nau|xam|bac|be)\b/u', $joinedExisting)) {
            return true;
        }

        if (str_contains($joinedExisting, $normClause)) {
            return true;
        }

        $canonicalUnit = static fn (string $s): string => preg_replace('/(\d)\s*tr\b/ui', '$1 triệu', $s) ?? $s;
        $clauseForTokens = preg_replace('/^(?:(?:đã|vừa)\s+)?(?:đổi\s+(?:sang|thành|lên|qua)(?:\s+chọn|\s+làm)?|chuyển\s+(?:sang|qua)(?:\s+làm)?|nâng\s+(?:lên|sang)|tăng|giảm|giữ(?:\s+nguyên)?|cập\s+nhật(?:\s+lại)?|sửa(?:\s+lại)?|chọn\s+(?:tông|lại)?|muốn\s+làm)\s+/ui', '', trim($clause)) ?? $clause;
        $clauseTokens = $this->text->tokenize($canonicalUnit($clauseForTokens), true);
        if ($clauseTokens === []) {
            $clauseTokens = $this->text->tokenize($canonicalUnit($clauseForTokens), false);
        }
        if ($clauseTokens === []) {
            return true;
        }

        // Extract hard entity discriminators (numbers, domains, prices, package indices) that must match too
        preg_match_all('/(?:\d+(?:[.,]\d+)?[kđm]?|\.[a-z]{2,6}\b|web\d+|business\s*\d+|email\s+start\s*\d+)/ui', $clause, $discMatches);
        $clauseDiscriminators = array_values(array_unique(array_map(
            fn (string $d): string => $this->text->normalizeForSearch($d),
            $discMatches[0] ?? []
        )));

        foreach ($clauseDiscriminators as $disc) {
            if ($disc !== '' && ! str_contains($joinedExisting, $disc)) {
                return false;
            }
        }

        $existingTokenSet = array_flip($this->text->tokenize($canonicalUnit($joinedExisting), false));
        $globalMatched = 0;
        foreach ($clauseTokens as $tok) {
            if (isset($existingTokenSet[$tok])) {
                $globalMatched++;
            }
        }
        if (($globalMatched / count($clauseTokens)) >= 0.80) {
            return true;
        }

        foreach ($existingSegments as $seg) {
            $segTokenSet = array_flip($this->text->tokenize($canonicalUnit($seg), false));
            $segMatched = 0;
            foreach ($clauseTokens as $tok) {
                if (isset($segTokenSet[$tok])) {
                    $segMatched++;
                }
            }
            if (($segMatched / count($clauseTokens)) >= 0.72) {
                return true;
            }
        }

        return false;
    }

    public function isPureMemoryRecallMessage(string $message): bool
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return false;
        }

        return (bool) preg_match(
            '/(?:(?:tôi|mình|em)\s+(?:đã\s+|vừa\s+|nãy\s+|lúc\s+nãy\s+)?(?:có\s+|đang\s+)?(?:tên(?!\s+miền)|sđt|số\s+(?:điện\s+thoại|đt|dt)|thích\s+(?:web(?:site)?\s+)?màu|ngân\s+sách|bán\s+gì|làm\s+(?:web\s+)?ngành\s+gì|chốt\s+(?:làm|gói|đổi|màu|ngành|web)|cần\s+mấy\s+trang)|(?:tôi|mình|em)\s+(?:có\s+)?còn\s+(?:yêu\s+cầu|cần|muốn|làm|chọn)\b|(?:tôi|mình|em)\s+(?:đã\s+)?chốt\s+.{0,36}\b(?:gì|nào|bao\s+nhiêu|mấy)\b|(?:màu\s+(?:website|web|gì)|ngành\s+gì|bao\s+nhiêu\s+trang).{0,28}(?:mình|tôi|em|chốt|đổi)|(?:nhắc\s+lại|kiểm\s+tra\s+lại|tóm\s+tắt(?:\s+lại|\s+giúp|\s+toàn\s+bộ)?)\s+(?:thông\s+tin|yêu\s+cầu|mình|tôi|em)|^(?:nhắc\s+lại|kiểm\s+tra\s+lại|tóm\s+tắt\s+(?:lại|giúp\s+(?:mình|tôi|em)))\b|what\s+(?:is\s+my\s+(?:name|phone|favorite)|color\s+did\s+i))/ui',
            $trimmed
        );
    }

    /**
     * Extract concise pinned project specs (segment 0) from previous summary so directive can override template-browsing chatter.
     */
    public function extractPinnedSpecsLine(?string $previousSummary): ?string
    {
        if ($previousSummary === null || trim($previousSummary) === '') {
            return null;
        }

        $segments = $this->extractSummarySegments($previousSummary);
        if ($segments === [] || ! $this->isDurableSpecClause($segments[0])) {
            return null;
        }

        return $this->truncateCleanly($segments[0], 220);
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
