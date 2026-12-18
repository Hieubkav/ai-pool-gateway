<?php

declare(strict_types=1);

namespace App\Services\Satek\ReplyPostProcessors;

use App\Services\Satek\ToneWarmthSettingsService;

/**
 * Deterministic 0ms F7b Tone Warmth Guard ("Hiệu đính sự Ngoan" — Warmth without Sycophancy):
 * 100% domain-agnostic, multi-tenant safe, respects FE `pronoun_register` & `response_style`.
 *
 * Refinements applied deterministically when enabled (and skipped on `direct` style / EN / security refusals):
 *  1. Anti-Sycophancy: strips hollow GPT-style flattery openers ("Câu hỏi thật tuyệt vời!", "Bạn thật tinh tế!").
 *  2. Internal-Doc Leak Removal: hides robotic phrases like "trong tài liệu hiện có", "trong kho kiến thức hiện có".
 *  3. Soft Refusal & De-Robotizer: transforms cold legalistic openings ("Tôi chưa có dữ liệu xác nhận...",
 *     "Tôi chưa có thông tin chi tiết...", "Tôi có thể giới thiệu...") into warm, polite Vietnamese CSKH phrasing.
 *  4. Mid-Sentence Pronoun Capitalization Fix: normalizes machine-translated "Bạn" mid-sentence -> "bạn".
 *  5. Warm Register Opening Polish: ensures `warm` (Em/Anh-Chị) replies under friendly/consultative/professional
 *     do not start abruptly without a polite lead-in ("Dạ...").
 */
class ToneWarmthGuardProcessor implements ReplyPostProcessorInterface
{
    public function __construct(
        private readonly ?ToneWarmthSettingsService $settings = null,
    ) {}

    public function process(string $reply, array $ctx): string
    {
        return $this->inspectAndProcess($reply, $ctx)['reply'];
    }

