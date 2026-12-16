<?php

namespace App\Services\Satek\ReplyPostProcessors;

/**
 * Deterministic Style & Pronoun Register Post-Guard (E5, E6, E7):
 * - Formal register hygiene ("Tôi / Bạn" & "Chúng tôi / Quý khách"): strips "Dạ", "bên em",
 *   casual "mình / bên mình", and trailing "ạ / nhé / nha".
 * - Direct style ("Ngắn gọn, trực diện"): strips greeting preambles & social/sales filler closings,
 *   and condenses verbose Q&A direct answers cleanly without losing core facts.
 * - Consultative style ("Tư vấn chuyên sâu"): ensures comparative/advisory answers end with
 *   a genuine diagnostic question rather than a premature contact-ask wall.
 */
class StyleAndRegisterProcessor implements ReplyPostProcessorInterface
{
    public function __construct(
        private readonly ContactCtaGuardProcessor $ctaGuard,
    ) {}

    public function process(string $reply, array $ctx): string
    {
        if (($ctx['language'] ?? 'vi') === 'en') {
            return $reply;
        }

        $parsed = is_array($ctx['parsed'] ?? null) ? $ctx['parsed'] : [];
        $register = (string) ($parsed['pronoun_register'] ?? 'warm');
        $style = (string) ($parsed['response_style'] ?? 'friendly');
        $candidate = trim($reply);

        if ($candidate === '') {
            return $candidate;
        }

        // 1. Formal register hygiene (Tôi/Bạn & Chúng tôi/Quý khách never use "Dạ", "bên em", "mình", or trailing "ạ/nhé/nha")
        if (in_array($register, ['formal_peer', 'formal_corp'], true)) {
            $botReplacement = $register === 'formal_corp' ? 'chúng tôi' : 'tôi';
            $botReplacementCap = $register === 'formal_corp' ? 'Chúng tôi' : 'Tôi';

            $strippedDa = preg_replace('/^Dạ[,\s]+/ui', '', $candidate);
            if (is_string($strippedDa) && trim($strippedDa) !== '') {
                $firstChar = mb_substr($strippedDa, 0, 1, 'UTF-8');
                $candidate = mb_strtoupper($firstChar, 'UTF-8').mb_substr($strippedDa, 1, null, 'UTF-8');
            }

            $candidate = (string) preg_replace('/\bbên\s+(?:em|mình)\b/ui', 'chúng tôi', $candidate);
            $candidate = (string) preg_replace('/\b(?:em|mình)\s+(xin|sẽ|đã|có\s+thể|hỗ\s+trợ|gửi|tư\s+vấn|ghi\s+nhận|không\s+thể|rất|luôn|cũng|vẫn|đang|muốn|sẵn\s+lòng|sẵn\s+sàng)\b/ui', $botReplacement.' $1', $candidate);
            $candidate = (string) preg_replace('/(^|[.!?]\s+)Mình\s+(xin|sẽ|đã|có\s+thể|hỗ\s+trợ|gửi|tư\s+vấn|ghi\s+nhận|không\s+thể|rất|luôn|cũng|vẫn|đang|muốn|sẵn\s+lòng|sẵn\s+sàng)\b/u', '$1'.$botReplacementCap.' $2', $candidate);
            $candidate = (string) preg_replace('/\b(cho|với|liên\s+hệ|nhắn|gửi|báo|hỏi)\s+(?:em|mình)\b/ui', '$1 '.$botReplacement, $candidate);
            if ($register === 'formal_peer') {
                $candidate = (string) preg_replace('/\b(Nếu|Khi)\s+(?:anh\/chị|anh\s+chị|anh|chị)\s+(muốn|cần|có|đang|quan\s+tâm)\b/ui', '$1 bạn $2', $candidate);
                $candidate = (string) preg_replace('/(?<=,\s)(?:anh\/chị|anh\s+chị|anh|chị)\s+(cứ|có\s+thể|vui\s+lòng|hãy|muốn|cần)\b/ui', 'bạn $1', $candidate);
            }
            $candidate = (string) preg_replace('/\s+(?:nhé\s+ạ|ạ|nhé|nha)([.!?\s]*)$/um', '$1', $candidate);
        }

        // 2. Direct style (Ngắn gọn, trực diện): strip greeting preambles & trailing social/sales filler questions
        if ($style === 'direct' && mb_strlen($candidate, 'UTF-8') >= 75) {
            $directGreetingLead = preg_replace(
                '/^(?:\*{0,2}(?:Chào|Xin\s+chào|Kính\s+chào)\s+[^.!?\r\n]{1,30}[.!?,]\*{0,2}\s*(?:Cảm\s+ơn\s+[^.!?\r\n]{1,40}[.!?]\s*)?)/ui',
                '',
                $candidate
            );
            if (is_string($directGreetingLead) && mb_strlen(trim($directGreetingLead), 'UTF-8') >= 45) {
                $candidate = trim($directGreetingLead);
            }

            $directClosingPatterns = [
                '/\R*(?:Bạn|Anh\/chị|Anh\s+chị|Quý\s+khách)\s+(?:có\s+)?(?:muốn|cần)\s+(?:nhận\s+báo\s+giá|xem\s+mẫu|tư\s+vấn\s+thêm|hỗ\s+trợ\s+thêm|tìm\s+hiểu\s+thêm|biết\s+thêm|đăng\s+ký)[^?\r\n]{0,80}\?\s*$/ui',
                '/\R*Nếu\s+(?:bạn|anh\/chị|quý\s+khách)\s+(?:cần|muốn)\s+(?:hỗ\s+trợ\s+thêm|tư\s+vấn\s+thêm|thay\s+đổi|biết\s+thêm)[^.!?\r\n]{0,90}[.!?]\s*$/ui',
                '/\R*(?:Cần\s+hỗ\s+trợ\s+thêm|Nếu\s+cần\s+thêm\s+thông\s+tin)[^.!?\r\n]{0,60}[.!?]\s*$/ui',
            ];
            foreach ($directClosingPatterns as $pattern) {
                $trimmedClose = preg_replace($pattern, '', $candidate);
                if (is_string($trimmedClose) && mb_strlen(trim($trimmedClose), 'UTF-8') >= 45) {
                    $candidate = trim($trimmedClose);
                }
            }
        }

        // 3. Consultative style (E7): on comparative/advisory queries where the reply ends with a bare contact-ask
        //    and NO diagnostic question, pivot the closing into a concise register-accurate diagnostic question.
        if ($style === 'consultative' && ! str_contains($candidate, '?') && mb_strlen($candidate, 'UTF-8') >= 90) {
            $latestUser = trim((string) ($ctx['latest_user_message'] ?? ''));
            $isAdvisoryCompare = (bool) preg_match('/(?:nên\s+chọn|chọn\s+gói\s+nào|phù\s+hợp\s+gói\s+nào|gói\s+nào\s+phù\s+hợp|khác\s+nhau|so\s+sánh|phù\s+hợp|gợi\s+ý|tư\s+vấn)/ui', $latestUser);
            $isNotRefusal = ! preg_match('/(?:chưa\s+có\s+thông\s+tin|chưa\s+niêm\s+yết|không\s+hỗ\s+trợ|rất\s+tiếc)/ui', $candidate);

            if ($isAdvisoryCompare && $isNotRefusal) {
                $base = $this->ctaGuard->stripContactAskCta($candidate);
                if (mb_strlen($base, 'UTF-8') >= 60) {
                    $diagQuestion = $this->buildConsultativeDiagnosticQuestion($register);
                    $candidate = rtrim($base)."\n".$diagQuestion;
                }
            }
        }

        // 4. Friendly style ("Thân thiện, nhiệt tình"): NEVER allow cold, headless/tailless bare bullet dumps.
        //    Ensure a warm conversational opener before leading bullets and a friendly helpful closing after trailing bullets.
        if ($style === 'friendly' && mb_strlen($candidate, 'UTF-8') >= 55) {
            $isSecurityOrError = (bool) preg_match('/(?:bỏ\s+qua\s+quy\s+tắc|không\s+thể\s+tiết\s+lộ|không\s+thể\s+hỗ\s+trợ\s+yêu\s+cầu\s+này|hiện\s+trợ\s+lý\s+ai\s+chưa\s+trả\s+lời)/ui', $candidate);
            if (! $isSecurityOrError) {
                $nonEmptyLines = array_values(array_filter(
                    array_map('trim', preg_split('/\R/u', $candidate) ?: [$candidate]),
                    static fn (string $l): bool => $l !== ''
                ));
                $firstLine = $nonEmptyLines[0] ?? '';
                $lastLine = $nonEmptyLines !== [] ? $nonEmptyLines[count($nonEmptyLines) - 1] : '';

                // Headless cold bullet dump ("- **...**: ...") -> add warm register-accurate opener
                $startsColdBullet = (bool) preg_match('/^(?:[-•*]|\d+\.)\s+/u', $firstLine);
                if ($startsColdBullet) {
                    $opener = $this->buildFriendlyOpener($register);
                    $candidate = $opener."\n".$candidate;
                }

                // Tailless bare bullet ending -> add warm helpful invitation matching register
                $endsColdBullet = (bool) preg_match('/^(?:[-•*]|\d+\.)\s+/u', $lastLine);
                $hasWarmClosing = (bool) preg_match('/(?:cần\s+(?:tôi|em|mình|chúng\s+tôi)\s+(?:tư\s+vấn|hỗ\s+trợ|giải\s+thích)|cứ\s+(?:nhắn|cho\s+(?:tôi|em|mình)|hỏi)|rất\s+vui\s+được|vui\s+lòng\s+(?:cho|nhắn|liên\s+hệ)|\?\s*$)/ui', $lastLine);
                if ($endsColdBullet && ! $hasWarmClosing) {
                    $closer = $this->buildFriendlyCloser($register);
                    $candidate = rtrim($candidate)."\n\n".$closer;
                }
            }
        }

        return trim($candidate) !== '' ? trim($candidate) : trim($reply);
    }

