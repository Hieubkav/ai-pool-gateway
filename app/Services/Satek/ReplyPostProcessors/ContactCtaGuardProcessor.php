<?php

namespace App\Services\Satek\ReplyPostProcessors;

/**
 * Deterministic CTA & cliffhanger hygiene:
 * - Strips phone/email ask CTAs when the customer's phone is already known
 * - Strips redundant "Họ tên" asks from CTAs when the customer's name is already known
 * - Strips hollow trailing cliffhanger bait ("Bạn có muốn biết chi tiết không?")
 */
class ContactCtaGuardProcessor implements ReplyPostProcessorInterface
{
    public function process(string $reply, array $ctx): string
    {
        $candidate = $reply;

        if (! empty($ctx['effective_phone'])) {
            $candidate = $this->stripContactAskCta($candidate);
        } elseif (! empty($ctx['effective_name'])) {
            $candidate = $this->stripRedundantNameAskFromCta($candidate);
        }

        return $this->stripCliffhangerBait($candidate);
    }

    /**
     * Strip trailing contact-request CTA sentences/paragraphs (VI & EN) while preserving the main answer.
     */
    public function stripContactAskCta(string $reply): string
    {
        $original = trim($reply);
        if ($original === '') {
            return $original;
        }

        $candidate = $original;

        // 1. Strip whole trailing paragraph(s) if they are pure contact-ask CTAs
        $paragraphs = preg_split('/\R{2,}/u', $candidate) ?: [$candidate];
        while (count($paragraphs) > 1) {
            $last = trim($paragraphs[count($paragraphs) - 1]);
            if ($last !== '' && $this->isContactAskCtaBlock($last)) {
                array_pop($paragraphs);
                continue;
            }
            break;
        }
        $candidate = trim(implode("\n\n", $paragraphs));

        // 2. Strip trailing line inside the last paragraph if separated by single newline
        $lines = preg_split('/\R/u', $candidate) ?: [$candidate];
        while (count($lines) > 1) {
            $lastLine = trim($lines[count($lines) - 1]);
            if ($lastLine !== '' && $this->isContactAskCtaBlock($lastLine)) {
                array_pop($lines);
                continue;
            }
            break;
        }
        $candidate = trim(implode("\n", $lines));

        // 3. Strip trailing inline CTA sentence
        $inlinePatterns = [
            '/\s+(?:[*_`]+)?(?:Vui\s+lòng|Bạn\s+vui\s+lòng|Anh\/chị\s+vui\s+lòng|Quý\s+khách\s+vui\s+lòng|Xin\s+vui\s+lòng|Hãy|Mời\s+bạn)\s+(?:để\s+lại|cung\s+cấp|gửi(?:\s+lại)?|nhắn(?:\s+giúp)?|cho\s+(?:mình|chúng\s+tôi|em)\s+xin)\b[^\r\n]*?(?:sđt|số\s+điện\s+thoại|điện\s+thoại|email|zalo|thông\s+tin\s+liên\s+hệ|họ\s*(?:và\s*)?tên|tên\s*\+)[^\r\n]*$/ui',
            '/\s+(?:[*_`]+)?(?:Please|Kindly)\s+(?:share|provide|leave|send|give)\b[^\r\n]*?(?:phone(?:\s+number)?|email|contact(?:\s+info|\s+details)?|full\s+name)[^\r\n]*$/ui',
        ];

        foreach ($inlinePatterns as $pattern) {
            $stripped = preg_replace($pattern, '', $candidate);
            if (is_string($stripped) && trim($stripped) !== '') {
                $candidate = trim($stripped);
            }
        }

        // 4. Strip mid-paragraph contact-ask clauses/sentences (skip VNNIC domain legal requirements)
        if (! preg_match('/(?:CCCD|CMND|giấy\s+tờ|hồ\s+sơ|quy\s+định|VNNIC)/ui', $candidate)) {
            $midPatterns = [
                '/\s*(?:,|;)?\s*hoặc\s+(?:để\s+lại|cung\s+cấp|gửi)\b[^.!?\r\n]{0,80}(?:sđt|số\s+điện\s+thoại|điện\s+thoại)[^.!?\r\n]{0,80}/ui',
                '/\s*(?:Vui\s+lòng|Bạn\s+vui\s+lòng|Quý\s+khách\s+vui\s+lòng|Hãy)\s+(?:để\s+lại|cung\s+cấp|gửi(?:\s+lại)?)\b[^.!?\r\n]{0,80}(?:sđt|số\s+điện\s+thoại|điện\s+thoại)[^.!?\r\n]{0,80}[.!]?/ui',
            ];
            foreach ($midPatterns as $midPattern) {
                $stripped = preg_replace($midPattern, '', $candidate);
                if (is_string($stripped) && $stripped !== $candidate && trim($stripped) !== '') {
                    $candidate = trim(preg_replace('/[ \t]{2,}/u', ' ', $stripped) ?? $stripped);
                }
            }
        }

        if (mb_strlen($candidate, 'UTF-8') < 10) {
            return $original;
        }

        return $candidate;
    }

