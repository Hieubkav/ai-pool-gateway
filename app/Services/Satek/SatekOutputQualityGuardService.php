<?php

namespace App\Services\Satek;

use App\Services\Nlp\VietnameseTextHelper;

/**
 * Deterministic Output Quality Audit & Self-Healing Gate (0ms on clean replies, 100% multi-tenant):
 * Catches 4 high-impact UX defects that slip past factual hallucination checks when small models (20B) get lazy:
 *  1. `deflection_question`: Answering a product/service/price question by bouncing a question back ("Bạn đang quan tâm dịch vụ nào? Ví dụ: ...").
 *  2. `teasing_cliffhanger`: Listing vague teasers ("nhiều gói ưu đãi...") and telling the user to ask again instead of answering.
 *  3. `false_abstention`: Claiming "chưa có thông tin / chưa công bố" even though the selected KB/Q&A actually contains the query's rare terms/phrases.
 *  4. `missed_requested_url`: User explicitly asked for a link/URL, the selected KB has a matching `https://` URL, yet the reply omitted all URLs.
 */
class SatekOutputQualityGuardService
{
    public function __construct(
        private readonly VietnameseTextHelper $text,
    ) {}

    /**
     * Audit a candidate Satek JSON response body for output quality defects.
     *
     * @param  array<string, mixed>  $responseBody
     * @param  array<string, mixed>  $ctx
     * @param  string  $selectedSystemPrompt  The exact compressed system prompt (KB + Q&A) sent to the LLM
     * @return array{ok: bool, defects: list<string>, directive: string}
     */
    public function auditResponseBody(array $responseBody, array $ctx, string $selectedSystemPrompt): array
    {
        $pass = ['ok' => true, 'defects' => [], 'directive' => ''];

        if (! config('cloudflare.output_quality_guard_enabled', true)) {
            return $pass;
        }

        if (! empty($ctx['is_prompt_injection']) || ! empty($ctx['is_hard_security_attack'])) {
            return $pass;
        }

        $rawContent = $responseBody['choices'][0]['message']['content'] ?? null;
        if (! is_string($rawContent) || trim($rawContent) === '') {
            return $pass;
        }

        $reply = $this->extractReplyText($rawContent);
        if ($reply === '' || mb_strlen($reply, 'UTF-8') < 25) {
            return $pass;
        }

        $query = trim((string) ($ctx['normalized_user_message'] ?? $ctx['latest_user_message'] ?? ''));
        if ($query === '' || mb_strlen($query, 'UTF-8') < 6) {
            return $pass;
        }

        // Skip pure greetings, thank-yous, or pure lead updates
        if (preg_match('/^\s*(?:xin\s+ch[aà]o|ch[aà]o(?:\s+\S+){0,2}|hello|hi|hey|c[aả]m\s+[oơ]n|thanks?|ok(?:e|ey)?)\s*[!?.]*\s*$/ui', $query) === 1) {
            return $pass;
        }

        $defects = [];
        $instructions = [];

        // 1. Deflection Question ("Bạn đang quan tâm đến dịch vụ nào? Ví dụ: ... Hãy cho tôi biết thêm chi tiết...")
        if ($this->isDeflectionReply($query, $reply)) {
            $defects[] = 'deflection_question';
            $instructions[] = 'LỖI HỎI NGƯỢC / LẮP LỬNG: Câu trả lời trước mở đầu bằng câu hỏi ngược hoặc chỉ liệt kê qua loa kiểu "Ví dụ: ..." rồi bắt khách hỏi thêm! BẮT BUỘC VIẾT LẠI: Trả lời THẲNG, ĐẦY ĐỦ và RÕ RÀNG danh mục sản phẩm/dịch vụ/thông số/giá/link có thật trong <knowledge_base> và <qna_list> bằng gạch đầu dòng `- ` gọn gàng (có câu mở lời & kết phù hợp phong cách); TUYỆT ĐỐI KHÔNG mở đầu bằng câu hỏi ngược và KHÔNG bắt khách hỏi thêm để biết thông tin cơ bản.';
        }

        // 2. Teasing / Cliffhanger ("có nhiều gói / nhiều ưu đãi ... hãy cho biết thêm để tư vấn") without concrete facts
        if (! in_array('deflection_question', $defects, true) && $this->isTeasingCliffhanger($query, $reply)) {
            $defects[] = 'teasing_cliffhanger';
            $instructions[] = 'LỖI TRẢ LỜI LẮP LỬNG (CLIFFHANGER): Câu trả lời trước nói chung chung rồi hẹn khách hỏi tiếp thay vì đưa thông tin cụ thể đã có trong tài liệu! Hãy viết lại ngay: trình bày trực tiếp, đầy đủ tên gói/dịch vụ, mức giá, quyền lợi hoặc link có sẵn trong <knowledge_base>/<qna_list> ngay trong lượt này.';
        }

        // 3. False Abstention: Model says "chưa công bố / chưa có thông tin" even though selected KB/Q&A literally contains the query's rare topic phrase
        $kbEvidence = $this->findFalseAbstentionEvidence($query, $reply, $selectedSystemPrompt);
        if ($kbEvidence !== null) {
            $defects[] = 'false_abstention';
            $instructions[] = 'LỖI BỎ SÓT DỮ LIỆU CÓ SẴN (FALSE ABSTENTION): Bạn vừa trả lời "chưa có thông tin / chưa công bố", NHƯNG tài liệu <knowledge_base>/<qna_list> ĐÃ CÓ SẴN thông tin liên quan trực tiếp đến cụm "'.$kbEvidence.'"! Hãy đọc kỹ lại từng dòng trong <knowledge_base> và <qna_list> rồi trả lời CHÍNH XÁC con số, điều kiện hoặc chính sách có thật trong tài liệu (tuyệt đối không bịa thêm ngoài tài liệu).';
        }

        // 4. Missed Requested URL: User explicitly asked for a link, selected KB has a real https:// URL, yet reply omitted every URL
        if ($this->missedRequestedUrl($query, $reply, $selectedSystemPrompt)) {
            $defects[] = 'missed_requested_url';
            $instructions[] = 'LỖI THIẾU ĐƯỜNG DẪN KHÁCH YÊU CẦU: Khách đã hỏi rõ đường dẫn/link tham khảo và trong <knowledge_base>/<qna_list> ĐÃ CÓ SẴN URL `https://...` hợp lệ, nhưng câu trả lời trước lại bỏ sót link! Hãy viết lại câu trả lời kèm chính xác đường dẫn `https://...` nguyên văn từ tài liệu.';
        }

        // 5. Fake Image Promise on Text-Only Channel: Model falsely claims it sent/attached an image below
        if (config('cloudflare.text_only_media_guard', true) && $this->hasFakeImagePromise($reply)) {
            $defects[] = 'fake_image_promise';
            $instructions[] = 'LỖI HỨA ẢNH ẢO (KÊNH CHAT CHỈ HỖ TRỢ VĂN BẢN): Câu trả lời trước nói đã gửi/đính kèm ảnh bên dưới, NHƯNG kênh chat chỉ hỗ trợ văn bản! Hãy viết lại: xóa mọi câu hứa gửi ảnh, thông báo ngắn gọn là kênh chat không gửi được ảnh, và trả lời đầy đủ tất cả các ý bằng chữ còn lại của khách.';
        }

        // 6. Truncated / Abruptly Cut-Off Reply (finish_reason=length or dangling comma/colon/dash)
        $finishReason = (string) ($responseBody['choices'][0]['finish_reason'] ?? '');
        if ($this->isTruncatedReply($reply, $finishReason)) {
            $defects[] = 'truncated_reply';
            $instructions[] = 'LỖI CÂU TRẢ LỜI BỊ CẮT CỤT GIỮA CHỪNG: Câu trả lời trước bị ngắt ngang (kết thúc bằng dấu phẩy/hai chấm/gạch ngang hoặc chạm giới hạn token). Hãy viết lại trọn vẹn, súc tích và kết thúc đầy đủ câu có dấu chấm/hỏi hoàn chỉnh.';
        }

        if ($defects === []) {
            return $pass;
        }

        return [
            'ok' => false,
            'defects' => $defects,
            'directive' => "KIỂM DUYỆT CHẤT LƯỢNG ĐẦU RA (BẮT BUỘC SỬA NGAY — GIỮ ĐÚNG ĐỊNH DẠNG JSON):\n- ".implode("\n- ", $instructions),
        ];
    }

