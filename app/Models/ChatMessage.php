<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatMessage extends Model
{
    protected $fillable = [
        'chat_id',
        'role',
        'content',
        'files',
        'user_id',
        'token_used',
    ];

    protected function casts(): array
    {
        return [
            'files' => 'array',
            'user_id' => 'integer',
            'token_used' => 'integer',
        ];
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(Chat::class);
    }

    /**
     * Format message payload matching Satek ChatMessageTransformer output.
     *
     * @return array<string, mixed>
     */
    public function toApiArray(?Chat $chat = null): array
    {
        $resolvedChat = $chat ?? $this->chat;

        return [
            'object' => 'ChatMessage',
            'id' => $this->id,
            'chat_id' => $this->chat_id,
            'role' => $this->role,
            'content' => (string) ($this->content ?? ''),
            'files' => is_array($this->files) ? $this->files : [],
            'user_id' => $this->user_id,
            'token_used' => (int) $this->token_used,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'user' => null,
            'chat' => $resolvedChat ? ['data' => $resolvedChat->toApiArray()] : null,
        ];
    }
}
