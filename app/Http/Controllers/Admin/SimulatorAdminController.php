<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Cloudflare\CfGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SimulatorAdminController extends Controller
{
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
            'config.kbText' => ['nullable', 'string', 'max:40000'],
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
     * Assemble a Satek-compatible structured system prompt from FE BotConfigTab fields.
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
        if ($guidance !== '') {
            $ruleLines[] = "- Hướng dẫn cụ thể: {$guidance}";
        } else {
            $ruleLines[] = '- Hướng dẫn cụ thể: Tư vấn đúng tài liệu, không bịa giá hay thông tin chưa niêm yết.';
        }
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

        $qnaText = trim((string) ($cfg['qnaText'] ?? ''));
        if ($useQa && $qnaText !== '') {
            $qnaInner = preg_replace('/<\/?qna_list>/i', '', $qnaText) ?? $qnaText;
            $sections[] = "# CÂU HỎI THƯỜNG GẶP (Q&A)\n<qna_list>\n".trim($qnaInner)."\n</qna_list>";
        }

        $kbText = trim((string) ($cfg['kbText'] ?? ''));
        if ($useKnowledge && $kbText !== '') {
            $kbInner = trim(preg_replace('/<\/?knowledge_base>/i', '', $kbText) ?? $kbText);
            if (! str_contains($kbInner, '<file')) {
                $kbInner = "<file name=\"tai_lieu_doanh_nghiep.txt\">\n{$kbInner}\n</file>";
            }
            $sections[] = "# KHO KIẾN THỨC NGUỒN\n<knowledge_base>\n{$kbInner}\n</knowledge_base>";
        }

        return implode("\n\n", $sections);
    }
}