    private function extractReplyText(string $rawContent): string
    {
        $trimmed = trim($rawContent);
        if (str_starts_with($trimmed, '{')) {
            $decoded = json_decode($trimmed, true);
            if (is_array($decoded) && is_string($decoded['reply'] ?? null)) {
                return trim($decoded['reply']);
            }
        }

        return $trimmed;
    }

    /**
     * Detect when the model dodges an informational/catalog question by opening with a bounce-back question
     * or giving a lazy "Ví dụ: a, b, c... Hãy cho tôi biết thêm..." without structured facts.
     */
    private function isDeflectionReply(string $query, string $reply): bool
    {
        // Only applies when user is asking for info/catalog/pricing/options (not giving a vague 1-word message)
        $isInfoOrCatalogAsk = (bool) preg_match(
            '/(?:bán\s+(?:những\s+)?gì|cung\s+cấp\s+(?:những\s+)?(?:dịch\s+vụ|sản\s+phẩm|gì)|có\s+(?:những\s+)?(?:dịch\s+vụ|sản\s+phẩm|gói|món|khóa|phòng)\s+(?:nào|gì)|danh\s+mục|giá\s+(?:bao\s+nhiêu|sao|thế\s+nào)|bảng\s+giá|những\s+gì|what\s+services|what\s+do\s+you\s+(?:sell|offer))/ui',
            $query
        );
        if (! $isInfoOrCatalogAsk) {
            return false;
        }

        // If reply already has >= 2 structured markdown bullets, it's NOT a deflection
        if (preg_match_all('/^\s*(?:[-•*]|\d+\.)\s+\S/um', $reply) >= 2) {
            return false;
        }

        // Deflection Pattern A: Opens directly with a bounce-back question ("Bạn đang quan tâm đến dịch vụ nào? ...")
        $opensWithBounceQuestion = (bool) preg_match(
            '/^\s*(?:(?:Dạ\s+)?(?:Chào|Xin\s+chào|Kính\s+chào)[^.!?\r\n]{0,35}[.!,]\s*)?(?:Bạn|Anh\/chị|Anh\s+chị|Quý\s+khách)\s+(?:đang\s+)?(?:quan\s+tâm|cần|muốn\s+(?:tìm\s+hiểu|biết|hỏi|tư\s+vấn))[^?\r\n]{0,75}\?/ui',
            $reply
        );
        if ($opensWithBounceQuestion) {
            return true;
        }

        // Deflection Pattern B: Lazy "Ví dụ: A, B, C..." + "cho tôi biết thêm chi tiết để tư vấn" with no bullets & no prices/URLs
        $hasLazyExampleDodge = (bool) preg_match('/ví\s+dụ\s*:/ui', $reply)
            && (bool) preg_match('/(?:cho\s+(?:tôi|em|mình|chúng\s+tôi)\s+biết\s+thêm|quan\s+tâm\s+(?:đến\s+)?(?:dịch\s+vụ|sản\s+phẩm|gói)\s+nào)/ui', $reply)
            && ! str_contains($reply, 'http://')
            && ! str_contains($reply, 'https://');

        return $hasLazyExampleDodge;
    }

