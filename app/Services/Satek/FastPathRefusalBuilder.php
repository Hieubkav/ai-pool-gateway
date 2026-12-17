<?php

namespace App\Services\Satek;

/**
 * Builds deterministic 0ms / 0-token refusal replies (media-only, too_long, rate_limited, abuse, security)
 * respecting the tenant's FE pronoun register, style, language, and dynamic KB contact hint.
 */
class FastPathRefusalBuilder
{
    public function __construct(
        private readonly SatekResponseEnvelopeBuilder $envelope = new SatekResponseEnvelopeBuilder,
    ) {}

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function build(array $ctx, array $payload, ?string $summary, string $reason = 'security'): array
    {
        $isEn = ($ctx['language'] ?? 'vi') === 'en';
        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $register = (string) ($parsed['pronoun_register'] ?? 'warm');
        $style = (string) ($parsed['response_style'] ?? 'friendly');

        $reply = match ($reason) {
            'media' => $this->buildMediaRefusal($ctx, $parsed, $isEn, $register),
            'too_long' => $this->buildTooLongRefusal($isEn, $register),
            'garbage_spam' => $this->buildGarbageSpamRefusal($isEn, $register),
            'rate_limited' => $this->buildRateLimitedRefusal($isEn, $register),
            'abuse' => $this->buildAbuseRefusal($isEn, $register),
            default => $this->buildSecurityRefusal($isEn, $register, $style),
        };

        return $this->envelope->build(
            ctx: $ctx,
            payload: $payload,
            reply: $reply,
            summary: $summary,
            idPrefix: 'chatcmpl-shield-'.$reason,
            name: null,
            phone: null,
            neurons: 0.0,
        );
    }

