<?php

namespace App\Services\Simulator;

use App\Models\SimulatorProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use ZipArchive;

class KnowledgePortabilityService
{
    private const MAX_DOC_CONTENT_CHARS = 120000;

    private const MAX_ZIP_ENTRIES = 100;

    private const MAX_ZIP_TOTAL_BYTES = 25 * 1024 * 1024;

    private const MAX_KB_FILES = 100;

    private const MAX_QNA_ITEMS = 500;

    /**
     * Parse one or more uploaded files exported from Satek-Client-FE or local docs.
     *
     * @param  array<int, UploadedFile>  $files
     * @param  string  $target  'auto'|'kb'|'qna'
     * @return array{
     *   documents: list<array{name: string, content: string}>,
     *   qas: list<array{question: string, answer: string}>,
     *   warnings: list<string>,
     *   errors: list<string>
     * }
     */
    public function parseUploadedFiles(array $files, string $target = 'auto'): array
    {
        $result = [
            'documents' => [],
            'qas' => [],
            'warnings' => [],
            'errors' => [],
        ];

        foreach ($files as $uploaded) {
            if (! $uploaded instanceof UploadedFile) {
                continue;
            }

            $origName = $this->sanitizeFilename($uploaded->getClientOriginalName() ?: 'document.txt');
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $path = $uploaded->getRealPath();

            if (! is_string($path) || $path === '') {
                $result['errors'][] = "Không thể đọc file [{$origName}].";

                continue;
            }

            if ($ext === 'zip') {
                $this->parseZipFile($path, $origName, $target, $result);

                continue;
            }

            $this->parseSingleFilePath($path, $origName, $ext, $target, $result);
        }

        return $result;
    }

    /**
     * Merge or replace parsed documents and Q&A items into the simulator profile.
     *
     * @param  array{
     *   documents: list<array{name: string, content: string}>,
     *   qas: list<array{question: string, answer: string}>,
     *   warnings: list<string>,
     *   errors: list<string>
     * }  $parsed
     * @return array{
     *   added_docs: int,
     *   updated_docs: int,
     *   skipped_docs: int,
     *   added_qas: int,
     *   updated_qas: int,
     *   skipped_qas: int,
     *   summary: string
     * }
     */
    public function applyToProfile(SimulatorProfile $profile, array $parsed, string $mode = 'merge'): array
    {
        $isReplace = $mode === 'replace';

        $kbFiles = $isReplace && $parsed['documents'] !== [] ? [] : $profile->normalizedKbFiles();
        $qnaItems = $isReplace && $parsed['qas'] !== [] ? [] : $profile->normalizedQnaItems();

        $kbIndex = [];
        foreach ($kbFiles as $idx => $file) {
            $kbIndex[$this->normalizeMatchKey($file['name'])] = $idx;
        }

        $addedDocs = 0;
        $updatedDocs = 0;
        $skippedDocs = 0;

        foreach ($parsed['documents'] as $doc) {
            $name = $this->sanitizeFilename($doc['name']);
            $content = mb_substr(trim($doc['content']), 0, self::MAX_DOC_CONTENT_CHARS, 'UTF-8');
            if ($name === '' || $content === '') {
                continue;
            }

            $key = $this->normalizeMatchKey($name);
            if (array_key_exists($key, $kbIndex)) {
                $existingIdx = $kbIndex[$key];
                if (trim($kbFiles[$existingIdx]['content']) === $content) {
                    $skippedDocs++;
                } else {
                    $kbFiles[$existingIdx]['content'] = $content;
                    $kbFiles[$existingIdx]['size'] = strlen($content);
                    $kbFiles[$existingIdx]['enabled'] = true;
                    $updatedDocs++;
                }

                continue;
            }

            if (count($kbFiles) >= self::MAX_KB_FILES) {
                $skippedDocs++;

                continue;
            }

            $kbIndex[$key] = count($kbFiles);
            $kbFiles[] = [
                'id' => Str::lower(Str::random(10)),
                'name' => $name,
                'content' => $content,
                'size' => strlen($content),
                'enabled' => true,
            ];
            $addedDocs++;
        }

        $qnaIndex = [];
        foreach ($qnaItems as $idx => $item) {
            $qnaIndex[$this->normalizeMatchKey($item['question'])] = $idx;
        }

        $addedQas = 0;
        $updatedQas = 0;
        $skippedQas = 0;

        foreach ($parsed['qas'] as $qa) {
            $q = mb_substr(trim($qa['question']), 0, 1000, 'UTF-8');
            $a = mb_substr(trim($qa['answer']), 0, 4000, 'UTF-8');
            if ($q === '' || $a === '') {
                continue;
            }

            $key = $this->normalizeMatchKey($q);
            if (array_key_exists($key, $qnaIndex)) {
                $existingIdx = $qnaIndex[$key];
                if (trim($qnaItems[$existingIdx]['answer']) === $a) {
                    $skippedQas++;
                } else {
                    $qnaItems[$existingIdx]['answer'] = $a;
                    $updatedQas++;
                }

                continue;
            }

            if (count($qnaItems) >= self::MAX_QNA_ITEMS) {
                $skippedQas++;

                continue;
            }

            $qnaIndex[$key] = count($qnaItems);
            $qnaItems[] = [
                'question' => $q,
                'answer' => $a,
            ];
            $addedQas++;
        }

        $updates = [];
        if ($parsed['documents'] !== []) {
            $updates['kb_files'] = array_map(
                static fn (array $f): array => [
                    'id' => $f['id'],
                    'name' => $f['name'],
                    'content' => $f['content'],
                    'enabled' => (bool) ($f['enabled'] ?? true),
                ],
                $kbFiles,
            );
        }
        if ($parsed['qas'] !== []) {
            $updates['qna_items'] = $qnaItems;
        }

        if ($updates !== []) {
            $profile->update($updates);
        }

        $parts = [];
        if ($addedDocs > 0) {
            $parts[] = "+{$addedDocs} tài liệu";
        }
        if ($updatedDocs > 0) {
            $parts[] = "cập nhật {$updatedDocs} tài liệu";
        }
        if ($addedQas > 0) {
            $parts[] = "+{$addedQas} Q&A";
        }
        if ($updatedQas > 0) {
            $parts[] = "cập nhật {$updatedQas} Q&A";
        }
        $totalSkipped = $skippedDocs + $skippedQas;
        if ($totalSkipped > 0) {
            $parts[] = "bỏ qua {$totalSkipped} mục trùng";
        }

        $summary = $parts !== []
            ? 'Đã nhập: '.implode(', ', $parts).'.'
            : 'Không có mục mới nào được thêm (dữ liệu đã tồn tại).';

        return [
            'added_docs' => $addedDocs,
            'updated_docs' => $updatedDocs,
            'skipped_docs' => $skippedDocs,
            'added_qas' => $addedQas,
            'updated_qas' => $updatedQas,
            'skipped_qas' => $skippedQas,
            'summary' => $summary,
        ];
    }

