<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SimulatorProfile;
use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Simulator\PhpRagLabService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RagLabAdminController extends Controller
{
    public function test(Request $request, PhpRagLabService $lab, CfKeyPoolService $pool): JsonResponse
    {
        $validated = $request->validate([
            'profile_id' => ['nullable', 'integer'],
            'custom_kb' => ['nullable', 'string', 'max:200000'],
            'question' => ['required', 'string', 'max:3000'],
            'engine' => ['nullable', 'string', 'in:php,php_bge_m3'],
            'max_chunks' => ['nullable', 'integer', 'min:1', 'max:8'],
            'max_qna' => ['nullable', 'integer', 'min:1', 'max:8'],
            'history' => ['nullable', 'array', 'max:16'],
            'history.*.role' => ['required_with:history', 'string', 'in:user,assistant'],
            'history.*.content' => ['required_with:history', 'string', 'max:1500'],
        ]);

        $customKb = trim((string) ($validated['custom_kb'] ?? ''));
        $sourceLabel = 'Custom KB';

        if ($customKb !== '') {
            $systemPrompt = $lab->buildCustomSystemPrompt($customKb);
        } else {
            $profile = ! empty($validated['profile_id'])
                ? SimulatorProfile::query()->find((int) $validated['profile_id'])
                : SimulatorProfile::query()->latest('updated_at')->latest('id')->first();

            if (! $profile) {
                return response()->json([
                    'ok' => false,
                    'message' => 'Không tìm thấy hồ sơ KB để kiểm thử. Hãy chọn hồ sơ hoặc dán nội dung KB tùy chỉnh.',
                ], 422);
            }

            $sourceLabel = (string) $profile->name;
            $systemPrompt = $lab->buildProfileSystemPrompt($profile);
        }

        $history = [];
        foreach ((array) ($validated['history'] ?? []) as $turn) {
            if (is_array($turn)) {
                $history[] = [
                    'role' => (string) ($turn['role'] ?? 'user'),
                    'content' => (string) ($turn['content'] ?? ''),
                ];
            }
        }

        $engine = (string) ($validated['engine'] ?? 'php');
        $result = $lab->inspectQuery(
            $systemPrompt,
            (string) $validated['question'],
            $history,
            (int) ($validated['max_chunks'] ?? 3),
            (int) ($validated['max_qna'] ?? 2),
            $engine,
        );
        $result['source_label'] = $sourceLabel;
        $result['pool_usage'] = $pool->poolUsageSummary();

        return response()->json($result);
    }

    public function benchmark(PhpRagLabService $lab): JsonResponse
    {
        return response()->json($lab->runStressBenchmark50Chunks());
    }
}
