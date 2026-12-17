<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Gateway\GatewayRulesInspectorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RulesAdminController extends Controller
{
    public function test(
        Request $request,
        GatewayRulesInspectorService $inspector,
        CfKeyPoolService $pool,
    ): JsonResponse {
        $validated = $request->validate([
            'message' => ['nullable', 'string', 'max:5000'],
            'has_media' => ['nullable', 'boolean'],
        ]);

        $message = (string) ($validated['message'] ?? '');
        $hasMedia = (bool) ($validated['has_media'] ?? false);

        if (trim($message) === '' && ! $hasMedia) {
            return response()->json([
                'ok' => false,
                'message' => 'Vui lòng nhập nội dung câu hỏi hoặc bật giả lập đính kèm ảnh/tệp.',
            ], 422);
        }

        return response()->json(
            $inspector->testInput($message, $hasMedia, $pool->isProdLunaMode())
        );
    }
}
