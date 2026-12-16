<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Cloudflare\CfKeyPoolService;
use App\Services\Cloudflare\CloudflareAiClient;
use App\Services\Cloudflare\PoolKey;
use Illuminate\Http\JsonResponse;

class PoolController extends Controller
{
    public function models(CloudflareAiClient $client): JsonResponse
    {
        $defaultModel = $client->resolveModel(null);

        return response()->json([
            'object' => 'list',
            'data' => [
                [
                    'id' => $defaultModel,
                    'object' => 'model',
                    'owned_by' => 'cloudflare-workers-ai',
                    'default' => true,
                ],
                [
                    'id' => 'gpt-oss-120b',
                    'object' => 'model',
                    'owned_by' => 'cloudflare-workers-ai',
                    'alias_for' => $defaultModel,
                ],
            ],
        ]);
    }

    public function status(CfKeyPoolService $pool): JsonResponse
    {
        $keys = $pool->allKeys();

        $summary = [
            'total' => $keys->count(),
            'active' => 0,
            'cooldown' => 0,
            'exhausted' => 0,
            'disabled' => 0,
        ];

        $items = $keys->map(function (PoolKey $key) use ($pool, &$summary): array {
            $status = $pool->statusOf($key);
            $stats = $pool->statsOf($key);
            $usage = $pool->usageOf($key);

            if (array_key_exists($status, $summary)) {
                $summary[$status]++;
            }

            return [
                'id' => $key->id,
                'provider' => $key->provider,
                'source' => $key->source,
                'name' => $key->name,
                'account_id_masked' => $key->maskedAccountId(),
                'token_masked' => $key->maskedToken(),
                'status' => $status,
                'success_count' => $stats['success_count'],
                'failure_count' => $stats['failure_count'],
                'unit' => $usage['unit'],
                'used' => $usage['used'],
                'limit' => $usage['limit'],
                'tokens_used' => $usage['tokens_used'],
                'tokens_limit' => $usage['tokens_limit'],
                'neurons_used' => $usage['neurons_used'],
                'neurons_limit' => $usage['neurons_limit'],
                'cost_usd' => $usage['cost_usd'] ?? 0.0,
                'cost_vnd' => $usage['cost_vnd'] ?? 0,
                'budget_usd' => $usage['budget_usd'] ?? 0.0,
                'budget_vnd' => $usage['budget_vnd'] ?? 0,
                'remaining_vnd' => $usage['remaining_vnd'] ?? 0,
                'usage_percent' => $usage['percent'],
                'usage_state' => $usage['state'],
                'last_used_at' => $stats['last_used_at'],
                'last_error_code' => $stats['last_error_code'],
            ];
        });

        return response()->json([
            'default_model' => config('cloudflare.default_model'),
            'cache_store' => config('cloudflare.cache_store') ?: config('cache.default'),
            'summary' => $summary,
            'pool_usage' => $pool->poolUsageSummary(),
            'keys' => $items,
        ]);
    }
}
