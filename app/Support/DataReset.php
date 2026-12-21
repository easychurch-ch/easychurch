<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Fachdaten leeren (Tabellenklasse „data“, config/tables.php). Konfiguration, Konten und Protokoll bleiben.
 * Grundlage für reset_on_deploy und `php artisan kool:migrate --reset`.
 */
class DataReset
{
    /** @return list<string> */
    public static function dataTables(): array
    {
        return array_keys(array_filter(config('tables'), fn ($c) => $c === 'data'));
    }

    /** Tabellen in der Datenbank ohne Klasse in config/tables.php. @return list<string> */
    public static function unclassified(): array
    {
        $tables = array_map(fn ($t) => $t['name'], Schema::getTables());

        return array_values(array_diff($tables, array_keys(config('tables'))));
    }

    /**
     * @param  list<int>  $keepUserIds  still angelegte Konten, die trotzdem bleiben (Migration: mit einer Person verknüpft)
     * @return array<string, int> gelöschte Zeilen je Tabelle
     */
    public static function run(string $reason, ?int $userId = null, array $keepUserIds = []): array
    {
        if ($missing = self::unclassified()) {
            throw new RuntimeException('Tabellen ohne Klasse in config/tables.php: '.implode(', ', $missing));
        }
        $deleted = [];
        Schema::withoutForeignKeyConstraints(function () use (&$deleted, $keepUserIds) {
            foreach (self::dataTables() as $table) {
                if (Schema::hasTable($table)) {
                    $deleted[$table] = DB::table($table)->count();
                    DB::table($table)->delete();
                }
            }
            // Konten, die eine Regel still angelegt hat und die noch niemand benutzt: gehören zu den Personen und gehen mit ihnen
            DB::table('users')->where('auto_created', true)->where('is_local', false)->whereNull('password')->whereNull('oidc_sub')->whereNotIn('id', $keepUserIds)->delete();
        });
        Audit::log('data', null, 'reset', ['reason' => $reason, 'rows' => $deleted], $userId);

        return $deleted;
    }
}
