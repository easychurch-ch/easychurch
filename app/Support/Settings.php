<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Einstellungen der Instanz (core_settings: namespace + key → JSON), wie in myChurchPortal.
 * Schlüssel nie umbenennen (Rückwärtskompatibilität).
 */
class Settings
{
    public const CORE = 'core';

    public const DESIGN = 'design';

    /** @var array<string, mixed> pro Request */
    private static array $cache = [];

    public static function get(string $namespace, string $key, mixed $default = null): mixed
    {
        $k = "{$namespace}.{$key}";
        if (! array_key_exists($k, self::$cache)) {
            try {
                $v = DB::table('core_settings')->where(['namespace' => $namespace, 'key' => $key])->value('value');
                self::$cache[$k] = $v === null ? null : json_decode($v, true);
            } catch (Throwable) {
                self::$cache[$k] = null; // Datenbank noch nicht migriert
            }
        }

        return self::$cache[$k] ?? $default;
    }

    public static function set(string $namespace, string $key, mixed $value, ?int $userId = null, bool $sensitive = false): void
    {
        $before = self::get($namespace, $key);
        DB::table('core_settings')->updateOrInsert(
            ['namespace' => $namespace, 'key' => $key],
            ['value' => json_encode($value, JSON_UNESCAPED_UNICODE), 'updated_by' => $userId ?? auth()->id(), 'updated_at' => now(), 'created_at' => now()],
        );
        self::$cache["{$namespace}.{$key}"] = $value;
        Audit::log('core_setting', "{$namespace}.{$key}", 'updated',
            ['value' => $sensitive ? ['from' => '***', 'to' => '***'] : ['from' => $before, 'to' => $value]], $userId);
    }

    public static function flush(): void
    {
        self::$cache = [];
    }

    /** Name der Instanz: Einstellung „Name der Gemeinde“, sonst EASYCHURCH_SITE_NAME aus der .env (Standard: easychurch). */
    public static function congregationName(): string
    {
        return (string) (self::get(self::CORE, 'congregation_name') ?: config('easychurch.site_name'));
    }

    /** Protokoll-Aufbewahrung in Tagen (0 = unbegrenzt). */
    public static function auditRetentionDays(): int
    {
        return (int) self::get(self::CORE, 'audit_retention_days', 0);
    }

    /** @return array{active: bool, text: string} */
    public static function maintenance(): array
    {
        return ['active' => (bool) self::get(self::CORE, 'maintenance', false), 'text' => (string) self::get(self::CORE, 'maintenance_text', '')];
    }
}
