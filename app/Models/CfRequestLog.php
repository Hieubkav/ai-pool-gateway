<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CfRequestLog extends Model
{
    protected $fillable = [
        'user_id',
        'widget_client_id',
        'token_name',
        'cf_key_id',
        'cf_key_label',
        'model',
        'request_messages',
        'response_text',
        'reasoning_text',
        'status_code',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'neurons',
        'duration_ms',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'request_messages' => 'array',
            'status_code' => 'integer',
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'total_tokens' => 'integer',
            'neurons' => 'float',
            'duration_ms' => 'integer',
        ];
    }

    public function cfKey(): BelongsTo
    {
        return $this->belongsTo(CfKey::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function widgetClient(): BelongsTo
    {
        return $this->belongsTo(WidgetClient::class);
    }

    /**
     * Persist a gateway execution log honoring request/content logging toggles.
     *
     * @param  array<string, mixed>|null  $usage
     * @param  array<int, mixed>|null  $requestMessages
     */
    public static function recordGatewayCall(
        ?User $user,
        ?WidgetClient $widgetClient,
        ?string $tokenName,
        ?int $cfKeyId,
        ?string $cfKeyLabel,
        string $model,
        int $statusCode,
        ?array $usage,
        int $durationMs,
        ?string $errorMessage,
        ?array $requestMessages = null,
        ?string $responseText = null,
        ?string $reasoningText = null,
    ): void {
        if (! config('cloudflare.log_requests', true)) {
            return;
        }

        $storeContent = (bool) config('cloudflare.log_content', true);

        try {
            self::create([
                'user_id' => $user?->id,
                'widget_client_id' => $widgetClient?->id,
                'token_name' => self::scrubUtf8($tokenName),
                'cf_key_id' => $cfKeyId,
                'cf_key_label' => self::scrubUtf8($cfKeyLabel),
                'model' => self::scrubUtf8($model) ?? 'unknown',
                'request_messages' => $storeContent ? self::scrubUtf8Array($requestMessages) : null,
                'response_text' => $storeContent ? self::scrubUtf8($responseText) : null,
                'reasoning_text' => $storeContent ? self::scrubUtf8($reasoningText) : null,
                'status_code' => $statusCode,
                'prompt_tokens' => isset($usage['prompt_tokens']) ? (int) $usage['prompt_tokens'] : null,
                'completion_tokens' => isset($usage['completion_tokens']) ? (int) $usage['completion_tokens'] : null,
                'total_tokens' => isset($usage['total_tokens']) ? (int) $usage['total_tokens'] : null,
                'neurons' => is_numeric($usage['neurons'] ?? null) ? (float) $usage['neurons'] : null,
                'duration_ms' => $durationMs,
                'error_message' => $errorMessage ? mb_substr((string) self::scrubUtf8($errorMessage), 0, 2000) : null,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function scrubUtf8(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return mb_scrub($value, 'UTF-8');
    }

    /**
     * @param  array<int, mixed>|null  $items
     * @return array<int, mixed>|null
     */
    private static function scrubUtf8Array(?array $items): ?array
    {
        if ($items === null) {
            return null;
        }

        array_walk_recursive($items, static function (mixed &$item): void {
            if (is_string($item)) {
                $item = mb_scrub($item, 'UTF-8');
            }
        });

        return $items;
    }

    /**
     * Extract the most recent user message text for compact log previews.
     */
    public function latestUserPrompt(): string
    {
        $messages = $this->request_messages;
        if (! is_array($messages) || $messages === []) {
            return '';
        }

        for ($i = count($messages) - 1; $i >= 0; $i--) {
            $msg = $messages[$i] ?? null;
            if (! is_array($msg)) {
                continue;
            }
            if (($msg['role'] ?? '') === 'user') {
                return $this->flattenContent($msg['content'] ?? '');
            }
        }

        $first = $messages[0] ?? [];

        return is_array($first) ? $this->flattenContent($first['content'] ?? '') : '';
    }

    private function flattenContent(mixed $content): string
    {
        if (is_string($content)) {
            return trim($content);
        }

        if (is_array($content)) {
            $parts = [];
            foreach ($content as $part) {
                if (is_string($part)) {
                    $parts[] = $part;
                } elseif (is_array($part) && isset($part['text'])) {
                    $parts[] = (string) $part['text'];
                }
            }

            return trim(implode(' ', $parts));
        }

        return '';
    }
}
