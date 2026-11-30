<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CfKey extends Model
{
    protected $fillable = [
        'name',
        'account_id',
        'api_token',
        'is_active',
        'success_count',
        'failure_count',
        'last_used_at',
        'cooldown_until',
        'exhausted_until',
        'last_error_code',
        'last_error_message',
    ];

    protected $hidden = [
        'api_token',
    ];

    protected function casts(): array
    {
        return [
            'api_token' => 'encrypted',
            'is_active' => 'boolean',
            'success_count' => 'integer',
            'failure_count' => 'integer',
            'last_used_at' => 'datetime',
            'cooldown_until' => 'datetime',
            'exhausted_until' => 'datetime',
        ];
    }

    public function requestLogs(): HasMany
    {
        return $this->hasMany(CfRequestLog::class);
    }

    /**
     * Return a masked representation of the API token for safe display.
     */
    public function maskedToken(): string
    {
        return $this->maskValue((string) $this->api_token);
    }

    /**
     * Return a masked representation of the Cloudflare Account ID for safe display.
     */
    public function maskedAccountId(): string
    {
        return $this->maskValue((string) $this->account_id);
    }

    private function maskValue(string $value): string
    {
        if (strlen($value) <= 8) {
            return str_repeat('*', strlen($value));
        }

        return substr($value, 0, 4).'...'.substr($value, -4);
    }
}
