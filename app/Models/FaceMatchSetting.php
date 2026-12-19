<?php

namespace App\Models;

use App\Support\FaceMatchingSettings;
use Illuminate\Database\Eloquent\Model;

class FaceMatchSetting extends Model
{
    protected $table = 'face_match_settings';

    protected $fillable = ['key', 'value'];

    public static function set(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        FaceMatchingSettings::flush();
    }

    public static function forget(string $key): void
    {
        static::query()->where('key', $key)->delete();
        FaceMatchingSettings::flush();
    }
}
