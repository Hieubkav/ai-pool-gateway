<?php

namespace App\Services\Gateway;

use App\Models\User;
use App\Models\WidgetClient;

class GatewayContext
{
    /** @var array<string, mixed> */
    public array $upstreamPayload;

    /** @var array<int, mixed>|null */
    public ?array $requestMessages;

    /** @var array<string, mixed> */
    public array $gatekeeperHints = [];

    /** @var array<string, mixed> */
    public array $ragMeta = [
        'compressed' => false,
        'mode' => 'none',
        'original_tokens' => 0,
        'compressed_tokens' => 0,
        'selected_chunks' => 0,
        'selected_qna' => 0,
        'pruned_files' => null,
    ];

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $satekCtx
     */
    public function __construct(
        public array $payload,
        public string $resolvedModel,
        public array $satekCtx,
        public ?User $user = null,
        public ?string $tokenName = null,
        public ?WidgetClient $widgetClient = null,
        public ?string $sessionKey = null,
    ) {
        $this->upstreamPayload = $payload;
        $this->requestMessages = is_array($payload['messages'] ?? null) ? $payload['messages'] : null;
    }

    public function isSatek(): bool
    {
        return ! empty($this->satekCtx['is_satek']);
    }

    public static function elapsedMs(int $startedAtNs): int
    {
        return (int) max(0, round((hrtime(true) - $startedAtNs) / 1_000_000));
    }

    /**
     * @return array{error: array{message: string, type: string, param: null, code: string}}
     */
    public static function openAiError(string $message, string $type, string $code): array
    {
        return [
            'error' => [
                'message' => $message,
                'type' => $type,
                'param' => null,
                'code' => $code,
            ],
        ];
    }
}