    /**
     * Detect teasing cliffhanger replies that withhold concrete info and tell the user to ask again.
     */
    private function isTeasingCliffhanger(string $query, string $reply): bool
    {
        if (mb_strlen($reply, 'UTF-8') > 260) {
            return false;
        }

        // Replies that already provide concrete numbers (prices, %, durations) or URLs are substantive, not teasers
        if (preg_match('/(?:\d+[.,]\d{3}|\d+\s*(?:%|triệu|tr\b|k\b|ngày|tháng|năm|gb\b)|https?:\/\/)/ui', $reply) === 1) {
            return false;
        }

        // Never flag honest out-of-catalog refusals as cliffhangers
        if (preg_match('/(?:chưa\s+(?:có|hỗ\s+trợ|cung\s+cấp|công\s+bố)|không\s+(?:có|hỗ\s+trợ|cung\s+cấp|áp\s+dụng)|chưa\s+niêm\s+yết)/ui', $reply) === 1) {
            return false;
        }

        return (bool) preg_match(
            '/(?:nếu\s+(?:bạn|anh\/chị|quý\s+khách)\s+muốn\s+biết\s+(?:thêm|chi\s+tiết)|hãy\s+(?:cho|nhắn)\s+(?:tôi|em|mình|chúng\s+tôi)\s+biết\s+thêm\s+(?:chi\s+tiết|nhu\s+cầu)|bạn\s+muốn\s+tìm\s+hiểu\s+chi\s+tiết\s+về\s+(?:gói|dịch\s+vụ)\s+nào\s*\?)/ui',
            $reply
        ) && preg_match_all('/^\s*(?:[-•*]|\d+\.)\s+\S/um', $reply) < 2;
    }

