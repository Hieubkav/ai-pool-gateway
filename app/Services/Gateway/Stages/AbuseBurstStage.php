<?php

namespace App\Services\Gateway\Stages;

use App\Services\Gateway\GatewayContext;
use App\Services\Gateway\GatewayLogger;
use App\Services\Satek\SatekChatGuardService;

class AbuseBurstStage
{
    public function __construct(
        private readonly SatekChatGuardService $satekGuard,
        private readonly GatewayLogger $logger,
    ) {}

    /**
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name: string}|null
     */
    public function handle(GatewayContext $context): ?array
    {
        $tenantScope = $context->sessionKey ?: ($context->widgetClient ? 'widget:'.$context->widgetClient->id : $context->tokenName);
        if (! $this->satekGuard->isAbuseBurst($tenantScope, $context->satekCtx)) {
            return null;
        }

        $startedAt = hrtime(true);
        $body = $this->satekGuard->buildFastPathRefusalBody($context->satekCtx, $context->payload, 'abuse');
        $content = is_string($body['choices'][0]['message']['content'] ?? null)
            ? $body['choices'][0]['message']['content']
            : null;
        $durationMs = max(1, GatewayContext::elapsedMs($startedAt));

        $context->addTrace('F1', 'Tầng 1', 'Chặn 0ms (Hack / Quá dài / Spam / Chỉ ảnh)', 'blocked', $durationMs, 0, 0.0, 'Abuse Burst Shield', 'Phát hiện spam lặp lại liên tục → chặn ngay 0 tok', [
            'shield' => 'shield:abuse',
        ]);

        $this->logger->record(
            context: $context,
            keyLabel: 'shield:abuse',
            model: $context->resolvedModel,
            statusCode: 200,
            usage: is_array($body['usage'] ?? null) ? $body['usage'] : null,
            durationMs: $durationMs,
            errorMessage: null,
            responseText: $content,
            reasoningText: '[AbuseShield blocked repeated duplicate spam burst (0 tokens)]',
        );

        return [
            'ok' => true,
            'status' => 200,
            'data' => $body,
            'key_name' => 'shield:abuse',
        ];
    }
}
