<?php

namespace App\Services\Satek;

use App\Services\LocalAi\SatekPromptParser;
use App\Services\LocalAi\VietnameseTextHelper;
use Illuminate\Support\Facades\Cache;

class SatekCloudRagService
{
    public function __construct(
        private readonly SatekPromptParser $parser,
        private readonly VietnameseTextHelper $text,
    ) {}

    /**
     * Compress oversized Satek `<knowledge_base>` and `<qna_list>` blocks via on-the-fly PHP RAG
     * before candidate selection so Cloudflare neuron burn drops ~80% and Groq pool is unlocked.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $ctx
     * @return array{
     *     payload: array<string, mixed>,
     *     compressed: bool,
     *     original_tokens: int,
     *     compressed_tokens: int,
     *     selected_chunks: int,
     *     selected_qna: int
     * }
     */
    public function compressPayload(array $payload, array $ctx): array
    {
        $noop = [
            'payload' => $payload,
            'compressed' => false,
            'original_tokens' => 0,
            'compressed_tokens' => 0,
            'selected_chunks' => 0,
            'selected_qna' => 0,
        ];

        if (! config('cloudflare.cloud_rag_enabled', true) || ! ($ctx['is_satek_structured'] ?? false)) {
            return $noop;
        }

        $messages = is_array($payload['messages'] ?? null) ? $payload['messages'] : [];
        $systemIndex = null;
        foreach ($messages as $idx => $message) {
            if (is_array($message) && strtolower((string) ($message['role'] ?? '')) === 'system' && is_string($message['content'] ?? null)) {
                $systemIndex = $idx;
                break;
            }
        }

        if ($systemIndex === null) {
            return $noop;
        }

        $systemPrompt = $messages[$systemIndex]['content'];
        $hasKb = preg_match('/<knowledge_base>.*?<\/knowledge_base>/su', $systemPrompt, $kbMatch) === 1;
        $hasQna = preg_match('/<qna_list>.*?<\/qna_list>/su', $systemPrompt, $qnaMatch) === 1;

        if (! $hasKb && ! $hasQna) {
            return $noop;
        }

        $kbRaw = $hasKb ? $kbMatch[0] : '';
        $qnaRaw = $hasQna ? $qnaMatch[0] : '';
        $combinedChars = mb_strlen($kbRaw, 'UTF-8') + mb_strlen($qnaRaw, 'UTF-8');
        $estimatedBlockTokens = (int) ceil($combinedChars / 3.5);
        $minTokens = max((int) config('cloudflare.cloud_rag_min_tokens', 3500), 500);

        if ($estimatedBlockTokens < $minTokens) {
            return $noop;
        }

        $originalTotalTokens = (int) ceil(mb_strlen($systemPrompt, 'UTF-8') / 3.5);

        // Cache chunked index dynamically by exact content hash -> 1-byte KB edit invalidates immediately
        $cacheKey = 'satek_cloud_rag:v1:'.hash('sha256', $kbRaw.'||'.$qnaRaw);
        $index = Cache::remember($cacheKey, 3600, function () use ($ctx, $systemPrompt): array {
            $parsed = is_array($ctx['parsed'] ?? null)
                ? $ctx['parsed']
                : $this->parser->parse([['role' => 'system', 'content' => $systemPrompt]]);

            $chunks = is_array($parsed['knowledge_chunks'] ?? null) ? $parsed['knowledge_chunks'] : [];
            $qnaItems = is_array($parsed['qna_items'] ?? null) ? $parsed['qna_items'] : [];

            return [
                'chunks' => $chunks,
                'qna_items' => $qnaItems,
                'catalog' => $this->buildCatalogIndex($chunks),
            ];
        });

        $query = $this->buildRetrievalQuery($ctx);
        $maxQna = max((int) config('cloudflare.cloud_rag_max_qna', 4), 1);
        $maxChunks = max((int) config('cloudflare.cloud_rag_max_chunks', 6), 1);
        $maxChars = max((int) config('cloudflare.cloud_rag_max_chars', 8500), 1500);

        $selectedQna = $this->selectTopQna($query, $index['qna_items'], $maxQna);
        $selectedChunks = $this->selectTopChunks($query, $index['chunks'], $maxChunks, $maxChars);

        $newSystemPrompt = $systemPrompt;

        if ($hasQna) {
            $qnaReplacement = $this->renderQnaSection($selectedQna);
            $newSystemPrompt = preg_replace(
                '/<qna_list>.*?<\/qna_list>/su',
                $this->escapeReplacement($qnaReplacement),
                $newSystemPrompt,
                1
            ) ?? $newSystemPrompt;
        }

        if ($hasKb) {
            $kbReplacement = $this->renderKnowledgeSection($selectedChunks, (string) $index['catalog']);
            $newSystemPrompt = preg_replace(
                '/<knowledge_base>.*?<\/knowledge_base>/su',
                $this->escapeReplacement($kbReplacement),
                $newSystemPrompt,
                1
            ) ?? $newSystemPrompt;
        }

        $messages[$systemIndex]['content'] = $newSystemPrompt;
        $payload['messages'] = $messages;

        $compressedTotalTokens = (int) ceil(mb_strlen($newSystemPrompt, 'UTF-8') / 3.5);

        return [
            'payload' => $payload,
            'compressed' => true,
            'original_tokens' => $originalTotalTokens,
            'compressed_tokens' => $compressedTotalTokens,
            'selected_chunks' => count($selectedChunks),
            'selected_qna' => count($selectedQna),
        ];
    }

