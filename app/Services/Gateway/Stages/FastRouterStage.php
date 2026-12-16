<?php

namespace App\Services\Gateway\Stages;

use App\Services\Gateway\GatewayContext;
use App\Services\Gateway\GatewayLogger;
use App\Services\Satek\SatekFastRouterService;

class FastRouterStage
{
    public function __construct(
        private readonly SatekFastRouterService $fastRouter,
        private readonly GatewayLogger $logger,
    ) {}

    /**
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name: string}|null
     */
    public function handle(GatewayContext $context): ?array
    {
        if (! $context->isSatek()) {
            return null;
        }

        $startedAt = hrtime(true);
        // Deterministic fast-paths already ran in F2 (and re-ran after F3 normalization), so F4 runs the unified 1-call Batch Reranker directly.
        $hints = $this->fastRouter->evaluate($context->payload, $context->satekCtx, runDeterministic: false);
        $context->gatekeeperHints = $hints;

        if (empty($hints['handled']) || ! is_array($hints['body'] ?? null)) {
            return null;
        }

        $durationMs = max(1, GatewayContext::elapsedMs($startedAt));
        $keyLabel = (string) ($hints['route_key'] ?? 'router:fast');
        $body = $hints['body'];
        $content = is_string($body['choices'][0]['message']['content'] ?? null)
            ? $body['choices'][0]['message']['content']
            : null;

        $this->logger->record(
            context: $context,
            keyLabel: $keyLabel,
            model: $context->resolvedModel,
            statusCode: 200,
            usage: is_array($body['usage'] ?? null) ? $body['usage'] : null,
            durationMs: $durationMs,
            errorMessage: null,
            responseText: $content,
            reasoningText: is_string($hints['reason'] ?? null) ? $hints['reason'] : null,
        );

        return [
            'ok' => true,
            'status' => 200,
            'data' => $body,
            'key_name' => $keyLabel,
        ];
    }
}
