<?php

namespace App\Services\Satek;

/**
 * Pure formatting & XML section renderer for compressed Hybrid RAG prompts
 * (`<catalog_index>`, `<qna_list>`, `<knowledge_base>`, source name cleanup, and Vietnamese token estimation).
 */
class RagPromptRenderer
{
    /**
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     */
    public function buildCatalogIndex(array $chunks): string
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
            $topTitles = array_slice($titles, 0, 3);
            $lines[] = $topTitles !== []
                ? "- {$source}: ".implode('; ', $topTitles)
                : "- {$source}";
        }

        return mb_substr(implode("\n", $lines), 0, 380, 'UTF-8');
    }

    /**
     * @param  list<array{question: string, answer: string}>  $items
     */
    public function renderQnaSection(array $items): string
    {
        if ($items === []) {
            return "<qna_list>\n(Không có Q&A trùng khớp)\n</qna_list>";
        }

        $lines = [];
        foreach ($items as $item) {
            $answer = trim($item['answer']);
            if (mb_strlen($answer, 'UTF-8') > 700) {
                $answer = rtrim(mb_substr($answer, 0, 680, 'UTF-8')).'…';
            }
            $lines[] = "- Q: {$item['question']}\n  A: {$answer}";
        }

        return "<qna_list>\n".implode("\n\n", $lines)."\n</qna_list>";
    }

    /**
     * @param  list<array{source: string, title: string, content: string}>  $chunks
     */
    public function renderKnowledgeSection(array $chunks, string $catalog): string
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

    public function cleanSourceName(string $source): string
    {
        $stem = pathinfo($source, PATHINFO_FILENAME) ?: $source;
        $cleaned = preg_replace('/[_-]+/u', ' ', $stem) ?? $stem;

        return trim(preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned);
    }

    public function estimateVietnameseTokens(int $chars): int
    {
        return $chars > 0 ? (int) ceil($chars / 2.6) : 0;
    }

    public function escapeReplacement(string $replacement): string
    {
        return str_replace(['\\', '$'], ['\\\\', '\\$'], $replacement);
    }
}
