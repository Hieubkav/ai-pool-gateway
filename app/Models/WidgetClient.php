<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class WidgetClient extends Model
{
    protected $fillable = [
        'name',
        'site_code',
        'allowed_domains',
        'allow_localhost',
        'bot_name',
        'welcome_message',
        'placeholder_text',
        'primary_color',
        'position',
        'system_prompt',
        'reasoning_effort',
        'daily_limit',
        'is_active',
        'request_count',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'allow_localhost' => 'boolean',
            'daily_limit' => 'integer',
            'is_active' => 'boolean',
            'request_count' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    public static function generateSiteCode(): string
    {
        return 'cw_live_'.Str::random(24);
    }

    public function requestLogs(): HasMany
    {
        return $this->hasMany(CfRequestLog::class);
    }

    /**
     * Check whether the browser Origin or Referer host is permitted for this widget client.
     */
    public function isOriginAllowed(?string $origin, ?string $referer): bool
    {
        $host = $this->extractHost($origin) ?? $this->extractHost($referer);

        $patterns = $this->parsedDomainPatterns();

        if (in_array('*', $patterns, true)) {
            return true;
        }

        if ($host === null) {
            return false;
        }

        if ($this->allow_localhost && in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return true;
        }

        foreach ($patterns as $pattern) {
            if ($pattern === $host) {
                return true;
            }

            if (str_starts_with($pattern, '*.')) {
                $base = substr($pattern, 2);
                if ($host === $base || str_ends_with($host, '.'.$base)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function parsedDomainPatterns(): array
    {
        $raw = preg_split('/[\r\n,]+/', (string) $this->allowed_domains) ?: [];

        $patterns = [];
        foreach ($raw as $entry) {
            $clean = strtolower(trim($entry));
            if ($clean === '') {
                continue;
            }

            if (str_contains($clean, '://')) {
                $parsed = parse_url($clean, PHP_URL_HOST);
                $clean = is_string($parsed) ? strtolower($parsed) : $clean;
            }

            $clean = preg_replace('/:\d+$/', '', $clean) ?? $clean;

            if ($clean !== '') {
                $patterns[] = $clean;
            }
        }

        return array_values(array_unique($patterns));
    }

    private function extractHost(?string $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $host = parse_url(trim($url), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower($host) : null;
    }
}
