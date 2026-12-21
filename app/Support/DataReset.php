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
    /** Beiträge, Ideen, Tickets und private Unterhaltungen: bleiben bei der Migration, ausser man wählt sie zum Leeren aus. */
    public const CHAT_TABLES = ['chat_messages', 'chat_votes', 'chat_mentions', 'chat_ticket_counters', 'chat_private_threads', 'chat_private_members', 'chat_private_messages'];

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
     * @param  list<string>  $keepTables  Tabellen, die nicht geleert werden
     * @return array<string, int> gelöschte Zeilen je Tabelle
     */
    public static function run(string $reason, ?int $userId = null, array $keepUserIds = [], array $keepTables = []): array
    {
        if ($missing = self::unclassified()) {
            throw new RuntimeException('Tabellen ohne Klasse in config/tables.php: '.implode(', ', $missing));
        }
        $deleted = [];
        Schema::withoutForeignKeyConstraints(function () use (&$deleted, $keepTables) {
            foreach (array_diff(self::dataTables(), $keepTables) as $table) {
                if (Schema::hasTable($table)) {
                    $deleted[$table] = DB::table($table)->count();
                    DB::table($table)->delete();
                }
            }
        });
        // Konten, die eine Regel still angelegt hat und die noch niemand benutzt: gehören zu den Personen und gehen mit ihnen
        DB::table('users')->where('auto_created', true)->where('is_local', false)->whereNull('password')->whereNull('oidc_sub')->whereNotIn('id', $keepUserIds)->delete();
        Audit::log('data', null, 'reset', ['reason' => $reason, 'rows' => $deleted], $userId);

        return $deleted;
    }
}
