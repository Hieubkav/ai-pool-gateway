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
        'pipeline_trace',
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
            'pipeline_trace' => 'array',
            'status_code' => 'integer',
            'prompt_tokens' => 'integer',
            'completion_tokens' => 'integer',
            'total_tokens' => 'integer',
            'neurons' => 'float',
            'duration_ms' => 'integer',
        ];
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
        ?array $pipelineTrace = null,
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
                'pipeline_trace' => $pipelineTrace !== null ? self::scrubUtf8Array($pipelineTrace) : null,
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
     * Decode structured Satek JSON response (`reply`, `name`, `phone`, `summary`) when present.
     *
     * @return array{reply: string, name: ?string, phone: ?string, summary: ?string}|null
     */
    public function parsedSatekResponse(): ?array
    {
        $decoded = $this->decodeResponseJson();
        if ($decoded === null || ! array_key_exists('reply', $decoded)) {
            return null;
        }

        if (! array_key_exists('name', $decoded) && ! array_key_exists('phone', $decoded) && ! array_key_exists('summary', $decoded)) {
            return null;
        }

        $norm = static function (mixed $value): ?string {
            if (! is_string($value)) {
                return null;
            }
            $trimmed = trim($value);

            return ($trimmed === '' || in_array(strtolower($trimmed), ['null', 'none', 'n/a'], true)) ? null : $trimmed;
        };

        return [
            'reply' => is_string($decoded['reply']) ? trim($decoded['reply']) : (string) $decoded['reply'],
            'name' => $norm($decoded['name'] ?? null),
            'phone' => $norm($decoded['phone'] ?? null),
            'summary' => $norm($decoded['summary'] ?? null),
        ];
    }

    /**
     * Extract clean human-readable reply text for table previews (unwrapping Satek JSON `reply`).
     */
    public function replyPreview(): string
    {
        $decoded = $this->decodeResponseJson();
        if ($decoded !== null && is_string($decoded['reply'] ?? null) && trim($decoded['reply']) !== '') {
            return trim($decoded['reply']);
        }

        return trim((string) ($this->response_text ?? ''));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeResponseJson(): ?array
    {
        $raw = trim((string) ($this->response_text ?? ''));
        if ($raw === '' || ! str_starts_with($raw, '{')) {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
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
            $imageCount = 0;
            foreach ($content as $part) {
                if (is_string($part)) {
                    $parts[] = $part;
                } elseif (is_array($part) && isset($part['text'])) {
                    $parts[] = (string) $part['text'];
                } elseif (is_array($part) && (($part['type'] ?? '') === 'image_url' || isset($part['image_url']))) {
                    $imageCount++;
                }
            }

            $text = trim(implode(' ', $parts));
            if ($text !== '') {
                return $text;
            }

            return $imageCount > 0 ? "[Đính kèm {$imageCount} ảnh]" : '';
        }

        return '';
    }
}
