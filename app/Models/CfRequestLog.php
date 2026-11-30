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
