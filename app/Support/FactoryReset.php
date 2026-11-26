<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Werkreset: System auf den Zustand nach der ersten Einrichtung zurücksetzen.
 *
 *  - clear: alle Tabellen leeren (ausser migrations). Behalten werden der eingebaute Administrator (mit gehashtem Passwort,
 *    da das Klartext-Passwort in der .env nach dem ersten Login geleert wird) und auf Wunsch die Einstellungen
 *    (SSO-Anbieter, Name der Gemeinde, Design, Logo). Danach ist keine Einrichtung nötig.
 *  - drop: alle Tabellen löschen. Danach `php artisan migrate` und `php artisan easychurch:setup` – Einrichtung von null.
 *
 * Vorher wird immer ein Backup («pre-reset») erstellt; Backups bleiben erhalten.
 */
class FactoryReset
{
    public const CONFIRM_WORD = 'ZURÜCKSETZEN';

    /** Tabellen, die beim Leeren nie angefasst werden. */
    private const KEEP_TABLES = ['migrations'];

    /** @return list<string> Tabellen, die beim Leeren geleert werden */
    public static function clearableTables(bool $keepSettings): array
    {
        $names = array_map(fn ($t) => $t['name'], Schema::getTables());
        $keep = array_merge(self::KEEP_TABLES, $keepSettings ? ['core_settings'] : []);

        return array_values(array_diff($names, $keep));
    }

    /**
     * @return array{backup: string, tables: int, rows: int}
     */
    public static function clear(bool $keepSettings): array
    {
        $backup = Backup::create('pre-reset');

        $admins = DB::table('users')->where('is_local', true)->get()->map(fn ($u) => (array) $u)->all();
        $logo = (string) Settings::get(Settings::CORE, 'logo', '');

        $rows = 0;
        $tables = self::clearableTables($keepSettings);
        Schema::withoutForeignKeyConstraints(function () use ($tables, &$rows) {
            foreach ($tables as $table) {
                $rows += DB::table($table)->count();
                DB::table($table)->truncate();
            }
        });

        foreach ($admins as $admin) {
            DB::table('users')->insert($admin);
        }
        LevelRules::seedDefaults();
        LevelMatrix::seedDefaults();   // Stand nach der Einrichtung: sonst sähe niemand ausser dem Administrator Menü und Felder
        if (! $keepSettings && $logo !== '' && is_file(public_path('uploads/'.$logo))) {
            @unlink(public_path('uploads/'.$logo));
        }
        if (! $admins) {
            LocalAdmin::ensure();
        }

        Settings::flush();
        Todos::flush();
        Audit::log('system', null, 'factory_reset', ['mode' => ['from' => null, 'to' => $keepSettings ? 'clear_keep_settings' : 'clear'], 'rows' => ['from' => null, 'to' => $rows], 'backup' => ['from' => null, 'to' => $backup]], null);

        return ['backup' => $backup, 'tables' => count($tables), 'rows' => $rows];
    }

    /** @return array{backup: string, tables: int} */
    public static function drop(): array
    {
        $backup = Backup::create('pre-reset');
        $tables = count(Schema::getTables());
        Schema::dropAllTables();
        $dir = public_path('uploads');
        if (is_dir($dir)) {
            File::cleanDirectory($dir);
        }

        return ['backup' => $backup, 'tables' => $tables];
    }
}
