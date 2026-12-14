<?php

namespace App\Services\Gateway\Stages;

use App\Services\Gateway\GatewayContext;
use App\Services\Gateway\GatewayLogger;
use App\Services\Satek\SatekChatGuardService;

class SecurityAndMediaStage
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
        if (! $context->isSatek()) {
            return null;
        }

        if (config('cloudflare.fast_path_injection_shield', true) && ! empty($context->satekCtx['is_hard_security_attack'])) {
            return $this->refuse(
                $context,
                reasonType: 'security',
                keyLabel: 'shield:injection',
                note: '[SecurityShield fast-path blocked prompt injection / exploit attempt (0 tokens)]',
            );
        }

        if (config('cloudflare.text_only_media_guard', true) && ! empty($context->satekCtx['is_media_only'])) {
            return $this->refuse(
                $context,
                reasonType: 'media',
                keyLabel: 'shield:media',
                note: '[MediaShield fast-path redirected image/file upload on text-only channel (0 tokens)]',
            );
        }

        return null;
    }

    /**
     * @return array{ok: bool, status: int, data: array<string, mixed>, key_name: string}
     */
    private function refuse(GatewayContext $context, string $reasonType, string $keyLabel, string $note): array
    {
        $startedAt = hrtime(true);
        $body = $this->satekGuard->buildFastPathRefusalBody($context->satekCtx, $context->payload, $reasonType);
        $content = is_string($body['choices'][0]['message']['content'] ?? null)
            ? $body['choices'][0]['message']['content']
            : null;
        $durationMs = max(1, GatewayContext::elapsedMs($startedAt));

        $this->logger->record(
            context: $context,
            keyLabel: $keyLabel,
            model: $context->resolvedModel,
            statusCode: 200,
            usage: is_array($body['usage'] ?? null) ? $body['usage'] : null,
            durationMs: $durationMs,
            errorMessage: null,
            responseText: $content,
            reasoningText: $note,
        );

        return [
            'ok' => true,
            'status' => 200,
            'data' => $body,
            'key_name' => $keyLabel,
        ];
    }
}
