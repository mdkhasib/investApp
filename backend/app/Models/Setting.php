<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Key / value site settings editable from the admin panel (contact email, API address, app version...).
 */
class Setting extends Model
{
    protected $guarded = [];

    /** @var array<string, string|null>|null */
    private static ?array $cache = null;

    /**
     * @return array<string, string|null>
     */
    public static function values(): array
    {
        if (self::$cache === null) {
            $stored = Schema::hasTable('settings') ? static::query()->pluck('value', 'key')->all() : [];
            self::$cache = array_merge(config('site.defaults', []), array_filter($stored, fn ($v) => $v !== null));
        }

        return self::$cache;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = self::values()[$key] ?? null;

        return ($value === null || $value === '') ? $default : (string) $value;
    }

    public static function put(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        self::$cache = null;
    }

    public static function forget(): void
    {
        self::$cache = null;
    }
}
