<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Throwable;

class GatewaySetting extends Model
{
    protected $table = 'gateway_settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'key',
        'value',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        if (! self::hasTable()) {
            return $default;
        }

        try {
            $row = self::query()->find($key);

            return $row ? $row->value : $default;
        } catch (Throwable) {
            return $default;
        }
    }

    public static function setValue(string $key, ?string $value): void
    {
        if (! self::hasTable()) {
            return;
        }

        self::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value]
        );
    }

    public static function forgetValue(string $key): void
    {
        if (! self::hasTable()) {
            return;
        }

        self::query()->where('key', $key)->delete();
    }

    private static function hasTable(): bool
    {
        try {
            return Schema::hasTable('gateway_settings');
        } catch (Throwable) {
            return false;
        }
    }
}