    /**
     * Exact Satek-Client-FE formatAiQasAsTxt() format (#1 / Q: / A: separated by ---).
     *
     * @param  list<array{question: string, answer: string}>  $qnaItems
     */
    public function formatQasAsTxt(array $qnaItems): string
    {
        $blocks = [];
        $idx = 1;
        foreach ($qnaItems as $item) {
            $q = trim((string) ($item['question'] ?? ''));
            $a = trim((string) ($item['answer'] ?? ''));
            if ($q === '' && $a === '') {
                continue;
            }
            $blocks[] = "#{$idx}\nQ: {$q}\nA: {$a}";
            $idx++;
        }

        return implode("\n\n---\n\n", $blocks);
    }

    /**
     * Exact Satek-Client-FE AiKnowledgeExportBundleV1 JSON bundle.
     *
     * @return array<string, mixed>
     */
    public function buildExportBundle(SimulatorProfile $profile): array
    {
        $kbFiles = $profile->normalizedKbFiles();
        $qnaItems = $profile->normalizedQnaItems();

        return [
            'version' => 1,
            'exportedAt' => now()->toIso8601String(),
            'sourceServiceId' => 'simulator-'.$profile->id,
            'sourceServiceName' => $profile->name,
            'documents' => array_map(
                static fn (array $file): array => [
                    'name' => $file['name'],
                    'capacity' => $file['size'],
                    'content' => $file['content'],
                    'contentStatus' => 'embedded',
                ],
                $kbFiles,
            ),
            'qas' => array_map(
                static fn (array $qa): array => [
                    'question' => $qa['question'],
                    'answer' => $qa['answer'],
                ],
                $qnaItems,
            ),
        ];
    }

