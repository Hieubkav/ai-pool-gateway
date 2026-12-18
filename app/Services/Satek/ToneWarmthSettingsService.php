<?php

declare(strict_types=1);

namespace App\Services\Satek;

use App\Models\GatewaySetting;

/**
 * Single Source of Truth for the "Tone Warmth / Sự ngoan" guard setting (F6 static directive + F7b processor).
 * Persists admin toggles in `gateway_settings` with clean fallback to `config('cloudflare.*')`.
 */
class ToneWarmthSettingsService
{
    public const KEY_ENABLED = 'tone_warmth_enabled';

    public const KEY_MODE = 'tone_warmth_mode';

    public const MODE_BALANCED = 'balanced';

    public const MODE_GENTLE = 'gentle';

    /** @var ?array{enabled: bool, mode: string, has_db_overrides: bool} */
    private ?array $memo = null;

    /**
     * @return array{enabled: bool, mode: string, has_db_overrides: bool}
     */
    public function get(): array
    {
        if ($this->memo !== null) {
            return $this->memo;
        }

        $dbEnabled = GatewaySetting::getValue(self::KEY_ENABLED);
        $dbMode = GatewaySetting::getValue(self::KEY_MODE);

        $enabled = $dbEnabled !== null
            ? filter_var($dbEnabled, FILTER_VALIDATE_BOOL)
            : (bool) config('cloudflare.tone_warmth_enabled', true);

        $rawMode = is_string($dbMode) && trim($dbMode) !== ''
            ? trim($dbMode)
            : (string) config('cloudflare.tone_warmth_mode', self::MODE_BALANCED);

        $mode = in_array($rawMode, [self::MODE_BALANCED, self::MODE_GENTLE], true)
            ? $rawMode
            : self::MODE_BALANCED;

        $this->memo = [
            'enabled' => $enabled,
            'mode' => $mode,
            'has_db_overrides' => $dbEnabled !== null || $dbMode !== null,
        ];

        return $this->memo;
    }

    public function isEnabled(): bool
    {
        return $this->get()['enabled'];
    }

    public function mode(): string
    {
        return $this->get()['mode'];
    }

    /**
     * @param  array{enabled?: bool, mode?: string}  $data
     */
    public function save(array $data): void
    {
        if (array_key_exists('enabled', $data)) {
            GatewaySetting::setValue(self::KEY_ENABLED, $data['enabled'] ? '1' : '0');
        }

        if (isset($data['mode']) && in_array($data['mode'], [self::MODE_BALANCED, self::MODE_GENTLE], true)) {
            GatewaySetting::setValue(self::KEY_MODE, $data['mode']);
        }

        $this->memo = null;
    }

    public function resetToDefaults(): void
    {
        GatewaySetting::forgetValue(self::KEY_ENABLED);
        GatewaySetting::forgetValue(self::KEY_MODE);
        $this->memo = null;
    }

    public function clearMemo(): void
    {
        $this->memo = null;
    }
}