    /**
     * Check whether the model falsely claimed "no information / not publicly disclosed" even though
     * the selected `<knowledge_base>` / `<qna_list>` literally contains a specific compound phrase from the query.
     */
    private function findFalseAbstentionEvidence(string $query, string $reply, string $selectedSystemPrompt): ?string
    {
        $looksLikeAbstention = (bool) preg_match(
            '/(?:chưa\s+(?:có\s+thông\s+tin|(?:được\s+)?công\s+bố|có\s+dữ\s+liệu)|không\s+(?:có\s+thông\s+tin|(?:được\s+)?công\s+bố|công\s+khai)|not\s+publicly\s+(?:listed|posted|disclosed)|do(?:es)?\s+not\s+(?:have|contain)\s+(?:a\s+)?(?:detailed|public|specific))/ui',
            $reply
        );
        if (! $looksLikeAbstention) {
            return null;
        }

        // Extract ONLY `<knowledge_base>` and `<qna_list>` text (ignore system rules/instructions)
        $kbAndQna = '';
        if (preg_match('/<knowledge_base>.*?<\/knowledge_base>/su', $selectedSystemPrompt, $km)) {
            $kbAndQna .= "\n".$km[0];
        }
        if (preg_match('/<qna_list>.*?<\/qna_list>/su', $selectedSystemPrompt, $qm)) {
            $kbAndQna .= "\n".$qm[0];
        }
        if (trim($kbAndQna) === '') {
            return null;
        }

        $normKb = ' '.$this->text->normalizeForSearch($kbAndQna).' ';
        $tokens = $this->text->tokenize($query, true);
        $genericBigrams = [
            'chinh sach', 'dich vu', 'san pham', 'thong tin', 'chi tiet', 'bao nhieu',
            'cho dich', 'ap dung', 'trong bao', 'nhieu ngay', 'gia bao', 'cong ty',
            'what is', 'for your', 'do you', 'how much',
        ];

        // Check query bigrams + expanded multi-word bilingual synonym phrases
        $candidatePhrases = $this->text->bigrams($tokens);
        foreach (array_keys($this->text->buildWeightedTerms($query)) as $wTerm) {
            if (str_contains($wTerm, ' ') && ! in_array($wTerm, $candidatePhrases, true)) {
                $candidatePhrases[] = $wTerm;
            }
        }

        foreach ($candidatePhrases as $phrase) {
            if (in_array($phrase, $genericBigrams, true) || strlen($phrase) < 6) {
                continue;
            }
            if (str_contains($normKb, ' '.$phrase.' ')) {
                return $phrase;
            }
        }

        // Also check distinctive technical/policy single tokens (e.g. "uptime", "sla", "ssl", "vat")
        $distinctiveNoise = [
            'dich', 'vu', 'san', 'pham', 'gia', 'goi', 'thong', 'tin', 'chi', 'tiet',
            'chinh', 'sach', 'quy', 'dinh', 'bao', 'nhieu', 'ngay', 'thang', 'nam',
            'vps', 'hosting', 'web', 'website', 'email', 'domain', 'ten', 'mien',
            'policy', 'service', 'price', 'plan', 'package',
        ];
        foreach ($tokens as $tok) {
            if (strlen($tok) < 4 || in_array($tok, $distinctiveNoise, true) || ctype_digit($tok)) {
                continue;
            }
            if (preg_match('/\b'.preg_quote($tok, '/').'\b/', $normKb) === 1) {
                // Only trigger if the KB line containing $tok also contains a concrete figure/commitment (number, %, or "miễn phí")
                if (preg_match('/[^\r\n]{0,80}\b'.preg_quote($tok, '/').'\b[^\r\n]{0,80}(?:\d+\s*(?:%|ngày|tháng|năm|giờ|phút)|miễn\s+phí|free)/ui', $kbAndQna) === 1) {
                    return $tok;
                }
            }
        }

        return null;
    }

