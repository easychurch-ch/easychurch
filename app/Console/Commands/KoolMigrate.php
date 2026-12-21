<?php

namespace App\Console\Commands;

use App\Modules\Kool\KoolMigrationRunner;
use Illuminate\Console\Command;

/**
 * Migration direkt aus einer kOOL-Datenbank (.kooldb.cnf). Wiederholbar: kOOL-IDs werden zugeordnet,
 * ein zweiter Lauf aktualisiert. Mit --reset werden vorher alle Fachdaten geleert (Testumgebung).
 * Dieselbe Funktion gibt es in der Administration → Migration.
 */
class KoolMigrate extends Command
{
    protected $signature = 'kool:migrate
        {--reset : Fachdaten vorher leeren (Konfiguration und Konten bleiben)}
        {--dry-run : Nur prüfen, nichts speichern}';

    protected $description = 'Personen und Haushalte direkt aus der kOOL-Datenbank übernehmen';

    public function handle(KoolMigrationRunner $runner): int
    {
        $r = $runner->run((bool) $this->option('dry-run'), (bool) $this->option('reset'));
        if (! $r['ok']) {
            $this->error('Migration fehlgeschlagen: '.$r['error']);

            return self::FAILURE;
        }
        if ($r['reset']) {
            $this->line("Fachdaten geleert: {$r['deleted']} Zeilen");
        }
        $stats = $r['stats'];
        $warnings = $stats['log_warnings']['created'] ?? 0;
        $links = $stats['user_links'] ?? null;
        $rights = $stats['role_rights'] ?? null;
        unset($stats['log_warnings'], $stats['user_links'], $stats['role_rights']);
        $this->table(['Tabelle', 'neu', 'aktualisiert'], array_map(
            fn ($t, $s) => [$t, $s['created'], $s['updated']], array_keys($stats), $stats,
        ));
        if ($rights) {
            $this->line("Spezialrechte: {$rights['restored']} erhalten, {$rights['kept']} ohne passende Gruppe");
        }
        if ($links) {
            $this->line("Benutzer: {$links['restored']} wieder mit ihrer Person verknüpft, {$links['kept']} ohne passende Person");
        }
        if ($warnings > 0) {
            $this->warn("{$warnings} Angaben nicht übernommen – siehe storage/logs/kool-migration.log");
        }
        $this->info($r['dry_run'] ? 'Probelauf – nichts gespeichert.' : 'Migration abgeschlossen.');

        return self::SUCCESS;
    }
}
