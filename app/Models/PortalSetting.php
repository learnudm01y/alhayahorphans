<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class PortalSetting extends Model
{
    public const REGISTRATION_CLOSED_KEY = 'registration_closed';

    protected $table = 'portal_settings';

    protected $fillable = ['key', 'value'];

    public static function value(string $key, string $default = ''): string
    {
        if (!Schema::hasTable('portal_settings')) {
            return $default;
        }

        $stored = Cache::rememberForever('portal_setting:' . $key, static function () use ($key) {
            $value = static::query()->where('key', $key)->value('value');
            return $value !== null ? (string) $value : '__missing__';
        });

        return $stored === '__missing__' ? $default : $stored;
    }

    public static function putValue(string $key, string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget('portal_setting:' . $key);
    }

    public static function registrationClosed(): bool
    {
        return static::value(self::REGISTRATION_CLOSED_KEY, '0') === '1';
    }

    public static function setRegistrationClosed(bool $closed): void
    {
        static::putValue(self::REGISTRATION_CLOSED_KEY, $closed ? '1' : '0');
    }
}