    /**
     * Pack all KB documents of a profile into a temporary .zip archive.
     * Caller is responsible for deleting the temp file (e.g. deleteFileAfterSend).
     */
    public function buildKbZipFile(SimulatorProfile $profile): ?string
    {
        $kbFiles = $profile->normalizedKbFiles();
        if ($kbFiles === [] || ! class_exists(ZipArchive::class)) {
            return null;
        }

        $tmpPath = tempnam(sys_get_temp_dir(), 'sim_kb_');
        if (! is_string($tmpPath) || $tmpPath === '') {
            return null;
        }
        $zipPath = $tmpPath.'.zip';
        @unlink($tmpPath);

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return null;
        }

        $usedNames = [];
        foreach ($kbFiles as $file) {
            $base = $this->sanitizeFilename($file['name']) ?: 'document.txt';
            if (! str_contains($base, '.')) {
                $base .= '.txt';
            }

            $candidate = $base;
            $suffix = 2;
            while (isset($usedNames[strtolower($candidate)])) {
                $ext = pathinfo($base, PATHINFO_EXTENSION);
                $stem = pathinfo($base, PATHINFO_FILENAME);
                $candidate = "{$stem} ({$suffix})".($ext !== '' ? ".{$ext}" : '');
                $suffix++;
            }
            $usedNames[strtolower($candidate)] = true;
            $zip->addFromString($candidate, (string) $file['content']);
        }

        $zip->close();

