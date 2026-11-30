<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChatCompletionRequest;
use App\Services\Cloudflare\CfGatewayService;
use Illuminate\Http\JsonResponse;

class ChatCompletionController extends Controller
{
    public function store(ChatCompletionRequest $request, CfGatewayService $gateway): JsonResponse
    {
        $validated = $request->validated();

        if (! empty($validated['stream'])) {
            return response()->json([
                'error' => [
                    'message' => 'Streaming (stream=true) is not supported on this endpoint; omit stream or set stream=false.',
                    'type' => 'invalid_request_error',
                    'param' => 'stream',
                    'code' => 'unsupported_stream',
                ],
            ], 422);
        }

        $user = $request->user();
        $tokenName = $user?->currentAccessToken()?->name;

        $result = $gateway->chatCompletions($validated, $user, $tokenName);

        $response = response()->json($result['data'], $result['status']);

        if (! empty($result['key_name'])) {
            $response->header('X-CF-Pool-Key', $result['key_name']);
        }

        return $response;
    }
}
