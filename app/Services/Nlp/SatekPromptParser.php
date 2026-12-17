<?php

namespace App\Services\Nlp;

class SatekPromptParser
{
    /**
     * Parse OpenAI messages (including Satek ChatGPTService XML/Markdown system context) into structured state.
     *
     * @param  array<int, mixed>  $messages
     * @return array{
     *     role: string,
     *     dialogue_tone: string,
     *     bot_pronoun: string,
     *     user_pronoun: string,
     *     fallback_mode: string,
     *     fallback_raw: string,
     *     instructions: string,
     *     compact_instructions: string,
     *     known_name: ?string,
     *     known_phone: ?string,
     *     previous_summary: ?string,
     *     qna_items: list<array{question: string, answer: string}>,
     *     knowledge_chunks: list<array{source: string, title: string, content: string}>,
     *     is_satek_structured: bool,
     *     latest_user_message: string,
     *     last_assistant_message: string,
     *     history_user_messages: list<string>,
     *     system_prompt: string
     * }
     */
    public function parse(array $messages, string $defaultKnowledge = ''): array
    {
        $systemParts = [];
        $userMessages = [];
        $lastAssistantMessage = '';
        $pendingAssistant = '';

        foreach ($messages as $message) {
            if (! is_array($message)) {
                continue;
            }

            $role = strtolower(trim((string) ($message['role'] ?? 'user')));
            $text = $this->flattenContent($message['content'] ?? '');
            if ($text === '') {
                continue;
            }

            if ($role === 'system' || $role === 'developer') {
                $systemParts[] = $text;
            } elseif ($role === 'assistant') {
                $pendingAssistant = $this->unwrapAssistantReplyText($text);
            } elseif ($role === 'user') {
                $userMessages[] = $text;
                $lastAssistantMessage = $pendingAssistant;
            }
        }

        $systemPrompt = implode("\n\n", $systemParts);
        $isStructured = str_contains($systemPrompt, '<qna_list>')
            || str_contains($systemPrompt, '<knowledge_base>')
            || str_contains($systemPrompt, '# VAI TRÒ');

        $botRole = $this->matchLineValue($systemPrompt, 'Bạn là')
            ?: $this->matchLineValue($systemPrompt, 'Vai trò')
            ?: $this->matchUncolonizedRole($systemPrompt)
            ?: 'Trợ lý AI';
        $dialogueTone = $this->matchLineValue($systemPrompt, 'Cách xưng hô với khách hàng')
            ?: $this->matchBulletValue($systemPrompt, 'Cách xưng hô')
            ?: $this->matchLineValue($systemPrompt, 'Cách xưng hô')
            ?: $this->matchLineValue($systemPrompt, 'Xưng hô')
            ?: $this->extractCustomDialogueTone($systemPrompt)
            ?: 'Em/ Anh-Chị (Thân mật, CSKH)';
        [$botPronoun, $userPronoun] = $this->resolvePronouns($dialogueTone);
        $pronounRegister = $this->resolvePronounRegister($botPronoun, $userPronoun);

        $styleRaw = $this->matchLineValue($systemPrompt, 'Phong cách trả lời')
            ?: $this->matchBulletValue($systemPrompt, 'Phong cách phản hồi')
            ?: $this->matchLineValue($systemPrompt, 'Phong cách phản hồi')
            ?: $this->matchBulletValue($systemPrompt, 'Phong cách trả lời')
            ?: '';
        $responseStyle = $this->detectResponseStyle($styleRaw);

        $lengthRaw = $this->matchLineValue($systemPrompt, 'Độ dài phản hồi mong muốn')
            ?: $this->matchBulletValue($systemPrompt, 'Định dạng độ dài')
            ?: $this->matchLineValue($systemPrompt, 'Định dạng độ dài')
            ?: '';
        $responseLength = $this->detectResponseLength($lengthRaw);

        $fallbackRaw = $this->extractSection($systemPrompt, 'HÀNH VI KHI KHÔNG TÌM THẤY DỮ LIỆU');
        $fallbackMode = $this->detectFallbackMode($fallbackRaw);

        $instructions = $this->matchBulletValue($systemPrompt, 'Hướng dẫn cụ thể')
            ?: $this->matchLineValue($systemPrompt, 'Hướng dẫn cụ thể');
        $compactInstructions = $this->extractCompactInstructions($systemPrompt, $instructions);
        $knownSection = $this->extractSection($systemPrompt, 'THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT');
        $knownName = $this->matchBulletValue($knownSection, 'Tên khách hàng') ?: null;
        $knownPhone = $this->matchBulletValue($knownSection, 'Số điện thoại') ?: null;
        $prevSummary = $this->extractSection($systemPrompt, 'TÓM TẮT CUỘC TRÒ CHUYỆN TRƯỚC ĐÓ') ?: null;

        $qnaItems = $this->parseQnaList($systemPrompt);
        $knowledgeChunks = $this->parseKnowledgeBase($systemPrompt);

        if ($knowledgeChunks === [] && ! $isStructured && trim($systemPrompt) !== '') {
            $knowledgeChunks = $this->chunkPlainText($systemPrompt, 'System Prompt', 550);
        }

        if ($knowledgeChunks === [] && trim($defaultKnowledge) !== '') {
            $knowledgeChunks = $this->chunkPlainText($defaultKnowledge, 'Kiến thức mặc định', 550);
        }

        $latestUserMessage = $userMessages === [] ? '' : $userMessages[count($userMessages) - 1];

        return [
            'role' => rtrim($botRole, '.'),
            'dialogue_tone' => $dialogueTone,
            'bot_pronoun' => $botPronoun,
            'user_pronoun' => $userPronoun,
            'pronoun_register' => $pronounRegister,
            'response_style' => $responseStyle,
            'response_length' => $responseLength,
            'fallback_mode' => $fallbackMode,
            'fallback_raw' => $fallbackRaw,
            'instructions' => $instructions,
            'compact_instructions' => $compactInstructions,
            'known_name' => $knownName,
            'known_phone' => $knownPhone,
            'previous_summary' => $prevSummary,
            'qna_items' => $qnaItems,
            'knowledge_chunks' => $knowledgeChunks,
            'is_satek_structured' => $isStructured,
            'latest_user_message' => $latestUserMessage,
            'last_assistant_message' => $lastAssistantMessage,
            'history_user_messages' => $userMessages,
            'system_prompt' => $systemPrompt,
        ];
    }

