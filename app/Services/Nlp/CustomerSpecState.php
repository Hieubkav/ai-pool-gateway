<?php

namespace App\Services\Nlp;

/**
 * Structured 7-slot customer requirement state (N3):
 * Replaces brittle free-text regex chaining on cumulative `summary` strings with canonical
 * in-place slot overwrites so conflicting multi-turn updates never leave stale values or truncate.
 *
 * 100% multi-tenant & industry-agnostic (zero hardcoded brand or package names).
 */
class CustomerSpecState
{
    private const COLOR_GROUP = '(đỏ|xanh(?:\s+(?:dương|lá|ngọc|đen|rêu|biển|navy|coban))?|vàng|trắng|đen|cam|tím|hồng|nâu|xám|bạc|be)';

    private const INDUSTRY_BODY = '\b(?:web(?:site)?|shop|ngành|lĩnh\s+vực|dự\s+án)\s+(?:bán\s+|làm\s+|cho\s+|về\s+)?(bán\s+hàng|thương\s+mại\s+điện\s+tử|tmđt|mỹ\s+phẩm|(?:phòng\s+khám\s+)?nha\s+khoa|phòng\s+khám|bất\s+động\s+sản|bđs|thời\s+trang(?:\s+công\s+sở)?|nội\s+thất|du\s+lịch|y\s+tế|thực\s+phẩm|xây\s+dựng|spa|thẩm\s+mỹ|nhà\s+hàng|f&b|giáo\s+dục)\b';

    public function __construct(
        public ?string $industry = null,
        public ?string $pages = null,
        public ?string $color = null,
        public ?string $language = null,
        public ?string $vat = null,
        public ?string $budget = null,
        public ?string $package = null,
    ) {}

    /**
     * Parse existing durable spec segment(s) into canonical slots while ignoring sample-browsing segments.
     *
     * @param  list<string>  $specSegments
     */
    public static function fromSegments(array $specSegments): self
    {
        $state = new self();

        foreach ($specSegments as $seg) {
            $trimmed = trim($seg);
            if ($trimmed === '' || self::isSampleBrowsingOnly($trimmed)) {
                continue;
            }
            $state->absorbText($trimmed, strictUserIntent: false);
        }

        return $state;
    }

    /**
     * Apply explicit updates from the latest customer turn (and fallback to model summary when user message is empty).
     */
    public function applyTurnUpdate(string $latestUserMessage, string $modelSummaryBody = ''): self
    {
        $userTrim = trim($latestUserMessage);
        $modelTrim = trim($modelSummaryBody);

        if ($userTrim !== '') {
            if (! self::isSampleBrowsingOnly($userTrim)) {
                $this->absorbText($userTrim, strictUserIntent: true);
            }

            // Allow model summary to fill slots ONLY when user wasn't asking a neutral question/comparison/sample browse
            if ($modelTrim !== '' && ! self::isSampleBrowsingOnly($userTrim) && ! self::isQuestionWithoutDecision($userTrim)) {
                $this->absorbMissingOrConfirmedFromModel($modelTrim, $userTrim);
            }

            return $this;
        }

        if ($modelTrim !== '' && ! self::isSampleBrowsingOnly($modelTrim)) {
            $this->absorbText($modelTrim, strictUserIntent: false);
        }

        return $this;
    }

    public function hasAny(): bool
    {
        return $this->industry !== null
            || $this->pages !== null
            || $this->color !== null
            || $this->language !== null
            || $this->vat !== null
            || $this->budget !== null
            || $this->package !== null;
    }

