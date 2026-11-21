<?php

namespace App\Console\Commands;

use App\Support\FactoryReset;
use Illuminate\Console\Command;

/** Werkreset auf der Konsole: leeren (Zustand nach der Einrichtung) oder Datenbank löschen (Einrichtung von null). */
class FactoryResetCommand extends Command
{
    protected $signature = 'easychurch:factory-reset {--drop : Alle Tabellen löschen (danach migrate und easychurch:setup)} {--keep-settings : Beim Leeren die Einstellungen behalten} {--force : ohne Rückfrage}';

    protected $description = 'System auf den Werkszustand zurücksetzen';

    public function handle(): int
    {
        $drop = (bool) $this->option('drop');
        if (! $this->option('force') && ! $this->confirm($drop ? 'ALLE Tabellen der Datenbank löschen? Ein Backup wird vorher erstellt.' : 'Alle Daten leeren und auf den Zustand nach der Einrichtung zurücksetzen? Ein Backup wird vorher erstellt.')) {
            return self::FAILURE;
        }
        if ($drop) {
            $r = FactoryReset::drop();
            $this->info("{$r['tables']} Tabellen gelöscht (Backup: {$r['backup']}).");
            $this->line('Neu einrichten: php artisan migrate  und  php artisan easychurch:setup');

            return self::SUCCESS;
        }
        $r = FactoryReset::clear((bool) $this->option('keep-settings'));
        $this->info("{$r['tables']} Tabellen geleert, {$r['rows']} Zeilen entfernt (Backup: {$r['backup']}).");

        return self::SUCCESS;
    }
}
