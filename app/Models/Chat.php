<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Chat extends Model
{
    protected $fillable = [
        'widget_client_id',
        'name',
        'phone',
        'bot',
        'summary',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'bot' => 'boolean',
            'user_id' => 'integer',
        ];
    }

    public function widgetClient(): BelongsTo
    {
        return $this->belongsTo(WidgetClient::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    /**
     * Format chat payload matching Satek ChatTransformer output.
     *
     * @return array<string, mixed>
     */
    public function toApiArray(): array
    {
        return [
            'object' => 'Chat',
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'bot' => (bool) $this->bot,
            'summary' => $this->summary,
            'user_id' => $this->user_id,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