    /**
     * Build context-rich search query so short follow-ups ("email thì sao?", "gói đó giá bao nhiêu?") still match.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function buildRetrievalQuery(array $ctx): string
    {
        $latest = trim((string) ($ctx['latest_user_message'] ?? ''));
        $history = is_array($ctx['parsed']['history_user_messages'] ?? null)
            ? $ctx['parsed']['history_user_messages']
            : [];

        $parts = [];
        if ($latest !== '') {
            $parts[] = $latest;
        }

        if (mb_strlen($latest, 'UTF-8') < 45 && count($history) > 1) {
            $prevUsers = array_slice($history, max(0, count($history) - 3), min(2, count($history) - 1));
            foreach (array_reverse($prevUsers) as $prev) {
                $prevTrim = trim((string) $prev);
                if ($prevTrim !== '' && $prevTrim !== $latest) {
                    $parts[] = mb_substr($prevTrim, 0, 120, 'UTF-8');
                }
            }
        }

        $summary = trim((string) ($ctx['previous_summary'] ?? ''));
        if (mb_strlen($latest, 'UTF-8') < 25 && $summary !== '') {
            $parts[] = mb_substr($summary, 0, 120, 'UTF-8');
        }

        return trim(implode(' ', $parts));
    }

    /**
     * @param  list<array{question: string, answer: string}>  $qnaItems
     * @return list<array{question: string, answer: string}>
     */
    private function selectTopQna(string $query, array $qnaItems, int $limit): array
    {
        if ($qnaItems === [] || $query === '') {
            return [];
        }

        $scored = [];
        foreach ($qnaItems as $item) {
            $score = $this->text->scoreDocument($query, $item['answer'], $item['question']);
            if ($score > 0.25) {
                $scored[] = ['item' => $item, 'score' => $score];
            }
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        return array_map(static fn (array $row): array => $row['item'], array_slice($scored, 0, $limit));
    }

    /**
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     * @return list<array{source: string, title: string, content: string}>
     */
    private function selectTopChunks(string $query, array $chunks, int $limit, int $maxChars): array
    {
        if ($chunks === []) {
            return [];
        }

        $scored = [];
        if ($query !== '') {
            foreach ($chunks as $idx => $chunk) {
                $docTitle = $chunk['source'] !== '' && $chunk['source'] !== $chunk['title']
                    ? $chunk['source'].' - '.$chunk['title']
                    : $chunk['title'];
                $score = $this->text->scoreDocument($query, $chunk['content'], $docTitle);
                if ($score > 0.2) {
                    $scored[] = ['idx' => $idx, 'chunk' => $chunk, 'score' => $score];
                }
            }
        }

        usort($scored, static fn (array $a, array $b): int => $b['score'] <=> $a['score']);

        $picked = [];
        $usedChars = 0;

        foreach ($scored as $row) {
            if (count($picked) >= $limit) {
                break;
            }
            $chunkLen = mb_strlen($row['chunk']['content'], 'UTF-8');
            if ($picked !== [] && ($usedChars + $chunkLen) > $maxChars) {
                continue;
            }
            $picked[] = $row['chunk'];
            $usedChars += $chunkLen;
        }

        // Fallback for greetings/generic questions: include first 2 overview chunks
        if ($picked === []) {
            foreach (array_slice($chunks, 0, 2) as $chunk) {
                $picked[] = $chunk;
            }
        }

        return $picked;
    }

    /**
     * Compact catalog of source files and section titles so broad "what services do you offer" queries stay complete.
     *
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     */
    private function buildCatalogIndex(array $chunks): string
    {
        $bySource = [];
        foreach ($chunks as $chunk) {
            $source = trim($chunk['source']) ?: 'Tài liệu';
            $title = trim($chunk['title']);
            $bySource[$source] ??= [];
            if ($title !== '' && $title !== $source && ! in_array($title, $bySource[$source], true)) {
                $bySource[$source][] = $title;
            }
        }

        $lines = [];
        foreach ($bySource as $source => $titles) {
            $topTitles = array_slice($titles, 0, 8);
            $lines[] = $topTitles !== []
                ? "- {$source}: ".implode('; ', $topTitles)
                : "- {$source}";
        }

        return mb_substr(implode("\n", $lines), 0, 900, 'UTF-8');
    }

    /**
     * @param  list<array{question: string, answer: string}>  $items
     */
    private function renderQnaSection(array $items): string
    {
        if ($items === []) {
            return "<qna_list>\n(Không có Q&A trùng khớp trực tiếp cho câu hỏi hiện tại)\n</qna_list>";
        }

        $lines = [];
        foreach ($items as $item) {
            $lines[] = "- Q: {$item['question']}\n  A: {$item['answer']}";
        }

        return "<qna_list>\n".implode("\n\n", $lines)."\n</qna_list>";
    }

    /**
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     */
    private function renderKnowledgeSection(array $chunks, string $catalog): string
    {
        $sections = [];

        if ($catalog !== '') {
            $sections[] = "<catalog_index>\n{$catalog}\n</catalog_index>";
        }

        foreach ($chunks as $chunk) {
            $name = htmlspecialchars($chunk['source'], ENT_QUOTES, 'UTF-8');
            $heading = $chunk['title'] !== '' && $chunk['title'] !== $chunk['source']
                ? "## {$chunk['title']}\n"
                : '';
            $sections[] = "<file name=\"{$name}\">\n{$heading}{$chunk['content']}\n</file>";
        }

        return "<knowledge_base>\n".implode("\n\n", $sections)."\n</knowledge_base>";
    }

    private function escapeReplacement(string $replacement): string
    {
        return str_replace(['\\', '$'], ['\\\\', '\\$'], $replacement);
    }
}