        return $zipPath;
    }

    public function slugForProfile(SimulatorProfile $profile): string
    {
        $slug = Str::slug($profile->name);

        return $slug !== '' ? $slug : 'profile-'.$profile->id;
    }

    public function sanitizeFilename(string $raw): string
    {
        $base = trim(basename(str_replace('\\', '/', $raw)));
        $clean = preg_replace('/[^\p{L}\p{N}._\-\s]+/u', '', $base) ?? $base;

        return trim(mb_substr($clean, 0, 160));
    }

    /**
     * Detect exact Satek-Client-FE structured Q&A .txt format (#1 / Q: / A:).
     */
    public function isStructuredQaTxt(string $rawText): bool
    {
        $clean = $this->stripBom($rawText);

        return preg_match('/^#1\r?\nQ:\s/i', ltrim($clean)) === 1;
    }

    /**
     * Parse Q&A text files supporting:
     * 1) Satek FE export format: #1 \n Q: ... \n A: ... \n\n --- \n\n #2 ...
     * 2) Dash/list format: - Q: ... \n A: ...
     * 3) Vietnamese labels: Câu hỏi: ... \n Trả lời: ...
     *
     * @return list<array{question: string, answer: string}>
     */
    public function parseQaTxt(string $rawText): array
    {
        $clean = trim($this->stripBom($rawText));
        if ($clean === '') {
            return [];
        }

        // Format 1: Exact Satek-Client-FE (#1 / Q: / A: separated by ---)
        if ($this->isStructuredQaTxt($clean)) {
            $blocks = preg_split('/\r?\n(?:---\r?\n+)?(?=#\d+\r?\nQ:\s)/i', $clean) ?: [];
            $items = [];
            foreach ($blocks as $block) {
                $block = trim($block);
                if (preg_match('/^#\d+\r?\nQ:\s*([\s\S]*?)\r?\nA:\s*([\s\S]*)$/i', $block, $m) === 1) {
                    $q = trim($m[1]);
                    $a = trim($m[2]);
                    if ($q !== '' && $a !== '') {
                        $items[] = ['question' => $q, 'answer' => $a];
                    }
                }
            }

            return $items;
        }

        // Format 2 & 3: Generic Q:/A: or Câu hỏi:/Trả lời: blocks
        $pattern = '/(?:^|\r?\n)(?:[-*•]\s*)?(?:Q|Question|C[aâ]u\s*h[oỏ]i)\s*:\s*([\s\S]*?)\r?\n\s*(?:A|Answer|Tr[aả]\s*l[oờ]i|C[aâ]u\s*tr[aả]\s*l[oờ]i)\s*:\s*([\s\S]*?)(?=(?:\r?\n\s*---\s*\r?\n|\r?\n(?:[-*•]\s*)?(?:Q|Question|C[aâ]u\s*h[oỏ]i)\s*:|$))/iu';
        $items = [];
        if (preg_match_all($pattern, $clean, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $q = trim($m[1]);
                $a = trim(preg_replace('/\r?\n\s*---\s*$/', '', $m[2]) ?? $m[2]);
                if ($q !== '' && $a !== '') {
                    $items[] = ['question' => $q, 'answer' => $a];
                }
            }
        }

        return $items;
    }

    /**
     * @param  array{
     *   documents: list<array{name: string, content: string}>,
     *   qas: list<array{question: string, answer: string}>,
     *   warnings: list<string>,
     *   errors: list<string>
     * }  $result
     */
    private function parseZipFile(string $zipPath, string $zipName, string $target, array &$result): void
    {
        if (! class_exists(ZipArchive::class)) {
            $result['errors'][] = 'Máy chủ chưa bật tiện ích ZipArchive để giải nén file .zip.';

            return;
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            $result['errors'][] = "Không thể mở file nén [{$zipName}].";

            return;
        }

        $processed = 0;
        $totalBytes = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            if ($processed >= self::MAX_ZIP_ENTRIES) {
                $result['warnings'][] = "File [{$zipName}] có nhiều hơn ".self::MAX_ZIP_ENTRIES.' mục; chỉ lấy '.self::MAX_ZIP_ENTRIES.' file đầu tiên.';

                break;
            }

            $entryName = (string) $zip->getNameIndex($i);
            if ($entryName === '' || str_ends_with($entryName, '/')) {
                continue;
            }
            if (str_contains($entryName, '__MACOSX/') || str_starts_with(basename($entryName), '.')) {
                continue;
            }

            $cleanName = $this->sanitizeFilename($entryName);
            $ext = strtolower(pathinfo($cleanName, PATHINFO_EXTENSION));
            if (! in_array($ext, ['txt', 'md', 'csv', 'json', 'docx'], true)) {
                continue;
            }

            $stat = $zip->statIndex($i);
            $entrySize = is_array($stat) ? (int) ($stat['size'] ?? 0) : 0;
            if ($entrySize <= 0 || ($totalBytes + $entrySize) > self::MAX_ZIP_TOTAL_BYTES) {
                $result['warnings'][] = "Bỏ qua [{$cleanName}] trong [{$zipName}] (trống hoặc vượt giới hạn giải nén).";

                continue;
            }

            $raw = $zip->getFromIndex($i);
            if (! is_string($raw) || $raw === '') {
                continue;
            }

            $totalBytes += strlen($raw);
            $processed++;

            if ($ext === 'docx') {
                $tmpDocx = tempnam(sys_get_temp_dir(), 'sim_docx_');
                if (is_string($tmpDocx) && $tmpDocx !== '') {
                    file_put_contents($tmpDocx, $raw);
                    $this->parseSingleFilePath($tmpDocx, $cleanName, 'docx', $target, $result);
                    @unlink($tmpDocx);
                }
            } else {
                $this->parseRawText($raw, $cleanName, $ext, $target, $result);
            }
        }

        $zip->close();

        if ($processed === 0) {
            $result['errors'][] = "File nén [{$zipName}] không chứa tài liệu hỗ trợ (.txt, .md, .csv, .json, .docx).";
        }
    }

    /**
     * @param  array{
     *   documents: list<array{name: string, content: string}>,
     *   qas: list<array{question: string, answer: string}>,
     *   warnings: list<string>,
     *   errors: list<string>
     * }  $result
     */
    private function parseSingleFilePath(string $path, string $origName, string $ext, string $target, array &$result): void
    {
        if (! in_array($ext, ['txt', 'md', 'csv', 'json', 'docx'], true)) {
            $result['errors'][] = "File [{$origName}] chưa hỗ trợ. Chỉ nhận .txt, .md, .csv, .json, .docx, .zip.";

            return;
        }

        if ($ext === 'docx') {
            if ($target === 'qna') {
                $result['errors'][] = "File Q&A không hỗ trợ .docx. Hãy tải file .txt, .csv hoặc .json xuất từ Satek FE.";

                return;
            }

            $text = $this->extractDocxText($path);
            if ($text === '') {
                $result['errors'][] = "File [{$origName}] không có nội dung văn bản đọc được.";

                return;
            }

            $result['documents'][] = [
                'name' => $origName,
                'content' => mb_substr($text, 0, self::MAX_DOC_CONTENT_CHARS, 'UTF-8'),
            ];

            return;
        }

        $raw = (string) @file_get_contents($path);
        $this->parseRawText($raw, $origName, $ext, $target, $result);
    }

    /**
     * @param  array{
     *   documents: list<array{name: string, content: string}>,
     *   qas: list<array{question: string, answer: string}>,
     *   warnings: list<string>,
     *   errors: list<string>
     * }  $result
     */
    private function parseRawText(string $raw, string $origName, string $ext, string $target, array &$result): void
    {
        $text = trim(mb_scrub($this->stripBom($raw), 'UTF-8'));
        if ($text === '') {
            $result['errors'][] = "File [{$origName}] trống, không có nội dung đọc được.";

            return;
        }

        if ($ext === 'json') {
            $this->parseJsonText($text, $origName, $target, $result);

            return;
        }

        if ($ext === 'csv') {
            $rows = $this->parseCsvRows($text);
            $hasHeader = $rows !== [] && $this->isQaCsvHeaderRow($rows[0]);

            if ($target === 'qna' || $hasHeader) {
                $dataRows = $hasHeader ? array_slice($rows, 1) : $rows;
                $found = 0;
                foreach ($dataRows as $row) {
                    $q = trim((string) ($row[0] ?? ''));
                    $a = trim((string) ($row[1] ?? ''));
                    if ($q !== '' && $a !== '') {
                        $result['qas'][] = ['question' => $q, 'answer' => $a];
                        $found++;
                    }
                }
                if ($found === 0) {
                    $result['errors'][] = "File CSV [{$origName}] không có dòng Q&A hợp lệ (cần 2 cột Câu hỏi, Câu trả lời).";
                }

                return;
            }

            $result['documents'][] = [
                'name' => $origName,
                'content' => mb_substr($text, 0, self::MAX_DOC_CONTENT_CHARS, 'UTF-8'),
            ];

            return;
        }

        if ($ext === 'txt') {
            if ($target === 'qna' || $this->isStructuredQaTxt($text)) {
                $parsedQas = $this->parseQaTxt($text);
                if ($parsedQas !== []) {
                    foreach ($parsedQas as $qa) {
                        $result['qas'][] = $qa;
                    }

                    return;
                }

                if ($target === 'qna') {
                    $result['errors'][] = "File [{$origName}] không đúng định dạng Q&A (.txt chuẩn #1 / Q: / A: của Satek FE).";

                    return;
                }
            }
        }

        if ($target === 'qna') {
            $result['errors'][] = "File [{$origName}] không đúng định dạng Q&A. Chỉ nhận .txt, .csv hoặc .json.";

            return;
        }

        $result['documents'][] = [
            'name' => $origName,
            'content' => mb_substr($text, 0, self::MAX_DOC_CONTENT_CHARS, 'UTF-8'),
        ];
    }

    /**
     * @param  array{
     *   documents: list<array{name: string, content: string}>,
     *   qas: list<array{question: string, answer: string}>,
     *   warnings: list<string>,
     *   errors: list<string>
     * }  $result
     */
    private function parseJsonText(string $text, string $origName, string $target, array &$result): void
    {
        $decoded = json_decode($text, true);
        if (! is_array($decoded)) {
            if ($target === 'qna') {
                $result['errors'][] = "File [{$origName}] không phải JSON hợp lệ.";

                return;
            }
            $result['documents'][] = [
                'name' => $origName,
                'content' => mb_substr($text, 0, self::MAX_DOC_CONTENT_CHARS, 'UTF-8'),
            ];

            return;
        }

        // Case A: Q&A JSON Array: [{ question, answer }, ...]
        if (array_is_list($decoded)) {
            $qas = [];
            foreach ($decoded as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $q = trim((string) ($item['question'] ?? ''));
                $a = trim((string) ($item['answer'] ?? ''));
                if ($q !== '' && $a !== '') {
                    $qas[] = ['question' => $q, 'answer' => $a];
                }
            }

            if ($qas !== []) {
                foreach ($qas as $qa) {
                    $result['qas'][] = $qa;
                }

                return;
            }

            if ($target === 'qna') {
                $result['errors'][] = "File JSON [{$origName}] không có cặp {question, answer} hợp lệ.";

                return;
            }

            $result['documents'][] = [
                'name' => $origName,
                'content' => mb_substr($text, 0, self::MAX_DOC_CONTENT_CHARS, 'UTF-8'),
            ];

            return;
        }

        // Case B: Satek Knowledge Export Bundle v1: { version: 1, documents: [...], qas: [...] }
        $hasDocs = isset($decoded['documents']) && is_array($decoded['documents']);
        $hasQas = isset($decoded['qas']) && is_array($decoded['qas']);

        if ($hasDocs || $hasQas) {
            $missingContentCount = 0;

            if ($hasDocs && $target !== 'qna') {
                foreach ($decoded['documents'] as $doc) {
                    if (! is_array($doc)) {
                        continue;
                    }
                    $name = $this->sanitizeFilename((string) ($doc['name'] ?? ''));
                    $content = is_string($doc['content'] ?? null) ? trim($doc['content']) : '';
                    if ($name === '') {
                        continue;
                    }
                    if ($content === '') {
                        $missingContentCount++;

                        continue;
                    }
                    if (! str_contains($name, '.')) {
                        $name .= '.txt';
                    }
                    $result['documents'][] = [
                        'name' => $name,
                        'content' => mb_substr($content, 0, self::MAX_DOC_CONTENT_CHARS, 'UTF-8'),
                    ];
                }
            }

            if ($hasQas) {
                foreach ($decoded['qas'] as $qa) {
                    if (! is_array($qa)) {
                        continue;
                    }
                    $q = trim((string) ($qa['question'] ?? ''));
                    $a = trim((string) ($qa['answer'] ?? ''));
                    if ($q !== '' && $a !== '') {
                        $result['qas'][] = ['question' => $q, 'answer' => $a];
                    }
                }
            }

            if ($missingContentCount > 0) {
                $result['warnings'][] = "{$missingContentCount} tài liệu trong gói JSON chỉ có link URL/bị chặn CORS (chưa có nội dung). Hãy tải file .zip tài liệu từ FE và upload thêm.";
            }

            if ($result['documents'] === [] && $result['qas'] === []) {
                $result['errors'][] = $missingContentCount > 0
                    ? "Gói JSON [{$origName}] chỉ chứa link tài liệu bị chặn CORS (không có nội dung nhúng). Hãy chọn xuất Archive (.zip + .txt) từ Satek FE."
                    : "Gói JSON [{$origName}] không có tài liệu hay Q&A nào hợp lệ.";
            }

            return;
        }

        if ($target === 'qna') {
            $result['errors'][] = "File [{$origName}] không chứa mảng Q&A hoặc Satek Knowledge Bundle.";

            return;
        }

        // Case C: Arbitrary JSON file uploaded as a KB document
        $result['documents'][] = [
            'name' => $origName,
            'content' => mb_substr($text, 0, self::MAX_DOC_CONTENT_CHARS, 'UTF-8'),
        ];
    }

    /**
     * @return list<list<string>>
     */
    private function parseCsvRows(string $text): array
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return [];
        }

        fwrite($handle, $text);
        rewind($handle);

        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            $cleaned = array_map(static fn ($cell): string => trim((string) ($cell ?? '')), $row);
            if (array_filter($cleaned, static fn (string $c): bool => $c !== '') !== []) {
                $rows[] = $cleaned;
            }
        }
        fclose($handle);

        return $rows;
    }

    /**
     * @param  list<string>  $row
     */
    private function isQaCsvHeaderRow(array $row): bool
    {
        if (count($row) < 2) {
            return false;
        }

        $col0 = $this->normalizeMatchKey($row[0]);
        $col1 = $this->normalizeMatchKey($row[1]);

        $qHeaders = ['question', 'câu hỏi', 'cau hoi', 'q'];
        $aHeaders = ['answer', 'câu trả lời', 'cau tra loi', 'trả lời', 'tra loi', 'a'];

        return in_array($col0, $qHeaders, true) && in_array($col1, $aHeaders, true);
    }

    private function extractDocxText(string $path): string
    {
        if (! class_exists(ZipArchive::class)) {
            return '';
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return '';
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if (! is_string($xml) || $xml === '') {
            return '';
        }

        $withBreaks = preg_replace('/<\/w:(?:p|tr|br)[^>]*>/i', "\n", $xml) ?? $xml;
        $plain = html_entity_decode(strip_tags($withBreaks), ENT_QUOTES | ENT_XML1, 'UTF-8');
        $plain = preg_replace('/[ \t]+/u', ' ', $plain) ?? $plain;
        $plain = preg_replace('/\n{3,}/u', "\n\n", $plain) ?? $plain;

        return trim(mb_scrub($plain, 'UTF-8'));
    }

    private function stripBom(string $raw): string
    {
        return preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    }

    private function normalizeMatchKey(string $value): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);

        return mb_strtolower($collapsed, 'UTF-8');
    }
}