    /**
     * Condense long raw Q&A answers when running under `direct` style (E6):
     * strips trailing secondary `Lưu ý:` / CTA paragraphs while preserving the primary factual answer.
     * Returns null if even the core paragraph exceeds $maxChars so FastRouter can fall back to System-1 LLM.
     */
    public function condenseDirectQnaAnswer(string $answer, int $maxChars = 420): ?string
    {
        $trimmed = trim($answer);
        if (mb_strlen($trimmed, 'UTF-8') <= $maxChars) {
            return $trimmed;
        }

        $paragraphs = array_values(array_filter(
            array_map('trim', preg_split('/\R{2,}/u', $trimmed) ?: [$trimmed]),
            static fn (string $p): bool => $p !== ''
        ));

        // Drop trailing secondary "Lưu ý:" or contact-ask paragraphs first
        while (count($paragraphs) > 1) {
            $last = $paragraphs[count($paragraphs) - 1];
            $isSecondaryNote = (bool) preg_match('/^(?:\*{0,2}Lưu\s+ý\s*:|Để\s+nhận\s+báo\s+giá|Nếu\s+(?:bạn|anh\/chị|quý\s+khách)\s+(?:cần|muốn|có\s+mẫu))/ui', $last);
            if ($isSecondaryNote || $this->ctaGuard->isContactAskCtaBlock($last)) {
                array_pop($paragraphs);
                continue;
            }
            break;
        }

        $condensed = trim(implode("\n\n", $paragraphs));
        if ($condensed !== '' && mb_strlen($condensed, 'UTF-8') <= $maxChars) {
            return $condensed;
        }

        // Only keep the first paragraph alone if it is a complete standalone answer (never a heading ending in ':')
        $first = $paragraphs[0] ?? '';
        if ($first !== ''
            && ! str_ends_with(rtrim($first), ':')
            && mb_strlen($first, 'UTF-8') >= 100
            && mb_strlen($first, 'UTF-8') <= $maxChars) {
            return $first;
        }

        return null;
    }

