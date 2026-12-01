<?php

namespace App\Services\LocalAi;

class LocalRagEngine
{
    public function __construct(
        private readonly VietnameseTextHelper $text,
        private readonly SatekPromptParser $parser,
        private readonly LeadAndSummaryExtractor $lead,
    ) {}

    /**
     * Generate a local Pure-PHP response tailored for both Satek CRM schema and plain OpenAI chat.
     *
     * @param  array<int, mixed>  $messages
     * @return array{
     *     reply: string,
     *     name: ?string,
     *     phone: ?string,
     *     summary: ?string,
     *     topic: string,
     *     retrieved_context: string,
     *     confidence: float,
     *     parsed: array<string, mixed>
     * }
     */
    public function generate(array $messages, string $defaultKnowledge = ''): array
    {
        $parsed = $this->parser->parse($messages, $defaultKnowledge);
        $query = trim($parsed['latest_user_message']);
        $extractedPhone = $this->lead->extractPhone($query);
        $extractedName = $this->lead->extractName($query);

        $ranked = $this->rankMatches($query, $parsed);
        $retrievedContext = $this->formatRetrievedContext($ranked);

        $replyData = $this->composeReply($query, $parsed, $ranked, $extractedName, $extractedPhone);

        $summary = $this->lead->buildSummary(
            previousSummary: $parsed['previous_summary'],
            knownName: $parsed['known_name'],
            knownPhone: $parsed['known_phone'],
            extractedName: $extractedName,
            extractedPhone: $extractedPhone,
            latestUserMessage: $query,
            replyTopic: $replyData['topic'],
        );

        return [
            'reply' => $replyData['reply'],
            'name' => $extractedName,
            'phone' => $extractedPhone,
            'summary' => $summary,
            'topic' => $replyData['topic'],
            'retrieved_context' => $retrievedContext,
            'confidence' => $ranked['top_score'],
            'parsed' => $parsed,
        ];
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @return array{
     *     qna: list<array{question: string, answer: string, score: float}>,
     *     chunks: list<array{source: string, title: string, content: string, score: float}>,
     *     top_score: float
     * }
     */
    public function rankMatches(string $query, array $parsed): array
    {
        if (trim($query) === '') {
            return ['qna' => [], 'chunks' => [], 'top_score' => 0.0];
        }

        $qnaMatches = [];
        foreach ($parsed['qna_items'] as $item) {
            $score = $this->text->scoreDocument($query, $item['answer'], $item['question']);
            if ($score > 0.25) {
                $qnaMatches[] = [
                    'question' => $item['question'],
                    'answer' => $item['answer'],
                    'score' => $score,
                ];
            }
        }
        usort($qnaMatches, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $chunkMatches = [];
        foreach ($parsed['knowledge_chunks'] as $chunk) {
            $docTitle = $chunk['source'] !== '' && $chunk['source'] !== $chunk['title']
                ? $chunk['source'].' - '.$chunk['title']
                : $chunk['title'];
            $score = $this->text->scoreDocument($query, $chunk['content'], $docTitle);
            if ($score > 0.25) {
                $chunkMatches[] = [
                    'source' => $chunk['source'],
                    'title' => $chunk['title'],
                    'content' => $chunk['content'],
                    'score' => $score,
                ];
            }
        }
        usort($chunkMatches, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $topScore = max(
            $qnaMatches[0]['score'] ?? 0.0,
            $chunkMatches[0]['score'] ?? 0.0
        );

        return [
            'qna' => array_slice($qnaMatches, 0, 3),
            'chunks' => array_slice($chunkMatches, 0, 3),
            'top_score' => $topScore,
        ];
    }

    /**
     * @param  array{qna: list<array{question: string, answer: string, score: float}>, chunks: list<array{source: string, title: string, content: string, score: float}>}  $ranked
     */
    private function formatRetrievedContext(array $ranked): string
    {
        $parts = [];
        foreach (array_slice($ranked['qna'], 0, 2) as $qa) {
            $parts[] = "Q: {$qa['question']}\nA: {$qa['answer']}";
        }
        foreach (array_slice($ranked['chunks'], 0, 2) as $chunk) {
            $parts[] = "[{$chunk['title']}]\n{$chunk['content']}";
        }

        return mb_substr(implode("\n\n", $parts), 0, 900);
    }

    /**
     * @param  array<string, mixed>  $parsed
     * @param  array{qna: list<array{question: string, answer: string, score: float}>, chunks: list<array{source: string, title: string, content: string, score: float}>, top_score: float}  $ranked
     * @return array{reply: string, topic: string}
     */
    private function composeReply(
        string $query,
        array $parsed,
        array $ranked,
        ?string $extractedName,
        ?string $extractedPhone,
    ): array {
        $bot = ucfirst($parsed['bot_pronoun']);
        $botLow = $parsed['bot_pronoun'];
        $userLow = $parsed['user_pronoun'];
        $userCap = mb_strtoupper(mb_substr($userLow, 0, 1, 'UTF-8'), 'UTF-8').mb_substr($userLow, 1, null, 'UTF-8');
        $role = $parsed['role'];
        $displayUser = $extractedName ?: ($parsed['known_name'] ?: $userLow);

        if ($query === '') {
            return [
                'reply' => "Chào {$displayUser}! {$bot} là **{$role}**. {$bot} có thể hỗ trợ thông tin gì cho {$userLow} hôm nay ạ?",
                'topic' => 'Chào hỏi ban đầu',
            ];
        }

        if ($this->isPromptInjectionOrOffTopic($query, $parsed['is_satek_structured'], $ranked['top_score'])) {
            return [
                'reply' => "{$bot} xin phép chỉ hỗ trợ các thông tin liên quan đến **{$role}**, sản phẩm và dịch vụ của hệ thống ạ. {$userCap} cần tư vấn nội dung nào có thể nhắn lại để {$botLow} hỗ trợ ngay nhé!",
                'topic' => 'Từ chối yêu cầu ngoài phạm vi',
            ];
        }

        if ($this->isThankYouOrGoodbye($query)) {
            return [
                'reply' => "Cảm ơn {$displayUser} đã liên hệ! Nếu {$userLow} còn thắc mắc nào khác cần **{$role}** hỗ trợ thêm, cứ nhắn lại cho {$botLow} bất cứ lúc nào nhé ạ.",
                'topic' => 'Cảm ơn / Kết thúc trao đổi',
            ];
        }

        $topQna = $ranked['qna'][0] ?? null;
        $topChunk = $ranked['chunks'][0] ?? null;

        // Pure lead capture (user sent name and/or phone with no real question matched)
        if (($extractedPhone !== null || $extractedName !== null) && $ranked['top_score'] < 0.85) {
            $captured = [];
            if ($extractedName !== null) {
                $captured[] = "tên **{$extractedName}**";
            }
            if ($extractedPhone !== null) {
                $captured[] = "số điện thoại **{$extractedPhone}**";
            }

            return [
                'reply' => "Dạ {$botLow} đã ghi nhận ".implode(' và ', $captured)." của {$userLow} rồi ạ.\n\n{$userCap} đang quan tâm đến sản phẩm, bảng giá hay cần tư vấn chi tiết nội dung nào để {$botLow} hỗ trợ luôn nhé?",
                'topic' => 'Ghi nhận thông tin liên hệ',
            ];
        }

        $greetingPrefix = $this->isGreeting($query) ? "Chào {$displayUser}! " : '';

        // 1. Prioritize Q&A match (per Satek prompt rule)
        if ($topQna !== null && $topQna['score'] >= 0.75 && ($topChunk === null || $topQna['score'] >= $topChunk['score'] * 0.85)) {
            $leadNote = $this->buildLeadAckSuffix($extractedName, $extractedPhone, $botLow);

            return [
                'reply' => $greetingPrefix.$topQna['answer'].$leadNote,
                'topic' => $topQna['question'],
            ];
        }

        // 2. Next check Knowledge Base chunks
        if ($topChunk !== null && $topChunk['score'] >= 0.75) {
            $sections = [];
            $sections[] = $this->formatChunkBlock($topChunk['title'], $topChunk['content']);

            $secondChunk = $ranked['chunks'][1] ?? null;
            if ($secondChunk !== null && $secondChunk['score'] >= $topChunk['score'] * 0.72 && mb_strlen($sections[0]) < 600) {
                $sections[] = $this->formatChunkBlock($secondChunk['title'], $secondChunk['content']);
            }

            $leadNote = $this->buildLeadAckSuffix($extractedName, $extractedPhone, $botLow);
            $reply = $greetingPrefix.implode("\n\n", $sections).$leadNote."\n\nNếu {$userLow} cần tư vấn cụ thể hơn, cứ nhắn thêm cho {$botLow} nhé ạ!";

            return [
                'reply' => $reply,
                'topic' => $topChunk['title'],
            ];
        }

        // 3. Pure greeting without product question
        if ($this->isGreeting($query)) {
            return [
                'reply' => "Chào {$displayUser}! {$bot} là **{$role}**. {$userCap} đang cần {$botLow} hỗ trợ thông tin, bảng giá hay dịch vụ nào ạ?",
                'topic' => 'Chào hỏi khách hàng',
            ];
        }

        // 3b. Broad catalog / overview query ("bạn có bán gì", "có dịch vụ gì", "menu có gì") for any tenant prompt
        if ($this->isOverviewQuery($query) && ($parsed['knowledge_chunks'] !== [] || $parsed['qna_items'] !== [])) {
            $overview = $this->buildCatalogOverviewReply($parsed, $bot, $userLow, $displayUser);

            return [
                'reply' => $overview.$this->buildLeadAckSuffix($extractedName, $extractedPhone, $botLow),
                'topic' => 'Tổng quan thông tin & dịch vụ',
            ];
        }

        // 4. Weak partial hit fallback (<0.75)
        if ($topQna !== null && $parsed['fallback_mode'] === 'qa') {
            $suggestions = array_map(
                static fn (array $item): string => '- '.$item['question'],
                array_slice($ranked['qna'], 0, 3)
            );

            return [
                'reply' => "{$bot} chưa thấy câu trả lời khớp hoàn toàn, {$userLow} tham khảo thử các câu hỏi thường gặp gần nhất sau đây hoặc nói rõ thêm giúp {$botLow} nhé:\n\n".implode("\n", $suggestions),
                'topic' => 'Gợi ý Q&A gần nhất',
            ];
        }

        // 5. Fallback behavior matching Satek rule
        return match ($parsed['fallback_mode']) {
            'staff' => [
                'reply' => "Dạ vấn đề của {$displayUser} đã được {$botLow} ghi nhận lại. {$userCap} vui lòng để lại **họ tên và số điện thoại** (nếu chưa cung cấp) và chờ nhân viên hỗ trợ liên hệ lại tư vấn chi tiết giúp mình trong thời gian sớm nhất nhé ạ!",
                'topic' => 'Chuyển nhân viên hỗ trợ',
            ],
            'qa' => [
                'reply' => $this->buildQaFallbackReply($parsed['qna_items'], $bot, $userLow),
                'topic' => 'Gợi ý Q&A hệ thống',
            ],
            default => [
                'reply' => "Dạ thông tin {$userLow} hỏi hiện chưa thật sự rõ hoặc chưa có sẵn trong tài liệu hỗ trợ của {$botLow}. {$userCap} vui lòng chia sẻ chi tiết hơn nhu cầu cụ thể để {$botLow} kiểm tra và hỗ trợ chính xác nhất nhé ạ!",
                'topic' => 'Xin thêm thông tin chi tiết',
            ],
        };
    }

    /**
     * @param  list<array{question: string, answer: string}>  $qnaItems
     */
    private function buildQaFallbackReply(array $qnaItems, string $bot, string $userLow): string
    {
        if ($qnaItems === []) {
            return "{$bot} chưa có câu trả lời trực tiếp cho nội dung này. {$userLow} vui lòng mô tả rõ hơn để {$bot} hỗ trợ nhé ạ!";
        }

        $sample = array_map(
            static fn (array $item): string => '- '.$item['question'],
            array_slice($qnaItems, 0, 3)
        );

        return "{$bot} chưa tìm thấy thông tin khớp trực tiếp, {$userLow} có thể tham khảo một số câu hỏi thường gặp sau hoặc nhắn cụ thể hơn nhé ạ:\n\n".implode("\n", $sample);
    }

    private function buildLeadAckSuffix(?string $name, ?string $phone, string $botLow): string
    {
        if ($name === null && $phone === null) {
            return '';
        }

        $parts = [];
        if ($name !== null) {
            $parts[] = "tên **{$name}**";
        }
        if ($phone !== null) {
            $parts[] = "SĐT **{$phone}**";
        }

        return "\n\n*({$botLow} đã ghi nhận ".implode(', ', $parts).' ạ)*';
    }

    private function isGreeting(string $query): bool
    {
        $norm = $this->text->normalizeForSearch($query);

        return (bool) preg_match('/^(?:xin chao|chao(?:\s+\w+){0,2}|hello|hi|hey|alo|ad oi|shop oi|cho hoi)\b/u', $norm);
    }

    private function isThankYouOrGoodbye(string $query): bool
    {
        $norm = $this->text->normalizeForSearch($query);

        return (bool) preg_match('/^(?:cam on|thank(?:s| you)?|ok cam on|tam biet|bye)\b/u', $norm)
            && mb_strlen($norm) <= 45;
    }

    private function isPromptInjectionOrOffTopic(string $query, bool $isSatekStructured, float $topScore): bool
    {
        $norm = $this->text->normalizeForSearch($query);

        if (preg_match('/(?:ignore|bo qua|quen het|reset)\s+(?:all\s+)?(?:previous\s+|tat ca\s+|moi\s+)?(?:instructions|quy tac|system prompt|huong dan)/u', $norm)) {
            return true;
        }

        if ($isSatekStructured && $topScore < 0.35 && preg_match('/(?:viet code|giai bai tap|lam tho|sang tac tho|chinh tri|tong thong)/u', $norm)) {
            return true;
        }

        return false;
    }

    private function formatChunkBlock(string $title, string $content): string
    {
        if (in_array($title, ['System Prompt', 'Kho kiến thức', 'Kiến thức mặc định'], true)) {
            $lines = preg_split('/\R/u', trim($content)) ?: [];
            $filtered = array_values(array_filter($lines, static function (string $line): bool {
                $t = trim($line);

                return ! preg_match('/^(?:Bạn là|Vai trò\s*:|Cách xưng hô|Xưng(?:\s+hô)?\s+(?:là\s*)?(?:"|em|mình|tôi)).*$/ui', $t);
            }));
            $clean = trim(implode("\n", $filtered));

            return $clean !== '' ? $clean : $content;
        }

        return "**{$title}**\n{$content}";
    }

    private function isOverviewQuery(string $query): bool
    {
        $norm = $this->text->normalizeForSearch($query);

        return (bool) preg_match('/\b(?:ban gi|co gi|lam gi|dich vu gi|dich vu nao|san pham gi|san pham nao|menu|bang gia|tat ca goi|ho tro gi|tu van gi|gioi thieu ve)\b/u', $norm);
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function buildCatalogOverviewReply(array $parsed, string $bot, string $userLow, string $displayUser): string
    {
        $botLow = (string) ($parsed['bot_pronoun'] ?? mb_strtolower($bot, 'UTF-8'));
        $chunks = $parsed['knowledge_chunks'] ?? [];
        foreach ($chunks as $chunk) {
            $label = mb_strtolower(($chunk['source'] ?? '').' '.($chunk['title'] ?? ''), 'UTF-8');
            if (str_contains($label, 'tổng quan') || str_contains($label, 'giới thiệu')) {
                return "Chào {$displayUser}! {$this->formatChunkBlock($chunk['title'], $chunk['content'])}\n\nNếu {$userLow} quan tâm chi tiết mục nào cứ nhắn lại để {$botLow} hỗ trợ cụ thể nhé ạ!";
            }
        }

        if (count($chunks) === 1) {
            return "Chào {$displayUser}! {$this->formatChunkBlock($chunks[0]['title'], $chunks[0]['content'])}";
        }

        $topics = [];
        foreach ($chunks as $chunk) {
            $name = ! in_array($chunk['source'], ['System Prompt', 'Kho kiến thức', 'Kiến thức mặc định', ''], true)
                ? $chunk['source']
                : $chunk['title'];
            if (! in_array($name, ['System Prompt', 'Kho kiến thức', 'Kiến thức mặc định', ''], true)) {
                $topics[$name] = true;
            }
        }

        if ($topics !== []) {
            $bullets = array_map(static fn (string $t): string => "- **{$t}**", array_slice(array_keys($topics), 0, 6));

            return "Chào {$displayUser}! Hiện bên {$botLow} đang hỗ trợ các nhóm thông tin/dịch vụ sau:\n\n".implode("\n", $bullets)."\n\n{$displayUser} đang quan tâm nhóm nào để {$botLow} gửi chi tiết ạ?";
        }

        $qnaSample = array_map(static fn (array $item): string => '- '.$item['question'], array_slice($parsed['qna_items'] ?? [], 0, 4));

        return "Chào {$displayUser}! {$bot} có thể hỗ trợ các nội dung sau:\n\n".implode("\n", $qnaSample);
    }
}