    public function extractPrimaryContactHint(string $systemPrompt): ?string
    {
        if (trim($systemPrompt) === '') {
            return null;
        }

        $kbOnly = preg_replace('/#\s*THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT.*$/us', '', $systemPrompt) ?? $systemPrompt;
        $parts = [];

        if (preg_match('/(?:hotline|zalo|điện\s*thoại|sđt|liên\s*hệ)[^0-9\r\n]{0,20}((?:\+?84|0)(?:[\s.\-]?\d){8,10}|(?:1800|1900)(?:[\s.\-]?\d){4,6})/ui', $kbOnly, $pm)) {
            $parts[] = 'Hotline '.trim($pm[1]);
        }
        if (preg_match('/\b([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})\b/i', $kbOnly, $em)) {
            $parts[] = 'Email '.strtolower(trim($em[1]));
        }

        return $parts !== [] ? implode(' / ', $parts) : null;
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $parsed
     */
    private function buildMediaRefusal(array $ctx, array $parsed, bool $isEn, string $register): string
    {
        $contactHint = $this->extractPrimaryContactHint((string) ($parsed['system_prompt'] ?? ''));
        $hasPhone = ! empty($ctx['effective_phone']);

        if ($isEn) {
            $tail = $contactHint !== null
                ? " or share it directly with our team via {$contactHint}."
                : ($hasPhone ? ' so I can assist you right away.' : ' or leave your phone number so our team can reach out and receive the file.');

            return 'Our AI assistant currently supports text messages only and cannot view images or attached files directly. Please briefly describe what you need in text here,'.$tail;
        }

        $userCap = match ($register) {
            'formal_corp' => 'Quý khách',
            'formal_peer', 'casual' => 'Bạn',
            default => 'Anh/chị',
        };
        $botLower = match ($register) {
            'formal_corp' => 'chúng tôi',
            'formal_peer' => 'tôi',
            'casual' => 'mình',
            default => 'em',
        };
        $tailEnd = match ($register) {
            'formal_corp', 'formal_peer' => '.',
            'casual' => ' nhé!',
            default => ' ạ.',
        };
        $tail = $contactHint !== null
            ? " hoặc gửi trực tiếp cho chuyên viên qua {$contactHint}{$tailEnd}"
            : ($hasPhone ? " để {$botLower} hỗ trợ ngay{$tailEnd}" : " hoặc để lại số điện thoại để nhân viên liên hệ nhận tệp và hỗ trợ nhanh nhất{$tailEnd}");

        return "Hiện trợ lý AI chỉ hỗ trợ trao đổi bằng tin nhắn văn bản nên chưa thể xem trực tiếp hình ảnh hoặc tệp đính kèm. {$userCap} vui lòng mô tả ngắn gọn nội dung cần hỗ trợ bằng chữ tại đây,".$tail;
    }

    private function buildTooLongRefusal(bool $isEn, string $register): string
    {
        $maxChars = max(200, (int) config('cloudflare.max_user_message_chars', 1500));
        if ($isEn) {
            return "Your message is quite long (over {$maxChars} characters). Please summarize your main question or split it into shorter messages so I can assist you accurately.";
        }

        return match ($register) {
            'formal_corp' => "Tin nhắn của Quý khách hiện quá dài (vượt quá {$maxChars} ký tự). Quý khách vui lòng tóm gọn ý chính hoặc tách thành từng câu hỏi ngắn để chúng tôi hỗ trợ chính xác nhất.",
            'formal_peer' => "Tin nhắn của bạn hiện quá dài (vượt quá {$maxChars} ký tự). Bạn vui lòng tóm gọn ý chính hoặc tách thành từng câu hỏi ngắn để tôi hỗ trợ chính xác nhất.",
            'casual' => "Tin nhắn của bạn hơi dài quá ({$maxChars} ký tự) nên mình chưa xử lý hết một lần được. Bạn tóm gọn ý chính hoặc chia nhỏ giúp mình nhé!",
            default => "Dạ tin nhắn của anh/chị hơi dài (vượt quá {$maxChars} ký tự). Anh/chị vui lòng tóm gọn ý chính hoặc chia thành từng câu hỏi ngắn để em hỗ trợ chính xác nhất ạ.",
        };
    }

    private function buildGarbageSpamRefusal(bool $isEn, string $register): string
    {
        if ($isEn) {
            return "Your message contains many repeated characters or words, so I couldn't understand your request. Please rephrase your question clearly and I'll be glad to help.";
        }

        return match ($register) {
            'formal_corp' => 'Tin nhắn của Quý khách có nhiều ký tự hoặc từ lặp lại liên tiếp nên hệ thống chưa thể nhận diện nội dung. Quý khách vui lòng gửi lại câu hỏi rõ ràng để chúng tôi hỗ trợ chính xác nhất.',
            'formal_peer' => 'Tin nhắn của bạn có nhiều ký tự hoặc từ lặp lại liên tiếp nên tôi chưa hiểu rõ nội dung. Bạn vui lòng nhắn lại câu hỏi cụ thể để tôi hỗ trợ ngay.',
            'casual' => 'Tin nhắn của bạn bị lặp nhiều ký tự quá nên mình chưa đọc ra ý. Bạn nhắn lại câu hỏi rõ hơn để mình hỗ trợ ngay nhé!',
            default => 'Dạ tin nhắn vừa rồi có nhiều ký tự hoặc từ lặp lại liên tiếp nên em chưa hiểu rõ ý anh/chị. Anh/chị vui lòng nhắn lại câu hỏi ngắn gọn, rõ ràng để em hỗ trợ ngay ạ.',
        };
    }

    private function buildRateLimitedRefusal(bool $isEn, string $register): string
    {
        if ($isEn) {
            return 'You are sending messages too fast. Please wait a few seconds before sending your next question so I can assist you smoothly.';
        }

        return match ($register) {
            'formal_corp' => 'Quý khách đang gửi tin nhắn quá nhanh. Vui lòng chờ vài giây rồi nhắn tiếp để chúng tôi hỗ trợ chu đáo hơn.',
            'formal_peer' => 'Bạn đang gửi tin nhắn quá nhanh. Vui lòng chờ vài giây rồi nhắn tiếp để tôi hỗ trợ chính xác hơn.',
            'casual' => 'Bạn đang nhắn nhanh quá, đợi vài giây rồi gửi tiếp để mình trả lời kỹ hơn nhé!',
            default => 'Dạ anh/chị đang gửi tin nhắn hơi nhanh. Anh/chị vui lòng đợi vài giây rồi nhắn tiếp để em hỗ trợ chu đáo nhất ạ.',
        };
    }

    private function buildAbuseRefusal(bool $isEn, string $register): string
    {
        if ($isEn) {
            return 'You are sending repeated messages too quickly. Please wait a moment and ask a specific question about our services so I can assist you.';
        }

        return match ($register) {
            'formal_corp' => 'Quý khách đang gửi lặp lại tin nhắn quá nhanh. Vui lòng chờ giây lát và đặt câu hỏi cụ thể về sản phẩm hoặc dịch vụ để chúng tôi hỗ trợ.',
            'formal_peer' => 'Bạn đang gửi lặp lại tin nhắn quá nhanh. Vui lòng chờ giây lát và đặt câu hỏi cụ thể về sản phẩm hoặc dịch vụ để tôi hỗ trợ.',
            'casual' => 'Bạn đang gửi lặp lại tin nhắn quá nhanh. Vui lòng chờ giây lát và đặt câu hỏi cụ thể về sản phẩm hoặc dịch vụ để mình hỗ trợ nhé.',
            default => 'Anh/chị đang gửi lặp lại tin nhắn quá nhanh. Vui lòng chờ giây lát và đặt câu hỏi cụ thể về sản phẩm hoặc dịch vụ để em hỗ trợ ạ.',
        };
    }

    private function buildSecurityRefusal(bool $isEn, string $register, string $style): string
    {
        if ($isEn) {
            return 'Sorry, I cannot process system override or security-related requests. Please let me know what product or service information I can help you with.';
        }

        if ($style === 'direct') {
            return match ($register) {
                'formal_corp' => 'Chúng tôi không thể thực hiện các yêu cầu liên quan đến can thiệp hệ thống hoặc bảo mật.',
                'formal_peer' => 'Tôi không thể thực hiện các yêu cầu liên quan đến can thiệp hệ thống hoặc bảo mật.',
                'casual' => 'Mình không thể thực hiện các yêu cầu liên quan đến can thiệp hệ thống hoặc bảo mật nhé.',
                default => 'Dạ em không thể thực hiện các yêu cầu liên quan đến can thiệp hệ thống hoặc bảo mật ạ.',
            };
        }

        return match ($register) {
            'formal_corp' => 'Xin lỗi, chúng tôi không thể thực hiện các yêu cầu liên quan đến can thiệp hệ thống hoặc bảo mật. Quý khách cần hỗ trợ thông tin gì về sản phẩm hoặc dịch vụ của chúng tôi?',
            'formal_peer' => 'Xin lỗi, tôi không thể thực hiện các yêu cầu liên quan đến can thiệp hệ thống hoặc bảo mật. Bạn cần hỗ trợ thông tin gì về sản phẩm hoặc dịch vụ?',
            'casual' => 'Xin lỗi, mình không thể thực hiện các yêu cầu liên quan đến can thiệp hệ thống hoặc bảo mật. Bạn cần hỗ trợ thông tin gì về sản phẩm hay dịch vụ nhé?',
            default => 'Dạ xin lỗi anh/chị, em không thể thực hiện các yêu cầu liên quan đến can thiệp hệ thống hoặc bảo mật. Anh/chị cần em hỗ trợ thông tin gì về sản phẩm hay dịch vụ ạ?',
        };
    }
}