    /**
     * Strip redundant "Họ tên" requests from CTAs when the customer's name is already known
     * while preserving genuine SĐT/Email asks (and VNNIC domain-filing legal requirements).
     */
    public function stripRedundantNameAskFromCta(string $reply): string
    {
        $original = trim($reply);
        if ($original === '' || preg_match('/(?:CCCD|CMND|bản\s+khai|chủ\s+thể|VNNIC|hồ\s+sơ\s+đăng\s+ký)/ui', $original)) {
            return $original;
        }

        $candidate = preg_replace(
            '/\b(?:họ\s*(?:và\s*)?tên|tên(?:\s+khách\s+hàng)?)\s*(?:\+|và|,|hoặc|\/)\s*(?=(?:sđt|số\s+điện\s+thoại|điện\s+thoại|email))/ui',
            '',
            $original
        ) ?? $original;

        $candidate = preg_replace(
            '/(?:\*\*|__)?\b(?:Họ\s*(?:và\s*)?tên)\s*(?:\+|và|,)\s*(SĐT|Số\s+điện\s+thoại)(?:\*\*|__)?/ui',
            '$1',
            $candidate
        ) ?? $candidate;

        $candidate = preg_replace(
            '/\b(?:full\s+name\s*(?:and|,|\+|&)\s*(?:phone(?:\s+number)?|email)|your\s+name\s+and\s+(?:phone(?:\s+number)?|email))\b/ui',
            'phone number or email',
            $candidate
        ) ?? $candidate;

        $candidate = preg_replace('/[ \t]{2,}/u', ' ', $candidate) ?? $candidate;
        $candidate = preg_replace('/\*\*(\s*)\*\*/u', '', $candidate) ?? $candidate;

        return trim($candidate) !== '' ? trim($candidate) : $original;
    }

    /**
     * Strip pure trailing cliffhanger/bait questions ("Quý khách quan tâm muốn biết chi tiết?")
     * when the reply already contains substantive information.
     */
    public function stripCliffhangerBait(string $reply): string
    {
        $original = trim($reply);
        if (mb_strlen($original, 'UTF-8') < 40) {
            return $original;
        }

        $patterns = [
            '/\s*(?:Quý\s+khách|Anh\/chị|Anh\s+chị|Bạn)\s+(?:có\s+)?(?:đang\s+)?(?:quan\s+tâm(?:\s+và)?\s+)?(?:muốn|cần)\s+(?:biết|xem|tìm\s+hiểu|nghe)\s+(?:thêm\s+)?(?:chi\s+tiết|thông\s+tin(?:\s+chi\s+tiết)?)(?:\s+(?:hơn|không|ko|ạ|nhé|nha))*\s*\?\s*$/ui',
            '/\s*(?:Would\s+you\s+like|Do\s+you\s+want)\s+(?:to\s+)?(?:know|see|learn)\s+(?:more\s+)?details?\s*\?\s*$/ui',
        ];

        $candidate = $original;
        foreach ($patterns as $pattern) {
            $stripped = preg_replace($pattern, '', $candidate);
            if (is_string($stripped) && mb_strlen(trim($stripped), 'UTF-8') >= 25) {
                $candidate = trim($stripped);
            }
        }

        return $candidate;
    }

    public function isContactAskCtaBlock(string $block): bool
    {
        $plain = trim(preg_replace('/[*_`~]+/u', '', $block) ?? $block);
        if ($plain === '' || mb_strlen($plain, 'UTF-8') > 360) {
            return false;
        }

        $hasViTrigger = (bool) preg_match('/^(?:[-*•]\s*)?(?:Vui\s+lòng|Bạn\s+vui\s+lòng|Anh\/chị\s+vui\s+lòng|Quý\s+khách\s+vui\s+lòng|Xin\s+vui\s+lòng|Hãy|Mời\s+bạn|Để\s+nhận\s+báo\s+giá|Để\s+biết\s+[^\r\n]{0,40},\s*vui\s+lòng|Nếu\s+(?:bạn\s+|anh\/chị\s+)?cần\s+báo\s+giá)/ui', $plain)
            || (bool) preg_match('/(?:để\s+lại|cung\s+cấp|gửi(?:\s+lại)?|nhắn(?:\s+giúp(?:\s+em|\s+mình)?)?|cho\s+(?:mình|chúng\s+tôi|em)\s+xin)\s+(?:thông\s+tin|họ\s*(?:và\s*)?tên|tên|sđt|số\s+điện\s+thoại)/ui', $plain);

        $hasViContact = (bool) preg_match('/(?:sđt|số\s+điện\s+thoại|điện\s+thoại|email|zalo|thông\s+tin\s+liên\s+hệ|họ\s*(?:và\s*)?tên|tên\s*\+)/ui', $plain);

        if ($hasViTrigger && $hasViContact) {
            return true;
        }

        $hasEnTrigger = (bool) preg_match('/^(?:[-*•]\s*)?(?:Please|Kindly|Feel\s+free\s+to|To\s+receive\s+a\s+(?:detailed\s+)?quot)/ui', $plain)
            || (bool) preg_match('/(?:share|provide|leave|send)\s+(?:your\s+)?(?:full\s+name|name|phone|contact)/ui', $plain);

        $hasEnContact = (bool) preg_match('/(?:phone(?:\s+number)?|email|contact(?:\s+info|\s+details)?|full\s+name)/ui', $plain);

        return $hasEnTrigger && $hasEnContact;
    }
}