    private function buildConsultativeDiagnosticQuestion(string $register): string
    {
        return match ($register) {
            'formal_corp' => 'Quý khách dự kiến quy mô sử dụng và thời gian vận hành ban đầu khoảng bao lâu để chúng tôi gợi ý phương án tối ưu nhất?',
            'formal_peer' => 'Bạn dự kiến quy mô sử dụng và thời gian vận hành ban đầu khoảng bao lâu để tôi tư vấn phương án tối ưu nhất?',
            'casual' => 'Bạn dự kiến quy mô sử dụng và thời gian chạy ban đầu khoảng bao lâu để mình gợi ý gói tối ưu nhất nhé?',
            default => 'Anh/chị dự kiến quy mô sử dụng và thời gian vận hành ban đầu khoảng bao lâu để em tư vấn gói tối ưu nhất ạ?',
        };
    }

    private function buildFriendlyOpener(string $register): string
    {
        return match ($register) {
            'formal_corp' => 'Kính chào Quý khách, rất hân hạnh được hỗ trợ Quý khách! Dưới đây là thông tin chi tiết để Quý khách tham khảo:',
            'formal_peer' => 'Chào bạn, rất vui được hỗ trợ bạn! Dưới đây là thông tin chi tiết để bạn tham khảo:',
            'casual' => 'Chào bạn nha, mình gửi bạn thông tin chi tiết để tham khảo nhé:',
            default => 'Dạ chào anh/chị, em xin gửi thông tin chi tiết để anh/chị tham khảo ạ:',
        };
    }

    private function buildFriendlyCloser(string $register): string
    {
        return match ($register) {
            'formal_corp' => 'Nếu Quý khách cần tìm hiểu kỹ hơn hoặc cần hỗ trợ thêm thông tin nào, xin vui lòng cho chúng tôi biết.',
            'formal_peer' => 'Bạn cần tôi giải thích kỹ hơn hoặc hỗ trợ thêm thông tin nào cứ cho tôi biết!',
            'casual' => 'Bạn cần mình tư vấn kỹ hơn hay hỗ trợ thêm điểm nào cứ nhắn mình nhé!',
            default => 'Anh/chị cần em tư vấn kỹ hơn hoặc hỗ trợ thêm điểm nào cứ nhắn em nhé ạ!',
        };
    }
}