    /**
     * Detect when user explicitly asked for a link/URL, the selected KB/Q&A contains a `https://` URL,
     * yet the model omitted all URLs in its reply.
     */
    private function missedRequestedUrl(string $query, string $reply, string $selectedSystemPrompt): bool
    {
        $asksForUrl = preg_match('/\b(?:link|url|đường\s+dẫn|liên\s+kết|trang\s+(?:nào|web)|website\s+nào)\b/ui', $query) === 1;
        if (! $asksForUrl) {
            return false;
        }

        // Reply already provides a URL or relative path link
        if (preg_match('/https?:\/\/\S+|\/[a-z0-9\-]{3,}/i', $reply) === 1) {
            return false;
        }

        // Check if selected KB/Q&A actually has at least one official https:// URL
        $kbAndQna = '';
        if (preg_match('/<knowledge_base>.*?<\/knowledge_base>/su', $selectedSystemPrompt, $km)) {
            $kbAndQna .= "\n".$km[0];
        }
        if (preg_match('/<qna_list>.*?<\/qna_list>/su', $selectedSystemPrompt, $qm)) {
            $kbAndQna .= "\n".$qm[0];
        }

        return preg_match('/https?:\/\/[^\s)\]>,"\'`]+/i', $kbAndQna) === 1;
    }

    /**
     * Detect false claims that the bot sent/attached/displayed an image on a text-only chatbox.
     */
    private function hasFakeImagePromise(string $reply): bool
    {
        return preg_match(
            '/(?:(?:đã|xin)\s+(?:gửi|đính\s+kèm|kèm\s+theo)\s+(?:hình\s+ảnh|ảnh|hình\s+minh\s+họa)(?:\s+(?:bên\s+dưới|ở\s+dưới|sau\s+đây))?|xem\s+(?:hình\s+ảnh|ảnh\s+minh\s+họa)\s+(?:bên\s+dưới|ở\s+dưới)|dưới\s+đây\s+là\s+(?:hình\s+ảnh|ảnh\s+minh\s+họa)|!\[[^\]]*\]\([^\)]+\)|(?:here\s+is|see)\s+the\s+image\s+below|i\s+have\s+(?:attached|sent)\s+(?:the\s+|an?\s+)?image)/ui',
            $reply
        ) === 1;
    }

    /**
     * Detect abruptly cut-off / truncated model outputs (`finish_reason === 'length'` or dangling trailing punctuation).
     */
    private function isTruncatedReply(string $reply, string $finishReason): bool
    {
        if (strtolower(trim($finishReason)) === 'length') {
            return true;
        }

        $trimmed = rtrim($reply);
        if ($trimmed === '') {
            return false;
        }

        if (preg_match('/[,;:\-–—]\s*$/u', $trimmed) === 1) {
            return true;
        }

        if (substr_count($trimmed, '**') % 2 === 1 && mb_strlen($trimmed, 'UTF-8') < 180) {
            return true;
        }

        return false;
    }
}
