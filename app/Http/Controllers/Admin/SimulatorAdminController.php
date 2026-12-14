<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SimulatorProfile;
use App\Services\Cloudflare\CfGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use ZipArchive;

class SimulatorAdminController extends Controller
{
    public function storeProfile(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'preset' => ['nullable', 'string', 'in:satek,dental,realestate,blank'],
            'name' => ['nullable', 'string', 'max:120'],
        ]);

        $attrs = SimulatorProfile::presetAttributes((string) ($validated['preset'] ?? 'blank'));
        if (! empty($validated['name'])) {
            $attrs['name'] = trim((string) $validated['name']);
        }

        $profile = SimulatorProfile::query()->create($attrs);

        return redirect()
            ->route('admin.dashboard', ['tab' => 'simulator', 'profile' => $profile->id])
            ->with('success', "Đã tạo cấu hình giả lập [{$profile->name}].");
    }

    public function updateProfile(Request $request, SimulatorProfile $profile): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'role' => ['required', 'string', 'max:200'],
            'pronoun' => ['required', 'string', 'max:120'],
            'tone' => ['required', 'string', 'in:professional,friendly,direct,consultative'],
            'responseLength' => ['required', 'string', 'in:2,4,6'],
            'temperature' => ['required', 'numeric', 'min:0', 'max:1'],
            'reasoningEffort' => ['required', 'string', 'in:low,medium,high'],
            'fallbackAction' => ['required', 'string', 'in:staff,qa,info'],
            'businessGuidance' => ['nullable', 'string', 'max:4000'],
            'useKnowledge' => ['required', 'boolean'],
            'useQa' => ['required', 'boolean'],
            'simulateSatekSchema' => ['required', 'boolean'],
            'knownName' => ['nullable', 'string', 'max:120'],
            'knownPhone' => ['nullable', 'string', 'max:40'],
            'qnaItems' => ['nullable', 'array', 'max:100'],
            'qnaItems.*.question' => ['nullable', 'string', 'max:1000'],
            'qnaItems.*.answer' => ['nullable', 'string', 'max:4000'],
            'kbFiles' => ['nullable', 'array', 'max:40'],
            'kbFiles.*.id' => ['nullable', 'string', 'max:64'],
            'kbFiles.*.name' => ['required', 'string', 'max:160'],
            'kbFiles.*.content' => ['nullable', 'string', 'max:120000'],
            'kbFiles.*.enabled' => ['nullable', 'boolean'],
        ]);

        $qnaItems = [];
        foreach ((array) ($validated['qnaItems'] ?? []) as $row) {
            $q = trim((string) ($row['question'] ?? ''));
            $a = trim((string) ($row['answer'] ?? ''));
            if ($q !== '' || $a !== '') {
                $qnaItems[] = ['question' => $q, 'answer' => $a];
            }
        }

        $kbFiles = [];
        foreach ((array) ($validated['kbFiles'] ?? []) as $file) {
            $name = $this->sanitizeFilename((string) ($file['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $content = (string) ($file['content'] ?? '');
            $kbFiles[] = [
                'id' => trim((string) ($file['id'] ?? '')) ?: Str::lower(Str::random(10)),
                'name' => $name,
                'content' => $content,
                'enabled' => array_key_exists('enabled', $file) ? (bool) $file['enabled'] : true,
            ];
        }

        $profile->update([
            'name' => trim($validated['name']),
            'role' => trim($validated['role']),
            'pronoun' => trim($validated['pronoun']),
            'tone' => $validated['tone'],
            'response_length' => $validated['responseLength'],
            'temperature' => (float) $validated['temperature'],
            'reasoning_effort' => $validated['reasoningEffort'],
            'fallback_action' => $validated['fallbackAction'],
            'business_guidance' => trim((string) ($validated['businessGuidance'] ?? '')) ?: null,
            'use_knowledge' => (bool) $validated['useKnowledge'],
            'use_qa' => (bool) $validated['useQa'],
            'simulate_satek_schema' => (bool) $validated['simulateSatekSchema'],
            'known_name' => trim((string) ($validated['knownName'] ?? '')) ?: null,
            'known_phone' => trim((string) ($validated['knownPhone'] ?? '')) ?: null,
            'qna_items' => $qnaItems,
            'kb_files' => $kbFiles,
        ]);

        return response()->json([
            'ok' => true,
            'profile' => $profile->fresh()->toEditorArray(),
        ]);
    }

    public function duplicateProfile(SimulatorProfile $profile): RedirectResponse
    {
        $copy = $profile->replicate();
        $copy->name = mb_substr($profile->name.' (Bản sao)', 0, 120);
        $copy->save();

        return redirect()
            ->route('admin.dashboard', ['tab' => 'simulator', 'profile' => $copy->id])
            ->with('success', "Đã nhân bản cấu hình [{$copy->name}].");
    }

    public function destroyProfile(SimulatorProfile $profile): RedirectResponse
    {
        $name = $profile->name;
        $profile->delete();

        return redirect()
            ->route('admin.dashboard', ['tab' => 'simulator'])
            ->with('success', "Đã xóa cấu hình giả lập [{$name}].");
    }

    /**
     * Upload one or more text/markdown/csv/json/docx files into the profile's persistent Knowledge Base.
     */
    public function uploadKbFiles(Request $request, SimulatorProfile $profile): JsonResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['required', 'file', 'max:2048'],
        ]);

        $existing = $profile->normalizedKbFiles();
        $added = [];

        foreach ($request->file('files', []) as $uploaded) {
            if (! $uploaded instanceof UploadedFile) {
                continue;
            }

            $origName = $this->sanitizeFilename($uploaded->getClientOriginalName() ?: 'document.txt');
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if (! in_array($ext, ['txt', 'md', 'csv', 'json', 'docx'], true)) {
                return response()->json([
                    'ok' => false,
                    'message' => "File [{$origName}] chưa hỗ trợ. Chỉ nhận .txt, .md, .csv, .json, .docx.",
                ], 422);
            }

            $text = $this->extractUploadedFileText($uploaded, $ext);
            if ($text === '') {
                return response()->json([
                    'ok' => false,
                    'message' => "File [{$origName}] không có nội dung văn bản đọc được.",
                ], 422);
            }

            $text = mb_substr($text, 0, 120000, 'UTF-8');
            $entry = [
                'id' => Str::lower(Str::random(10)),
                'name' => $origName,
                'content' => $text,
                'enabled' => true,
            ];
            $existing[] = $entry;
            $added[] = $origName;
        }

        $profile->update(['kb_files' => $existing]);

        return response()->json([
            'ok' => true,
            'added' => $added,
            'profile' => $profile->fresh()->toEditorArray(),
        ], 201);
    }

    public function deleteKbFile(SimulatorProfile $profile, string $fileId): JsonResponse
    {
        $remaining = array_values(array_filter(
            $profile->normalizedKbFiles(),
            static fn (array $item): bool => $item['id'] !== $fileId,
        ));

        $profile->update(['kb_files' => $remaining]);

        return response()->json([
            'ok' => true,
            'profile' => $profile->fresh()->toEditorArray(),
        ]);
    }

    /**
     * Execute a live multi-turn chat test against CfGatewayService using simulated Satek-Client-FE config.
     */
    public function chat(Request $request, CfGatewayService $gateway): JsonResponse
    {
        $validated = $request->validate([
            'messages' => ['required', 'array', 'min:1', 'max:30'],
            'messages.*.role' => ['required', 'string', 'in:user,assistant'],
            'messages.*.content' => ['required', 'string', 'max:8000'],
            'config' => ['required', 'array'],
            'config.role' => ['nullable', 'string', 'max:200'],
            'config.pronoun' => ['nullable', 'string', 'max:120'],
            'config.tone' => ['nullable', 'string', 'in:professional,friendly,direct,consultative'],
            'config.responseLength' => ['nullable', 'string', 'in:2,4,6'],
            'config.temperature' => ['nullable', 'numeric', 'min:0', 'max:1'],
            'config.businessGuidance' => ['nullable', 'string', 'max:4000'],
            'config.useKnowledge' => ['nullable', 'boolean'],
            'config.useQa' => ['nullable', 'boolean'],
            'config.fallbackAction' => ['nullable', 'string', 'in:staff,qa,info'],
            'config.knownName' => ['nullable', 'string', 'max:120'],
            'config.knownPhone' => ['nullable', 'string', 'max:40'],
            'config.qnaText' => ['nullable', 'string', 'max:15000'],
            'config.qnaItems' => ['nullable', 'array', 'max:100'],
            'config.kbText' => ['nullable', 'string', 'max:40000'],
            'config.kbFiles' => ['nullable', 'array', 'max:40'],
            'config.simulateSatekSchema' => ['nullable', 'boolean'],
            'config.reasoningEffort' => ['nullable', 'string', 'in:low,medium,high'],
        ]);

        $cfg = $validated['config'];
        $systemPrompt = $this->buildSatekSystemPrompt($cfg);

        $messages = [
            ['role' => 'system', 'content' => $systemPrompt],
        ];
        foreach ($validated['messages'] as $msg) {
            $messages[] = [
                'role' => $msg['role'],
                'content' => $msg['content'],
            ];
        }

        $payload = [
            'model' => config('cloudflare.default_model'),
            'messages' => $messages,
            'temperature' => isset($cfg['temperature']) ? (float) $cfg['temperature'] : 0.4,
            'reasoning_effort' => (string) ($cfg['reasoningEffort'] ?? config('cloudflare.default_reasoning_effort', 'low')),
        ];

        $simulateSchema = (bool) ($cfg['simulateSatekSchema'] ?? true);
        if ($simulateSchema) {
            $payload['response_format'] = [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'chat_response',
                    'strict' => true,
                    'schema' => [
                        'type' => 'object',
                        'properties' => [
                            'reply' => ['type' => 'string'],
                            'name' => ['type' => ['string', 'null']],
                            'phone' => ['type' => ['string', 'null']],
                            'summary' => ['type' => ['string', 'null']],
                        ],
                        'required' => ['reply', 'name', 'phone', 'summary'],
                        'additionalProperties' => false,
                    ],
                ],
            ];
        }

        $startedAt = hrtime(true);
        $result = $gateway->chatCompletions(
            payload: $payload,
            tokenName: 'admin-fe-simulator',
        );
        $durationMs = (int) max(1, round((hrtime(true) - $startedAt) / 1_000_000));

        if (! $result['ok']) {
            return response()->json([
                'ok' => false,
                'status' => $result['status'],
                'error' => $result['data']['error']['message'] ?? 'Không thể gọi AI lúc này.',
                'key_name' => $result['key_name'] ?? null,
                'duration_ms' => $durationMs,
                'system_prompt' => $systemPrompt,
            ], $result['status'] >= 400 ? $result['status'] : 502);
        }

        $rawContent = (string) ($result['data']['choices'][0]['message']['content'] ?? '');
        $parsed = null;
        $replyText = $rawContent;

        if ($simulateSchema && str_starts_with(trim($rawContent), '{')) {
            $decoded = json_decode(trim($rawContent), true);
            if (is_array($decoded) && array_key_exists('reply', $decoded)) {
                $parsed = $decoded;
                $replyText = is_string($decoded['reply']) ? $decoded['reply'] : $rawContent;
            }
        }

        return response()->json([
            'ok' => true,
            'reply' => $replyText,
            'raw_content' => $rawContent,
            'parsed' => $parsed,
            'key_name' => $result['key_name'] ?? null,
            'model' => $result['data']['model'] ?? config('cloudflare.default_model'),
            'usage' => $result['data']['usage'] ?? null,
            'duration_ms' => $durationMs,
            'system_prompt' => $systemPrompt,
        ]);
    }

    /**
     * Assemble a Satek-compatible structured system prompt from FE BotConfigTab fields, Q&A list, and KB files.
     *
     * @param  array<string, mixed>  $cfg
     */
    public function buildSatekSystemPrompt(array $cfg): string
    {
        $role = trim((string) ($cfg['role'] ?? '')) ?: 'Trợ lý AI';
        $pronoun = trim((string) ($cfg['pronoun'] ?? '')) ?: 'Em/ Anh-Chị (Thân mật, CSKH)';
        $tone = (string) ($cfg['tone'] ?? 'friendly');
        $length = (string) ($cfg['responseLength'] ?? '4');
        $guidance = trim((string) ($cfg['businessGuidance'] ?? ''));
        $useKnowledge = array_key_exists('useKnowledge', $cfg) ? (bool) $cfg['useKnowledge'] : true;
        $useQa = array_key_exists('useQa', $cfg) ? (bool) $cfg['useQa'] : true;
        $fallbackAction = (string) ($cfg['fallbackAction'] ?? 'staff');

        $toneText = match ($tone) {
            'professional' => 'Chuyên nghiệp, chính xác, súc tích',
            'direct' => 'Ngắn gọn, đi thẳng vào vấn đề',
            'consultative' => 'Tư vấn chuyên sâu, phân tích kỹ thuật rõ ràng',
            default => 'Thân thiện, nhiệt tình, ấm áp',
        };

        $lengthText = match ($length) {
            '2' => 'Ngắn gọn (1 - 2 câu)',
            '6' => 'Chi tiết (5 - 6 câu có hướng dẫn từng bước)',
            default => 'Tiêu chuẩn (3 - 4 câu)',
        };

        $fallbackText = match ($fallbackAction) {
            'qa' => 'Nếu không tìm thấy thông tin chính xác, hãy sử dụng câu hỏi thường gặp (Q&A) gần nhất phù hợp để hỗ trợ khách.',
            'info' => 'Nếu không tìm thấy thông tin phù hợp, hãy lịch sự hỏi thêm nhu cầu chi tiết của khách hàng để tư vấn chính xác hơn.',
            default => 'Nếu không tìm thấy thông tin phù hợp, hãy thông báo lịch sự và mời khách chờ nhân viên hỗ trợ liên hệ lại.',
        };

        $sections = [];
        $sections[] = "# VAI TRÒ VÀ ĐỊNH DANH\nBạn là: {$role}.\nCách xưng hô với khách hàng: {$pronoun}.\nPhong cách trả lời: {$toneText}.\nĐộ dài phản hồi mong muốn: {$lengthText}.";

        $ruleLines = ['# QUY TẮC VÀ ĐỊNH DẠNG PHẢN HỒI'];
        $ruleLines[] = $guidance !== ''
            ? "- Hướng dẫn cụ thể: {$guidance}"
            : '- Hướng dẫn cụ thể: Tư vấn đúng tài liệu, không bịa giá hay thông tin chưa niêm yết.';
        $sections[] = implode("\n", $ruleLines);

        $sections[] = "# HÀNH VI KHI KHÔNG TÌM THẤY DỮ LIỆU\n- {$fallbackText}";

        $knownName = trim((string) ($cfg['knownName'] ?? ''));
        $knownPhone = trim((string) ($cfg['knownPhone'] ?? ''));
        if ($knownName !== '' || $knownPhone !== '') {
            $knownLines = ['# THÔNG TIN KHÁCH HÀNG ĐÃ BIẾT'];
            if ($knownName !== '') {
                $knownLines[] = "- Tên khách hàng: {$knownName}";
            }
            if ($knownPhone !== '') {
                $knownLines[] = "- Số điện thoại: {$knownPhone}";
            }
            $sections[] = implode("\n", $knownLines);
        }

        if ($useQa) {
            $qnaRendered = $this->renderQnaBlock($cfg);
            if ($qnaRendered !== '') {
                $sections[] = "# CÂU HỎI THƯỜNG GẶP (Q&A)\n<qna_list>\n{$qnaRendered}\n</qna_list>";
            }
        }

        if ($useKnowledge) {
            $kbRendered = $this->renderKbBlock($cfg);
            if ($kbRendered !== '') {
                $sections[] = "# KHO KIẾN THỨC NGUỒN\n<knowledge_base>\n{$kbRendered}\n</knowledge_base>";
            }
        }

        return implode("\n\n", $sections);
    }

    /**
     * @param  array<string, mixed>  $cfg
     */
    private function renderQnaBlock(array $cfg): string
    {
        if (is_array($cfg['qnaItems'] ?? null) && $cfg['qnaItems'] !== []) {
            $blocks = [];
            foreach ($cfg['qnaItems'] as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $q = trim((string) ($item['question'] ?? ''));
                $a = trim((string) ($item['answer'] ?? ''));
                if ($q === '' || $a === '') {
                    continue;
                }
                $blocks[] = "- Q: {$q}\n  A: {$a}";
            }

            if ($blocks !== []) {
                return implode("\n", $blocks);
            }
        }

        $qnaText = trim((string) ($cfg['qnaText'] ?? ''));
        if ($qnaText === '') {
            return '';
        }

        return trim(preg_replace('/<\/?qna_list>/i', '', $qnaText) ?? $qnaText);
    }

    /**
     * @param  array<string, mixed>  $cfg
     */
    private function renderKbBlock(array $cfg): string
    {
        if (is_array($cfg['kbFiles'] ?? null) && $cfg['kbFiles'] !== []) {
            $blocks = [];
            foreach ($cfg['kbFiles'] as $file) {
                if (! is_array($file)) {
                    continue;
                }
                if (array_key_exists('enabled', $file) && ! $file['enabled']) {
                    continue;
                }
                $name = $this->sanitizeFilename((string) ($file['name'] ?? 'document.txt')) ?: 'document.txt';
                $content = trim((string) ($file['content'] ?? ''));
                if ($content === '') {
                    continue;
                }
                $safeName = str_replace('"', "'", $name);
                $blocks[] = "<file name=\"{$safeName}\">\n{$content}\n</file>";
            }

            if ($blocks !== []) {
                return implode("\n", $blocks);
            }
        }

        $kbText = trim((string) ($cfg['kbText'] ?? ''));
        if ($kbText === '') {
            return '';
        }

        $kbInner = trim(preg_replace('/<\/?knowledge_base>/i', '', $kbText) ?? $kbText);
        if (! str_contains($kbInner, '<file')) {
            $kbInner = "<file name=\"tai_lieu_doanh_nghiep.txt\">\n{$kbInner}\n</file>";
        }

        return $kbInner;
    }

    private function sanitizeFilename(string $raw): string
    {
        $base = trim(basename(str_replace('\\', '/', $raw)));
        $clean = preg_replace('/[^\p{L}\p{N}._\-\s]+/u', '', $base) ?? $base;

        return trim(mb_substr($clean, 0, 160));
    }

    private function extractUploadedFileText(UploadedFile $file, string $ext): string
    {
        $path = $file->getRealPath();
        if (! is_string($path) || $path === '') {
            return '';
        }

        if ($ext === 'docx') {
            return $this->extractDocxText($path);
        }

        $raw = (string) @file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;

        return trim(mb_scrub($raw, 'UTF-8'));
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
}