    public function slotCount(): int
    {
        $count = 0;
        foreach ([$this->industry, $this->pages, $this->color, $this->language, $this->vat, $this->budget, $this->package] as $v) {
            if ($v !== null && $v !== '') {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Render compact, human-readable canonical spec anchor (~80-180 chars even after 100 turns).
     */
    public function renderPinnedLine(): ?string
    {
        $parts = [];
        if ($this->industry !== null) {
            $parts[] = $this->industry;
        }
        if ($this->pages !== null) {
            $parts[] = $this->pages;
        }
        if ($this->color !== null) {
            $parts[] = $this->color;
        }
        if ($this->language !== null) {
            $parts[] = $this->language;
        }
        if ($this->vat !== null) {
            $parts[] = $this->vat;
        }
        if ($this->budget !== null) {
            $parts[] = 'ngân sách '.$this->budget;
        }
        if ($this->package !== null) {
            $parts[] = 'chốt gói '.$this->package;
        }

        return $parts !== [] ? implode(', ', $parts) : null;
    }

    private function absorbText(string $text, bool $strictUserIntent): void
    {
        // 1. Industry
        $isNegativeOldIndustry = (bool) preg_match('/(?:đổi|chuyển|không\s+làm|sửa(?:\s+lại)?)\s+(?:sang\s+|qua\s+)?/ui', $text);
        if (preg_match_all('/'.self::INDUSTRY_BODY.'/ui', $text, $indMatches, PREG_SET_ORDER)) {
            // If user wrote "không làm web mỹ phẩm nữa mà chuyển sang làm website phòng khám nha khoa", take the LAST matched industry!
            $picked = $isNegativeOldIndustry ? end($indMatches) : $indMatches[0];
            $candidate = trim((string) ($picked[0] ?? ''));
            if ($candidate !== '' && (! $strictUserIntent || ! str_contains($text, '?') || $isNegativeOldIndustry)) {
                $this->industry = preg_replace('/\s+/u', ' ', $candidate) ?? $candidate;
            }
        }

        // 2. Page count
        if ($strictUserIntent) {
            if (preg_match('/(?:tăng|nâng|giảm|đổi|cần|làm|sửa(?:\s+lại)?|khoảng|tầm)\s+(?:lên\s+|xuống\s+|thành\s+|khoảng\s+|tầm\s+)?(\d{1,4})\s*trang\b/ui', $text, $pm)) {
                $this->pages = $pm[1].' trang';
            }
        } elseif (preg_match('/\b(\d{1,4})\s*trang\b/ui', $text, $pm)) {
            $this->pages = $pm[1].' trang';
        }

        // 3. Color (never triggered by neutral sample-browsing "mẫu ... màu ...")
        if (! preg_match('/\bmẫu\b.{0,28}\bmàu\b|\b(?:đẹp|có\s+sẵn|xem\s+mẫu|hợp)\s+không\b/ui', $text)) {
            $explicitColorRegex = '/(?:đổi|chuyển|thích|chọn|muốn|tông|sửa(?:\s+lại)?|chốt|làm)\s*(?:(?:tông\s+)?màu\s+)?(?:(?:sang|qua|về|lại|thành)\s+)?(?:làm\s+)?(?:web(?:site)?\s+)?(?:tông\s+)?màu\s+'.self::COLOR_GROUP.'\b/ui';
            if (preg_match_all($explicitColorRegex, $text, $cmAll, PREG_SET_ORDER)) {
                // Take the first explicit affirmative selection (ignoring trailing "bỏ màu hồng đi")
                $chosenColor = null;
                foreach ($cmAll as $cm) {
                    $chosenColor = 'màu '.mb_strtolower(trim($cm[1]), 'UTF-8');
                    break;
                }
                if ($chosenColor !== null) {
                    $this->color = $chosenColor;
                }
            } elseif (! $strictUserIntent && preg_match('/\bmàu\s+'.self::COLOR_GROUP.'\b/ui', $text, $cm)) {
                $this->color = 'màu '.mb_strtolower(trim($cm[1]), 'UTF-8');
            }
        }

        // 4. Budget
        if (preg_match('/ngân\s+sách\s+(?:dự\s+kiến\s+|khoảng\s+|tầm\s+|lên\s+|xuống\s+|mới\s+)?([\d.,]+\s*(?:triệu|tr|k|nghìn|đồng|đ|vnd|usd|\$))/ui', $text, $bm)) {
            $this->budget = mb_strtolower(trim($bm[1]), 'UTF-8');
        } elseif ($strictUserIntent && preg_match('/(?:nâng|tăng|giảm|đổi)\s+ngân\s+sách\s+(?:lên|xuống|thành|sang)\s+(?:khoảng\s+|tầm\s+)?([\d.,]+\s*(?:triệu|tr|k|nghìn|đồng|đ|vnd|usd|\$))/ui', $text, $bm)) {
            $this->budget = mb_strtolower(trim($bm[1]), 'UTF-8');
        }

        // 5. Language toggle (negation ALWAYS wins over positive mention in same sentence)
        if (preg_match('/(?:bỏ|không\s+(?:cần|làm|dùng|lấy)|hủy)(?:\s+(?:phần|tính\s+năng|mục|yêu\s+cầu|chế\s+độ))?\s+(?:web\s+)?đa\s+ngôn\s+ngữ|chỉ\s+(?:làm|dùng|cần)?\s*tiếng\s+việt/ui', $text)) {
            $this->language = 'chỉ tiếng Việt';
        } elseif ((! $strictUserIntent || ! str_contains($text, '?'))
            && preg_match('/(?:(?:cần|thêm|làm|muốn|hỗ\s+trợ|yêu\s+cầu)\s+(?:tính\s+năng\s+)?(?:web\s+)?(đa\s+ngôn\s+ngữ|song\s+ngữ(?:\s+(?:Anh[\s\-]+Việt|Việt[\s\-]+Anh))?)|\b(đa\s+ngôn\s+ngữ|song\s+ngữ(?:\s+(?:Anh[\s\-]+Việt|Việt[\s\-]+Anh))?)\b)/ui', $text, $lm)) {
            $val = trim(($lm[1] ?? '') !== '' ? $lm[1] : ($lm[2] ?? ''));
            if ($val !== '' && (! $strictUserIntent || preg_match('/(?:cần|thêm|làm|muốn|yêu\s+cầu|chốt)/ui', $text))) {
                $this->language = $val;
            }
        }

        // 6. VAT toggle (never overwrite from pure question "có xuất VAT không?")
        if (preg_match('/(?:không\s+(?:cần|xuất|lấy)|bỏ)\s+(?:yêu\s+cầu\s+)?(?:xuất\s+)?(?:hóa\s+đơn\s+)?(?:đỏ\s+)?VAT\b|\bkhông\s+VAT\b/ui', $text)) {
            $this->vat = 'không VAT';
        } elseif (preg_match('/\bVAT\b/ui', $text)) {
            $isPureVatQuestion = $strictUserIntent && (bool) preg_match('/(?:có\s+(?:hỗ\s+trợ\s+)?xuất\s+(?:hóa\s+đơn\s+)?(?:đỏ\s+)?VAT\s+(?:không|ko|k)\b|có\s+còn\s+yêu\s+cầu.{0,40}VAT)/ui', $text);
            if (! $isPureVatQuestion && (! $strictUserIntent || preg_match('/(?:cần|muốn|thêm|xuất|yêu\s+cầu|chốt)/ui', $text))) {
                $this->vat = 'VAT';
            }
        }

        // 7. Package selection (strictly industry-agnostic; strips trailing billing/filler suffixes)
        $isComparisonQ = $strictUserIntent && (bool) preg_match('/(?:nên\s+(?:chọn|dùng|lấy)|so\s+sánh|\bhay\b|\bhoặc\b).*\?/ui', $text);
        if (! $isComparisonQ) {
            $pkg = self::extractCleanPackageChoice($text, $strictUserIntent);
            if ($pkg !== null) {
                $this->package = $pkg;
            }
        }
    }

    private function absorbMissingOrConfirmedFromModel(string $modelText, string $userText): void
    {
        // Only absorb slots that the customer did NOT contradict in $userText
        $tmp = new self();
        $tmp->absorbText($modelText, strictUserIntent: false);

        if ($this->industry === null && $tmp->industry !== null) {
            $this->industry = $tmp->industry;
        }
        if ($this->pages === null && $tmp->pages !== null) {
            $this->pages = $tmp->pages;
        }
        if ($this->color === null && $tmp->color !== null && ! preg_match('/bỏ\s+màu/ui', $userText)) {
            $this->color = $tmp->color;
        }
        if ($this->budget === null && $tmp->budget !== null) {
            $this->budget = $tmp->budget;
        }
        if ($this->package === null && $tmp->package !== null) {
            $this->package = $tmp->package;
        }
    }

    private static function extractCleanPackageChoice(string $text, bool $strictUserIntent): ?string
    {
        $pattern = '/(?:chọn|chốt|đổi\s+(?:sang|lên)|nâng\s+(?:lên|sang)|chuyển\s+(?:sang|qua)|lấy)\s*:?\s*(?:gói\s+([\p{L}\p{N}][\p{L}\p{N}\s\-\/]{1,34}?)|([A-Za-z]{2,12}\s*\d{1,3}))(?=\s*(?:[,.;|!?]|thuê\s+theo\s+tháng|trọn\s+gói|thay\s+cho|với\b|giá\b|cho\b|nhé\b|nha\b|ạ\b|đi\b|luôn\b|nhưng\b|thôi\b|vì\b|nhờ\b|$))/ui';
        if (preg_match($pattern, $text, $m)) {
            return self::sanitizePackageName(($m[1] ?? '') !== '' ? $m[1] : ($m[2] ?? ''));
        }

        if (! $strictUserIntent) {
            if (preg_match('/(?:chọn|chốt)\s*:\s*(?:gói\s+)?([^,;|\r\n]{2,34})(?=\s*[,;|]|$)/ui', $text, $cm)) {
                $cand = self::sanitizePackageName($cm[1]);
                if ($cand !== null && ! preg_match('/^(?:ngành|màu|ngân\s+sách|\d+\s*trang)/ui', $cand)) {
                    return $cand;
                }
            }
            if (preg_match('/\bgói\s+([A-Za-z]{2,12}\s*\d{1,3})\b/ui', $text, $gm)) {
                return self::sanitizePackageName($gm[1]);
            }
        }

        return null;
    }

    private static function sanitizePackageName(string $raw): ?string
    {
        $clean = trim($raw);
        $clean = (string) preg_replace('/\s+(?:thuê\s+theo\s+tháng|theo\s+tháng|trọn\s+gói|thay\s+cho.*|nhé|nha|ạ|đi|luôn|trang)$/ui', '', $clean);
        $clean = trim($clean, " \t\n\r\0\x0B.,:;-!?");

        if ($clean === '' || mb_strlen($clean, 'UTF-8') < 2 || mb_strlen($clean, 'UTF-8') > 34) {
            return null;
        }
        if (preg_match('/^(?:nào|gì|rẻ\s+nhất|tốt\s+nhất|phù\s+hợp|cơ\s+bản|nâng\s+cao|mới|cũ)$/ui', $clean)) {
            return null;
        }

        return $clean;
    }

    private static function isSampleBrowsingOnly(string $text): bool
    {
        return (bool) preg_match('/\b(?:xem\s+mẫu|tham\s+khảo\s+mẫu|mẫu(?:\s+(?:web(?:site)?|giao\s+diện))?)\b/ui', $text)
            && ! preg_match('/(?:đổi\s+sang|nâng\s+ngân\s+sách|chốt\s+gói|\d+\s*trang|\bVAT\b|đa\s+ngôn\s+ngữ)/ui', $text);
    }

    private static function isQuestionWithoutDecision(string $text): bool
    {
        return str_contains($text, '?')
            && ! preg_match('/(?:đổi\s+(?:sang|qua|thành)|chuyển\s+sang|chốt\s+gói|nâng\s+(?:ngân\s+sách|lên)|tăng\s+lên|bỏ\s+(?:phần|đa\s+ngôn\s+ngữ|màu|yêu\s+cầu|VAT)|không\s+cần\s+(?:xuất\s+)?VAT|chỉ\s+(?:làm|dùng)\s+tiếng\s+Việt)/ui', $text);
    }
}
