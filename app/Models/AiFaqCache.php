<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiFaqCache extends Model
{
    protected $table = 'ai_faq_caches';

    protected $fillable = [
        'kb_hash',
        'language',
        'question_hash',
        'question_raw',
        'question_normalized',
        'question_tokens',
        'reply_clean',
        'topic',
        'hit_count',
        'last_hit_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'question_tokens' => 'array',
            'hit_count' => 'integer',
            'last_hit_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