    private function unwrapAssistantReplyText(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '' || ! str_starts_with($trimmed, '{')) {
            return $trimmed;
        }

        $decoded = json_decode($trimmed, true);
        if (is_array($decoded) && is_string($decoded['reply'] ?? null) && trim($decoded['reply']) !== '') {
            return trim($decoded['reply']);
        }

        return $trimmed;
    }

    public function flattenContent(mixed $content): string
    {
        if (is_string($content)) {
            return trim($content);
        }

        if (! is_array($content)) {
            return '';
        }

        $parts = [];
        foreach ($content as $item) {
            if (is_string($item) && trim($item) !== '') {
                $parts[] = trim($item);

                continue;
            }
            if (! is_array($item)) {
                continue;
            }
            $type = strtolower((string) ($item['type'] ?? ''));
            if ($type === 'text' && is_string($item['text'] ?? null) && trim($item['text']) !== '') {
                $parts[] = trim($item['text']);
            } elseif ($type === 'image_url') {
                $parts[] = '[Khách hàng đính kèm 1 hình ảnh]';
            }
        }

        return trim(implode("\n", $parts));
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    private function parseQnaList(string $systemPrompt): array
    {
        if (! preg_match('/<qna_list>(.*?)<\/qna_list>/su', $systemPrompt, $match)) {
            return [];
        }

        $block = trim($match[1]);
        if ($block === '') {
            return [];
        }

        $entries = preg_split('/\R(?=-\s*Q\s*:)/u', $block) ?: [];
        $items = [];

        foreach ($entries as $entry) {
            $entry = trim($entry);
            if ($entry === '') {
                continue;
            }
            if (preg_match('/^-\s*Q\s*:\s*(.+?)\R\s*A\s*:\s*(.+)$/su', $entry, $qa)) {
                $q = trim($qa[1]);
                $a = trim($qa[2]);
                if ($q !== '' && $a !== '') {
                    $items[] = ['question' => $q, 'answer' => $a];
                }
            }
        }

        return $items;
    }

    /**
     * @return list<array{source: string, title: string, content: string}>
     */
    private function parseKnowledgeBase(string $systemPrompt): array
    {
        if (! preg_match('/<knowledge_base>(.*?)<\/knowledge_base>/su', $systemPrompt, $match)) {
            return [];
        }

        $kbBlock = trim($match[1]);
        if ($kbBlock === '') {
            return [];
        }

        $chunks = [];
        if (preg_match_all('/<file\s+name="([^"]*)">(.*?)<\/file>/su', $kbBlock, $fileMatches, PREG_SET_ORDER)) {
            foreach ($fileMatches as $fileMatch) {
                $sourceName = html_entity_decode(trim($fileMatch[1]), ENT_QUOTES, 'UTF-8') ?: 'Tài liệu';
                $fileContent = trim($fileMatch[2]);
                if ($fileContent === '') {
                    continue;
                }
                foreach ($this->chunkPlainText($fileContent, $sourceName, 2400) as $chunk) {
                    $chunks[] = $chunk;
                }
            }

            return $chunks;
        }

        return $this->chunkPlainText($kbBlock, 'Kho kiến thức', 2400);
    }

    /**
     * @return list<array{source: string, title: string, content: string}>
     */
    private function chunkPlainText(string $text, string $source, int $maxChunkLen): array
    {
        $lines = preg_split('/\R/u', trim($text)) ?: [];
        $chunks = [];
        $currentTitle = $source;
        $currentMajorSection = '';
        $buffer = [];

        $flush = function () use (&$chunks, &$buffer, &$currentTitle, $source, $maxChunkLen): void {
            $body = trim(implode("\n", $buffer));
            $buffer = [];
            if ($body === '') {
                return;
            }

            if (mb_strlen($body) <= $maxChunkLen) {
                $chunks[] = [
                    'source' => $source,
                    'title' => $currentTitle,
                    'content' => $body,
                ];

                return;
            }

            $paragraphs = preg_split('/\R{2,}/u', $body) ?: [$body];
            $sub = '';
            foreach ($paragraphs as $para) {
                $para = trim($para);
                if ($para === '') {
                    continue;
                }
                if ($sub !== '' && mb_strlen($sub."\n\n".$para) > $maxChunkLen) {
                    $chunks[] = [
                        'source' => $source,
                        'title' => $currentTitle,
                        'content' => $sub,
                    ];
                    $sub = $para;
                } else {
                    $sub = $sub === '' ? $para : $sub."\n\n".$para;
                }
            }
            if ($sub !== '') {
                $chunks[] = [
                    'source' => $source,
                    'title' => $currentTitle,
                    'content' => $sub,
                ];
            }
        };

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (preg_match('/^#{1,4}\s+(.+)$/u', $trimmed, $h)) {
                $flush();
                $currentTitle = trim($h[1]);
                $currentMajorSection = $currentTitle;

                continue;
            }
            if (preg_match('/^\[([^\]]{3,120})\]$/u', $trimmed, $bracket)) {
                $heading = trim($bracket[1]);
                $isNumberedSection = (bool) preg_match('/^\d+\./u', $heading);
                $bufferedLen = mb_strlen(implode("\n", $buffer), 'UTF-8');

                // Keep short embedded callout blocks (e.g. [QUY ĐỊNH...], [LƯU Ý...]) inside their parent numbered section
                // so subsequent numbered items (1. Gói Web0... 4. Gói Web3...) are never orphaned from their section heading.
                if (! $isNumberedSection && $currentMajorSection !== '' && $bufferedLen < 900) {
                    $buffer[] = $line;

                    continue;
                }

                $flush();
                if ($isNumberedSection) {
                    $currentMajorSection = $heading;
                    $currentTitle = $heading;
                } elseif ($currentMajorSection !== '' && ! str_contains($heading, $currentMajorSection)) {
                    $currentTitle = $currentMajorSection.' › '.$heading;
                } else {
                    $currentTitle = $heading;
                }
                $buffer[] = $line;

                continue;
            }
            if (preg_match('/^(?:[IVX]+\.|PHẦN\s+\d+[:.]?)\s+(.{3,100})$/u', $trimmed, $roman)) {
                $flush();
                $currentTitle = trim($roman[1]);
                $currentMajorSection = $currentTitle;
                $buffer[] = $line;

                continue;
            }
            $buffer[] = $line;
        }

        $flush();

        if (count($chunks) > 1 && $chunks[0]['title'] === $source && preg_match('/^\s*Bạn là\b/ui', $chunks[0]['content'])) {
            array_shift($chunks);
        }

        return $this->absorbHeaderOnlyLeadChunk($chunks, $source);
    }

    /**
     * Collapse hollow file-banner lead chunks (title + decorative "====" border + optional URL lines,
     * with no substantive body/pricing) so they never steal RAG slot #1 from real content chunks,
     * while preserving any file-level service URLs on the real section chunks.
     *
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     * @return list<array{source: string, title: string, content: string}>
     */
    private function absorbHeaderOnlyLeadChunk(array $chunks, string $source): array
    {
        if (count($chunks) <= 1 || ($chunks[0]['title'] ?? '') !== $source) {
            return $chunks;
        }

        $leadContent = trim((string) ($chunks[0]['content'] ?? ''));
        if ($leadContent === '' || mb_strlen($leadContent, 'UTF-8') > 360) {
            return $chunks;
        }

        // Never drop a lead chunk that already carries concrete pricing, bullet lists, or multi-sentence facts
        if (preg_match('/\d+[.,]\d{3}|\d+\s*(?:đ|vnđ|vnd|k\b|triệu|tr\b|%|usd|\$)/ui', $leadContent) === 1) {
            return $chunks;
        }

        $rawLines = preg_split('/\R/u', $leadContent) ?: [];
        $metaUrlLines = [];
        $bodyLines = [];

        foreach ($rawLines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || preg_match('/^[=\-*_~#─━·•]{3,}$/u', $line) === 1) {
                continue;
            }
            if (preg_match('/^[-*•]\s+|\A\d+[.)]\s+/u', $line) === 1) {
                return $chunks;
            }
            if (
                preg_match('/https?:\/\/\S+/i', $line) === 1
                || preg_match('/^(?:trang|link|url|website|nguồn|source|page|cập\s+nhật|updated)\b[^:\n]{0,40}:\s*\S+/ui', $line) === 1
            ) {
                $metaUrlLines[] = $line;
                continue;
            }
            $bodyLines[] = $line;
        }

        // Hollow banner stub = at most 1 title heading line (<= 140 chars) and zero substantive body paragraphs
        if (count($bodyLines) > 1) {
            return $chunks;
        }
        if (count($bodyLines) === 1 && mb_strlen($bodyLines[0], 'UTF-8') > 140) {
            return $chunks;
        }

        array_shift($chunks);

        if ($metaUrlLines !== []) {
            $metaBlock = trim(implode("\n", $metaUrlLines));
            if ($metaBlock !== '' && mb_strlen($metaBlock, 'UTF-8') <= 240) {
                foreach ($chunks as $idx => $chunk) {
                    $existing = (string) ($chunk['content'] ?? '');
                    $missingLines = [];
                    foreach ($metaUrlLines as $ml) {
                        if (! str_contains($existing, $ml)) {
                            $missingLines[] = $ml;
                        }
                    }
                    if ($missingLines !== []) {
                        $chunks[$idx]['content'] = rtrim($existing)."\n".implode("\n", $missingLines);
                    }
                }
            }
        }

        return $chunks;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolvePronouns(string $dialogueTone): array
    {
        $withoutParen = trim((string) preg_replace('/\([^)]*\)/u', '', $dialogueTone));
        $lower = mb_strtolower($withoutParen, 'UTF-8');

        if (str_contains($lower, 'bạn - mình') || str_contains($lower, 'ban - minh')) {
            return ['mình', 'bạn'];
        }
        if (str_contains($lower, 'mình') && str_contains($lower, 'bạn')) {
            return ['mình', 'bạn'];
        }
        if (str_contains($lower, 'chúng tôi') && (str_contains($lower, 'quý khách') || str_contains($lower, 'khách hàng'))) {
            return ['chúng tôi', 'quý khách'];
        }
        if (str_contains($lower, 'tôi') && str_contains($lower, 'bạn')) {
            return ['tôi', 'bạn'];
        }
        if (str_contains($lower, 'em') && (str_contains($lower, 'anh') || str_contains($lower, 'chị') || str_contains($lower, 'quý khách'))) {
            return ['em', str_contains($lower, 'quý khách') ? 'quý khách' : 'anh/chị'];
        }

        // Split by slash first ("Tôi/ Bạn", "Em/ Anh-Chị"), otherwise hyphen ("Tôi - Bạn")
        if (preg_match('/^([^\/]+)\/\s*(.+)$/u', $withoutParen, $sm)) {
            $first = mb_strtolower(trim($sm[1]), 'UTF-8');
            $second = mb_strtolower(trim($sm[2]), 'UTF-8');
            if ($second === 'anh-chị' || $second === 'anh - chị') {
                $second = 'anh/chị';
            }

            return [$first !== '' ? $first : 'em', $second !== '' ? $second : 'anh/chị'];
        }

        if (preg_match('/^([^-\/]+)\s*-\s*(.+)$/u', $withoutParen, $m)) {
            $first = mb_strtolower(trim($m[1]), 'UTF-8');
            $second = mb_strtolower(trim($m[2]), 'UTF-8');

            return [$first !== '' ? $first : 'em', $second !== '' ? $second : 'anh/chị'];
        }

        return ['em', 'anh/chị'];
    }

    private function resolvePronounRegister(string $botPronoun, string $userPronoun): string
    {
        if (str_contains($botPronoun, 'chúng tôi') || str_contains($userPronoun, 'quý khách')) {
            return 'formal_corp';
        }
        if ($botPronoun === 'tôi') {
            return 'formal_peer';
        }
        if ($botPronoun === 'mình') {
            return 'casual';
        }

        return 'warm';
    }

    private function detectResponseStyle(string $raw): string
    {
        $low = mb_strtolower(trim($raw), 'UTF-8');
        if ($low === '') {
            return 'friendly';
        }

        if (str_contains($low, 'trực diện') || str_contains($low, 'đi thẳng') || str_contains($low, 'ngắn gọn') || str_contains($low, 'direct') || str_contains($low, 'problem-solving')) {
            return 'direct';
        }
        if (str_contains($low, 'chuyên sâu') || str_contains($low, 'kỹ thuật') || str_contains($low, 'consultative') || str_contains($low, 'technical')) {
            return 'consultative';
        }
        if (str_contains($low, 'chuyên nghiệp') || str_contains($low, 'súc tích') || str_contains($low, 'professional') || str_contains($low, 'accurate')) {
            return 'professional';
        }

        return 'friendly';
    }

    private function detectResponseLength(string $raw): string
    {
        $low = mb_strtolower(trim($raw), 'UTF-8');
        if ($low === '') {
            return '4';
        }

        if (preg_match('/(?:1\s*-\s*2|ngắn|\bshort\b)/ui', $low)) {
            return '2';
        }
        if (preg_match('/(?:5\s*-\s*6|chi\s+tiết|\bdetailed\b)/ui', $low)) {
            return '6';
        }

        return '4';
    }

    private function matchLineValue(string $text, string $label): string
    {
        $quoted = preg_quote($label, '/');
        if (preg_match('/^\s*'.$quoted.'\s*:\s*(.+)$/mu', $text, $m)) {
            return trim($m[1]);
        }

        return '';
    }

    private function matchBulletValue(string $text, string $label): string
    {
        $quoted = preg_quote($label, '/');
        if (preg_match('/^\s*-\s*'.$quoted.'\s*:\s*(.+)$/mu', $text, $m)) {
            return trim($m[1]);
        }

        return '';
    }

    private function extractSection(string $text, string $heading): string
    {
        $quoted = preg_quote($heading, '/');
        if (preg_match('/#\s*'.$quoted.'\R(.*?)(?=\R#\s|\z)/su', $text, $m)) {
            return trim($m[1]);
        }

        return '';
    }

    private function matchUncolonizedRole(string $text): string
    {
        if (preg_match('/^\s*(?:Bạn là|Tôi là|Em là|You are)\s+([^\r\n]{3,160})/imu', $text, $m)) {
            $clean = trim(preg_replace('/\s*\(https?:\/\/[^)]+\)/u', '', $m[1]) ?? $m[1]);
            $sentence = preg_split('/\.\s+/u', $clean, 2)[0] ?? $clean;

            return trim(mb_substr($sentence, 0, 90), " \t\n\r\0\x0B.");
        }

        return '';
    }

    private function extractCustomDialogueTone(string $text): string
    {
        $bot = '';
        $user = '';
        if (preg_match('/Xưng(?:\s+hô)?\s*(?:là\s*)?(?:"([^"]{1,20})"|([\p{L}\/]{1,15}))/ui', $text, $m)) {
            $bot = trim($m[1] !== '' ? $m[1] : ($m[2] ?? ''));
        }
        if (preg_match('/gọi\s*(?:khách(?:\s+hàng)?\s*)?(?:là\s*)?(?:"([^"]{1,20})"|([\p{L}\/]{1,15}))/ui', $text, $m)) {
            $user = trim($m[1] !== '' ? $m[1] : ($m[2] ?? ''));
        }

        if ($bot !== '' && $user !== '') {
            return "{$bot} - {$user}";
        }

        return '';
    }

    private function extractCompactInstructions(string $systemPrompt, string $explicitInstructions): string
    {
        $trimmedExplicit = trim($explicitInstructions);
        if ($trimmedExplicit !== '') {
            return mb_substr($trimmedExplicit, 0, 260);
        }

        $beforeKb = preg_split('/<(?:qna_list|knowledge_base)>|#\s*KHO KIẾN THỨC/ui', $systemPrompt, 2)[0] ?? $systemPrompt;
        $lines = preg_split('/\R/u', trim($beforeKb)) ?: [];
        $kept = [];

        foreach ($lines as $line) {
            $t = trim($line);
            if ($t === '' || str_starts_with($t, '#')) {
                continue;
            }
            if (preg_match('/^(?:Bạn là|Vai trò|Cách xưng hô|Xưng hô|Phong cách phản hồi|Định dạng độ dài|Định dạng trình bày)\s*:/ui', $t)) {
                continue;
            }
            $kept[] = ltrim($t, "-•* \t");
            if (mb_strlen(implode(' ', $kept)) >= 240) {
                break;
            }
        }

        return mb_substr(trim(implode(' ', $kept)), 0, 260);
    }

    private function detectFallbackMode(string $fallbackRaw): string
    {
        $lower = mb_strtolower($fallbackRaw, 'UTF-8');
        if (str_contains($lower, 'nhân viên')) {
            return 'staff';
        }
        if (str_contains($lower, 'câu hỏi thường gặp') || str_contains($lower, 'q&a')) {
            return 'qa';
        }
        if (str_contains($lower, 'xin thêm thông tin')) {
            return 'info';
        }

        return 'default';
    }
}
