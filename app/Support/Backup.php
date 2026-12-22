<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/**
 * Datenbank-Sicherung als SQL (gzip) in storage/app/backups – ohne externes mysqldump,
 * damit es lokal (Laragon), auf dem Server und im Container gleich funktioniert.
 * Fehlt PHP die Erweiterung zlib (z. B. Synology Web Station ohne aktivierte Erweiterung), wird eine reine .sql-Datei geschrieben.
 * Wiederherstellen: `gunzip -c datei.sql.gz | mysql …` (bzw. `mysql … < datei.sql`) oder `php artisan easychurch:restore` (folgt).
 */
class Backup
{
    public const KEEP = 14; // je Art (nightly, manual, pre-…) so viele behalten

    public static function dir(): string
    {
        return storage_path('app/backups');
    }

    /** @return string Dateiname */
    public static function create(string $kind = 'manual', ?bool $gzip = null): string
    {
        $gzip ??= function_exists('gzopen');
        File::ensureDirectoryExists(self::dir());
        $kind = preg_replace('/[^a-z0-9-]/', '', strtolower($kind)) ?: 'manual';
        $name = "{$kind}-".now()->format('Y-m-d-His').($gzip ? '.sql.gz' : '.sql');
        $file = self::dir().DIRECTORY_SEPARATOR.$name;
        $gz = $gzip ? gzopen($file, 'wb6') : fopen($file, 'wb');
        $write = $gzip ? 'gzwrite' : 'fwrite';
        $pdo = DB::connection()->getPdo();
        $buffered = constant(defined('Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') ? 'Pdo\Mysql::ATTR_USE_BUFFERED_QUERY' : 'PDO::MYSQL_ATTR_USE_BUFFERED_QUERY');
        $write($gz, "-- easychurch Backup {$name}\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");

        foreach (Schema::getTables() as $t) {
            $table = $t['name'];
            $create = (array) DB::selectOne("SHOW CREATE TABLE `{$table}`");
            $write($gz, "DROP TABLE IF EXISTS `{$table}`;\n".array_values($create)[1].";\n\n");
            $pdo->setAttribute($buffered, false);   // Zeile für Zeile vom Server: Bilder und PDFs dürfen den Speicher nicht füllen
            try {
                foreach (DB::table($table)->cursor() as $row) {
                    $values = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), (array) $row);
                    $write($gz, "INSERT INTO `{$table}` VALUES (".implode(',', $values).");\n");
                }
            } finally {
                $pdo->setAttribute($buffered, true);
            }
            $write($gz, "\n");
        }
        $write($gz, "SET FOREIGN_KEY_CHECKS=1;\n");
        $gzip ? gzclose($gz) : fclose($gz);
        self::prune($kind);

        return $name;
    }

    /** @return list<array{name: string, size: int, time: int}> neueste zuerst */
    public static function list(): array
    {
        $files = is_dir(self::dir()) ? glob(self::dir().DIRECTORY_SEPARATOR.'*.sql{,.gz}', GLOB_BRACE) : [];
        $out = array_map(fn ($f) => ['name' => basename($f), 'size' => filesize($f), 'time' => filemtime($f)], $files ?: []);
        usort($out, fn ($a, $b) => $b['time'] <=> $a['time']);

        return $out;
    }

    public static function path(string $name): ?string
    {
        $p = self::dir().DIRECTORY_SEPARATOR.basename($name);

        return preg_match('/^[a-z0-9-]+-\d{4}-\d{2}-\d{2}-\d{6}\.sql(\.gz)?$/', basename($name)) && is_file($p) ? $p : null;
    }

    private static function prune(string $kind): void
    {
        $mine = array_values(array_filter(self::list(), fn ($b) => str_starts_with($b['name'], "{$kind}-")));
        foreach (array_slice($mine, self::KEEP) as $old) {
            @unlink(self::dir().DIRECTORY_SEPARATOR.$old['name']);
        }
    }
}