    /**
     * Run deterministic tone warmth refinements and return both the refined reply and human-readable change labels.
     *
     * @param  array<string, mixed>  $ctx
     * @return array{reply: string, changes: list<string>, enabled: bool}
     */
    public function inspectAndProcess(string $reply, array $ctx): array
    {
        $enabled = $this->resolveEnabled($ctx);
        $original = trim($reply);

        if (! $enabled || $original === '' || ($ctx['language'] ?? 'vi') === 'en') {
            return ['reply' => $original, 'changes' => [], 'enabled' => $enabled];
        }

        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $style = (string) ($parsed['response_style'] ?? 'friendly');
        $register = (string) ($parsed['pronoun_register'] ?? 'warm');
        $mode = (string) ($ctx['tone_warmth_mode'] ?? ($this->settings?->mode() ?? ToneWarmthSettingsService::MODE_BALANCED));

        // Respect FE "Ngắn gọn, trực diện" style: never inject warmth padding on direct answers.
        if ($style === 'direct') {
            return ['reply' => $original, 'changes' => [], 'enabled' => $enabled];
        }

        // Never soften hard security / system-error refusals.
        if (preg_match('/(?:bỏ\s+qua\s+quy\s+tắc|không\s+thể\s+tiết\s+lộ|can\s+thiệp\s+hệ\s+thống|hiện\s+trợ\s+lý\s+ai\s+chưa\s+trả\s+lời)/ui', $original) === 1) {
            return ['reply' => $original, 'changes' => [], 'enabled' => $enabled];
        }

        $candidate = $original;
        $changes = [];

        // 1. Anti-Sycophancy: strip hollow GPT-style flattery openers while keeping the real answer intact
        $flatteryPatterns = [
            '/^(?:Ồ[,\s!]+)?(?:Đây\s+là\s+)?(?:một\s+)?(?:câu\s+hỏi|ý\s+tưởng|góc\s+nhìn)\s+(?:thật|cực\s+kỳ|rất|quá|vô\s+cùng)\s+(?:tuyệt\s+vời|xuất\s+sắc|sắc\s+bén|thông\s+minh|tinh\s+tế|hay|đỉnh|ấn\s+tượng)[^.!?\r\n]{0,60}[.!?\s]+/ui',
            '/^(?:Bạn|Anh\/chị|Anh\s+chị|Quý\s+khách)\s+(?:thật|quá|rất|cực\s+kỳ)\s+(?:tinh\s+tế|thông\s+minh|sắc\s+sảo|có\s+tầm\s+nhìn|tuyệt\s+vời)[^.!?\r\n]{0,60}[.!?\s]+/ui',
            '/^(?:Thật\s+ấn\s+tượng|Quá\s+tuyệt\s+vời|Tuyệt\s+vời\s+quá)[^.!?\r\n]{0,50}[.!?\s]+/ui',
        ];
        foreach ($flatteryPatterns as $pattern) {
            $stripped = preg_replace($pattern, '', $candidate);
            if (is_string($stripped) && $stripped !== $candidate && mb_strlen(trim($stripped), 'UTF-8') >= 24) {
                $candidate = $this->capitalizeFirst(trim($stripped));
                $changes[] = 'Lọc câu nịnh lố kiểu GPT';
                break;
            }
        }

        // 2. Remove robotic internal-doc phrasing ("trong tài liệu hiện có", "theo dữ liệu được cung cấp")
        $docLeakPatterns = [
            '/\s*(?:trong|theo|ở)\s+(?:tài\s+liệu|dữ\s+liệu|kho\s+kiến\s+thức|hồ\s+sơ\s+tài\s+liệu)\s+(?:hiện\s+có|được\s+cung\s+cấp|hiện\s+tại)(?=\s*(?:[,.;!?]|nên|để|về|$))/ui',
            '/\s*được\s+niêm\s+yết\s+trong\s+tài\s+liệu(?=\s*(?:[,.;!?]|$))/ui',
        ];
        $beforeDocLeak = $candidate;
        foreach ($docLeakPatterns as $pattern) {
            $cleaned = preg_replace($pattern, '', $candidate);
            if (is_string($cleaned) && $cleaned !== $candidate) {
                $candidate = preg_replace('/[ \t]{2,}/u', ' ', $cleaned) ?? $cleaned;
                $candidate = preg_replace('/\s+([,.;!?])/u', '$1', $candidate) ?? $candidate;
            }
        }
        if ($candidate !== $beforeDocLeak) {
            $changes[] = 'Ẩn cụm lộ tài liệu nội bộ';
        }

        // 3. Soften cold/legalistic refusal & machine-translated openings per FE pronoun_register
        $beforeSoften = $candidate;
        $candidate = $this->softenRoboticOpenings($candidate, $register, $mode);
        if ($candidate !== $beforeSoften) {
            $changes[] = 'Mềm hóa câu mở đầu / từ chối';
        }

        // 4. Fix mid-sentence machine-translated capitalization of "Bạn" -> "bạn"
        $beforeCap = $candidate;
        $candidate = (string) preg_replace('/(?<=[\p{L}\p{N},;:\-\x{2013}\x{2014}]\s)Bạn\b/u', 'bạn', $candidate);
        if ($candidate !== $beforeCap) {
            $changes[] = 'Chuẩn hóa chữ "bạn" tự nhiên';
        }

        // 5. Gentle opening polish for `warm` (Em/Anh-Chị) when reply starts abruptly without politeness lead-in
        if ($register === 'warm'
            && in_array($style, ['friendly', 'consultative'], true)
            && preg_match('/^(?:Dạ|Vâng|Chào|Xin\s+chào|Cảm\s+ơn|Rất\s+(?:tiếc|vui|hân\s+hạnh)|Xin\s+lỗi)/ui', $candidate) !== 1
            && preg_match('/^(?:Em|Bên\s+em|Hiện\s+(?:em|bên\s+em))\s+/u', $candidate) === 1
        ) {
            $lowerFirst = mb_strtolower(mb_substr($candidate, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($candidate, 1, null, 'UTF-8');
            $candidate = 'Dạ '.$lowerFirst;
            $changes[] = 'Thêm kính ngữ "Dạ" đầu câu';
        }

        // 6. Gentle-mode soft closer polish for `warm` register if ending with a cold period and no softener
        if ($mode === ToneWarmthSettingsService::MODE_GENTLE
            && $register === 'warm'
            && $style === 'friendly'
            && mb_strlen($candidate, 'UTF-8') >= 40
            && preg_match('/(?:ạ|nhé|nha)[.!?]*$/ui', $candidate) !== 1
            && preg_match('/[.!]\s*$/u', $candidate) === 1
            && preg_match('/[.!?]\s+\S/u', $candidate) !== 1
            && ! str_contains($candidate, "\n")
        ) {
            $candidate = preg_replace('/([.!])\s*$/u', ' ạ$1', $candidate) ?? $candidate;
            $changes[] = 'Thêm tiểu từ "ạ" cuối câu';
        }

        $final = trim($candidate) !== '' ? trim($candidate) : $original;

        return [
            'reply' => $final,
            'changes' => array_values(array_unique($changes)),
            'enabled' => true,
        ];
    }

    /**
     * SSOT rule catalog shared by both Admin Settings (?tab=settings) and Constants (?tab=constants → F7b).
     *
     * @return list<array{id: string, title: string, desc: string, badge: string}>
     */
    public static function describeRules(): array
    {
        return [
            [
                'id' => 'SOFT_OPENING',
                'title' => 'Đỡ lời trước khi trả lời',
                'desc' => 'Thay mở đầu cộc lốc/dịch máy ("Tôi có thể giới thiệu...", "Tôi gửi Bạn...") thành câu mở lời lịch sự đúng tầng xưng hô FE.',
                'badge' => 'F6 + F7b',
            ],
            [
                'id' => 'SOFT_REFUSAL',
                'title' => 'Từ chối mềm (Positive Framing)',
                'desc' => 'Chuyển "Tôi chưa có dữ liệu xác nhận..." thành lời xin lỗi nhẹ / cảm ơn đã quan tâm + chủ động đề xuất hỗ trợ tiếp.',
                'badge' => 'F6 + F7b',
            ],
            [
                'id' => 'HIDE_DOC_LEAK',
                'title' => 'Ẩn câu chữ lộ hệ thống',
                'desc' => 'Loại bỏ các cụm hành chính khô cứng như "trong tài liệu hiện có", "theo dữ liệu được cung cấp" và sửa viết hoa "Bạn" giữa câu.',
                'badge' => 'F7b · 0ms',
            ],
            [
                'id' => 'PROACTIVE_HANDOFF',
                'title' => 'Chủ động gánh việc cho khách',
                'desc' => 'Khi thiếu thông tin chi tiết, ưu tiên mời kết nối chuyên viên hỗ trợ thay vì đẩy khách tự gọi hotline cộc lốc.',
                'badge' => 'F6 Prompt',
            ],
            [
                'id' => 'ANTI_SYCOPHANCY',
                'title' => 'Ngoan thật — Cấm nịnh lố kiểu GPT',
                'desc' => 'Gọt sạch câu khen sáo rỗng ("Câu hỏi thật xuất sắc!", "Bạn thật thông minh!") và giữ nguyên 100% nguyên tắc 0% bịa đặt.',
                'badge' => 'F6 + F7b',
            ],
        ];
    }

    /**
     * Domain-agnostic static Before/After examples (0 tokens) for instant Admin preview.
     *
     * @return list<array{id: string, label: string, user: string, cold: string, warm: string, gpt_bad: string, tags: list<string>}>
     */
    public static function sampleComparisons(): array
    {
        return [
            [
                'id' => 'missing_info',
                'label' => 'Thiếu thông tin dịch vụ',
                'user' => 'Bên mình có triển khai gói giải pháp tự động không?',
                'cold' => 'Tôi chưa có thông tin chi tiết về dịch vụ này trong tài liệu hiện có nên không thể xác nhận điều kiện cụ thể. Bạn có thể liên hệ 0901 234 567 để được tư vấn.',
                'warm' => 'Cảm ơn bạn đã quan tâm! Rất tiếc hiện tôi chưa có bảng thông tin chi tiết cho hạng mục này để báo chính xác ngay cho bạn. Nếu tiện, bạn có thể để lại SĐT hoặc gọi 0901 234 567 để chuyên viên hỗ trợ trực tiếp và nhanh nhất.',
                'gpt_bad' => 'Ồ, câu hỏi cực kỳ sắc bén và bắt kịp xu hướng! Bạn thật có tầm nhìn tuyệt vời khi quan tâm đến giải pháp này!!',
                'tags' => ['Từ chối mềm', 'Ẩn "tài liệu hiện có"', 'Chủ động kết nối'],
            ],
            [
                'id' => 'popular_service',
                'label' => 'Hỏi dịch vụ ưa chuộng',
                'user' => 'Dịch vụ nào bên bạn được khách hàng ưa chuộng nhất?',
                'cold' => 'Tôi chưa có dữ liệu xác nhận dịch vụ nào được ưa chuộng nhất. Bên tôi cung cấp nhiều nhóm dịch vụ; Bạn đang quan tâm nhóm nào để tôi tư vấn?',
                'warm' => 'Rất tiếc hiện tôi chưa có số liệu xếp hạng cụ thể, vì mỗi khách hàng thường chọn gói theo mục tiêu riêng. Bạn đang ưu tiên nhu cầu nào để tôi gợi ý phương án sát nhất cho bạn?',
                'gpt_bad' => 'Thật là một câu hỏi thông minh! Mọi dịch vụ của chúng tôi đều xuất sắc hàng đầu và chắc chắn sẽ khiến bạn hài lòng tuyệt đối!',
                'tags' => ['Khử "chưa có dữ liệu xác nhận"', 'Chuẩn hóa chữ "bạn"', 'Đỡ lời tự nhiên'],
            ],
            [
                'id' => 'promo_intro',
                'label' => 'Hỏi ưu đãi & giới thiệu gói',
                'user' => 'Tư vấn giúp mình dịch vụ đang có ưu đãi',
                'cold' => 'Tôi có thể giới thiệu các ưu đãi được niêm yết theo từng dịch vụ; chương trình có thể thay đổi và cần xác nhận hiệu lực hiện tại. Bạn muốn xem gói nào?',
                'warm' => 'Tôi xin phép gửi bạn các chương trình ưu đãi đang áp dụng để bạn tham khảo nhanh (một số suất có giới hạn nên chuyên viên sẽ xác nhận lại hiệu lực khi đăng ký). Bạn đang quan tâm nhóm dịch vụ nào để tôi gửi bảng giá chi tiết?',
                'gpt_bad' => 'Tuyệt vời quá! Bạn chọn đúng thời điểm vàng rồi đó, ưu đãi lần này siêu hời không thể bỏ lỡ đâu nha!!',
                'tags' => ['Bỏ văn hợp đồng', 'Khử dịch máy "Tôi có thể giới thiệu"', 'Giữ 0% bịa đặt'],
            ],
        ];
    }

    private function resolveEnabled(array $ctx): bool
    {
        if (array_key_exists('tone_warmth_enabled', $ctx)) {
            return (bool) $ctx['tone_warmth_enabled'];
        }

        return $this->settings !== null
            ? $this->settings->isEnabled()
            : (bool) config('cloudflare.tone_warmth_enabled', true);
    }

    private function softenRoboticOpenings(string $text, string $register, string $mode): string
    {
        $botSelf = match ($register) {
            'formal_corp' => 'chúng tôi',
            'formal_peer' => 'tôi',
            'casual' => 'mình',
            default => 'em',
        };
        $userAddr = match ($register) {
            'formal_corp' => 'Quý khách',
            'formal_peer', 'casual' => 'bạn',
            default => 'anh/chị',
        };
        $sorryPrefix = match ($register) {
            'warm' => 'Dạ rất tiếc, hiện ',
            'casual' => 'Tiếc quá, hiện ',
            default => 'Rất tiếc, hiện ',
        };
        $thanksSorryPrefix = match ($register) {
            'warm' => "Dạ cảm ơn {$userAddr} đã quan tâm ạ! Rất tiếc hiện ",
            'formal_corp' => "Cảm ơn {$userAddr} đã quan tâm! Rất tiếc hiện ",
            'casual' => 'Cảm ơn bạn đã quan tâm nha! Tiếc là hiện ',
            default => 'Cảm ơn bạn đã quan tâm! Rất tiếc hiện ',
        };
        $politeSendPrefix = match ($register) {
            'warm' => 'Dạ em xin phép ',
            'formal_corp' => 'Chúng tôi xin phép ',
            'casual' => 'Mình xin phép ',
            default => 'Tôi xin phép ',
        };

        $replacements = [
            // "Tôi chưa có dữ liệu xác nhận..." -> soft refusal
            '/^(?:Tôi|Chúng\s+tôi|Em|Mình)\s+chưa\s+có\s+dữ\s+liệu\s+(?:xác\s+nhận|cụ\s+thể\s+để\s+xác\s+nhận)\b/ui' => $sorryPrefix.$botSelf.' chưa có số liệu cụ thể để xác nhận',
            // "Tôi chưa có thông tin chi tiết về..." -> thank + soft refusal
            '/^(?:Tôi|Chúng\s+tôi|Em|Mình)\s+chưa\s+có\s+thông\s+tin\s+(?:chi\s+tiết|cụ\s+thể)\s+(về|để)\b/ui' => $thanksSorryPrefix.$botSelf.' chưa có thông tin chi tiết $1',
            // "Tôi không có dữ liệu ..." -> soft refusal
            '/^(?:Tôi|Chúng\s+tôi|Em|Mình)\s+(?:không|chưa)\s+có\s+dữ\s+liệu\b/ui' => $sorryPrefix.$botSelf.' chưa có dữ liệu',
            // "Tôi chưa hiểu rõ tin nhắn / ý ..." -> polite clarification
            '/^(?:Tôi|Chúng\s+tôi|Em|Mình)\s+chưa\s+hiểu\s+rõ\b/ui' => $sorryPrefix.$botSelf.' chưa rõ hết',
            // Machine-translated "Tôi có thể giới thiệu..." -> "Tôi xin phép giới thiệu..."
            '/^(?:Tôi|Chúng\s+tôi|Em|Mình)\s+có\s+thể\s+(giới\s+thiệu|gửi|chia\s+sẻ|cung\s+cấp)\b/ui' => $politeSendPrefix.'$1',
        ];

        $result = $text;
        foreach ($replacements as $pattern => $replacement) {
            $updated = preg_replace($pattern, $replacement, $result, 1);
            if (is_string($updated) && $updated !== $result) {
                $result = $updated;
                break;
            }
        }

        // Soften cold "Tôi gửi Bạn..." / "Tôi gửi bạn..." at start of reply
        if ($result === $text && preg_match('/^(?:\*\*)?(?:Tôi|Chúng\s+tôi)\s+gửi\s+(?:Bạn|bạn|Quý\s+khách)\b/u', $result) === 1) {
            $prefix = $register === 'formal_corp'
                ? 'Chúng tôi xin gửi Quý khách'
                : ($mode === ToneWarmthSettingsService::MODE_GENTLE ? 'Rất vui được hỗ trợ bạn! Tôi xin gửi bạn' : 'Tôi xin gửi bạn');
            $result = (string) preg_replace('/^(\*\*)?(?:Tôi|Chúng\s+tôi)\s+gửi\s+(?:Bạn|bạn|Quý\s+khách)\b/u', '$1'.$prefix, $result, 1);
        }

        return $result;
    }

    private function capitalizeFirst(string $text): string
    {
        if ($text === '') {
            return $text;
        }

        return mb_strtoupper(mb_substr($text, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($text, 1, null, 'UTF-8');
    }
}
