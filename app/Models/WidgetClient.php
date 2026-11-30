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
        'widget_id',
        'allowed_domains',
        'allow_localhost',
        'bot_name',
        'welcome_message',
        'placeholder_text',
        'primary_color',
        'position',
        'chatbox_config',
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
            'chatbox_config' => 'array',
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

    public function chats(): HasMany
    {
        return $this->hasMany(Chat::class);
    }

    /**
     * Resolve the public widget identifier exposed in embed scripts.
     */
    public function resolvedWidgetId(): string
    {
        $configured = trim((string) $this->widget_id);
        if ($configured !== '') {
            return $configured;
        }

        $slug = Str::slug($this->name);

        return $slug !== '' ? $slug : 'widget-'.$this->id;
    }

    /**
     * Normalized default Satek chatbox payload compatible with CDN mapChatboxToWidgetConfig.
     *
     * @return array<string, mixed>
     */
    public static function defaultChatboxConfig(): array
    {
        return [
            'brandColor' => '#3b82f6',
            'secondaryColor' => '#8b5cf6',
            'headerColor' => '#1e293b',
            'position' => 'bottom_right',
            'assistantName' => 'Trợ lý AI',
            'avatarUrl' => '',
            'welcomeMessage' => 'Xin chào! Tôi có thể giúp gì cho bạn hôm nay?',
            'subtitle' => 'Sẵn sàng hỗ trợ 24/7',
            'inputPlaceholder' => 'Nhập câu hỏi của bạn...',
            'tooltipText' => 'Bạn cần tư vấn? Chat ngay với AI!',
            'tooltipDelaySeconds' => 5,
            'bottom' => 20,
            'left' => 20,
            'right' => 20,
            'suggestions' => [],
            'autoOpenAfter5s' => false,
            'persistSession' => true,
            'zalo' => '',
            'messenger' => '',
            'aiErrorBehavior' => 'phone',
            'aiErrorMessage' => 'Hiện trợ lý AI chưa trả lời được. Bạn vui lòng để lại số điện thoại, nhân viên sẽ liên hệ lại.',
            'showSearch' => false,
            'autoResumeBot' => false,
            'autoResumeBotMinutes' => 5,
            'showSenderLabels' => true,
            'staffLabel' => 'Nhân viên tư vấn',
        ];
    }

    /**
     * Build merged Satek-compatible chatbox configuration for /v1/shared/chats/config and /admin.
     *
     * @return array<string, mixed>
     */
    public function resolvedChatboxConfig(): array
    {
        $stored = is_array($this->chatbox_config) ? $this->chatbox_config : [];
        $legacyPosition = $this->position === 'bottom-left' ? 'bottom_left' : 'bottom_right';

        $merged = array_merge(
            self::defaultChatboxConfig(),
            [
                'brandColor' => $this->primary_color ?: '#3b82f6',
                'position' => $legacyPosition,
                'assistantName' => $this->bot_name ?: 'Trợ lý AI',
                'welcomeMessage' => $this->welcome_message ?: 'Xin chào! Tôi có thể giúp gì cho bạn hôm nay?',
                'inputPlaceholder' => $this->placeholder_text ?: 'Nhập câu hỏi của bạn...',
            ],
            $stored,
        );

        $merged['suggestions'] = array_values(array_filter(
            array_map(fn ($item) => is_string($item) ? trim($item) : '', (array) ($merged['suggestions'] ?? [])),
            fn (string $item) => $item !== '',
        ));
        $merged['tooltipDelaySeconds'] = max(0, (int) ($merged['tooltipDelaySeconds'] ?? 10));
        $merged['bottom'] = max(0, (int) ($merged['bottom'] ?? 20));
        $merged['left'] = max(0, (int) ($merged['left'] ?? 20));
        $merged['right'] = max(0, (int) ($merged['right'] ?? 20));
        $merged['autoOpenAfter5s'] = (bool) ($merged['autoOpenAfter5s'] ?? false);
        $merged['persistSession'] = array_key_exists('persistSession', $merged) ? (bool) $merged['persistSession'] : true;
        $merged['showSearch'] = (bool) ($merged['showSearch'] ?? false);
        $merged['autoResumeBot'] = (bool) ($merged['autoResumeBot'] ?? false);
        $merged['autoResumeBotMinutes'] = max(1, (int) ($merged['autoResumeBotMinutes'] ?? 5));
        $merged['showSenderLabels'] = array_key_exists('showSenderLabels', $merged) ? (bool) $merged['showSenderLabels'] : true;
        $merged['aiErrorBehavior'] = ($merged['aiErrorBehavior'] ?? 'phone') === 'message' ? 'message' : 'phone';
        $merged['position'] = ($merged['position'] ?? 'bottom_right') === 'bottom_left' ? 'bottom_left' : 'bottom_right';

        return $merged;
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

        $hostVariants = [$host];
        if (str_starts_with($host, 'www.')) {
            $hostVariants[] = substr($host, 4);
        } else {
            $hostVariants[] = 'www.'.$host;
        }

        foreach ($patterns as $pattern) {
            foreach ($hostVariants as $candidate) {
                if ($pattern === $candidate) {
                    return true;
                }

                if (str_starts_with($pattern, '*.')) {
                    $base = substr($pattern, 2);
                    if ($candidate === $base || str_ends_with($candidate, '.'.$base)) {
                        return true;
                    }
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
