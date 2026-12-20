<?php

namespace App\Console\Commands;

use App\Support\Plugins\PluginCatalog;
use App\Support\Plugins\Plugins;
use Illuminate\Console\Command;

/** Offizielle Plugins neu lesen und für alle installierten Plugins die neueste Version nachsehen (täglich im Scheduler). */
class PluginCheckCommand extends Command
{
    protected $signature = 'easychurch:plugin-check';

    protected $description = 'Offizielle Plugins und neue Versionen installierter Plugins prüfen';

    public function handle(): int
    {
        if (! Plugins::ready()) {
            $this->warn('Die Datenbank-Anpassung für Plugins fehlt.');

            return self::FAILURE;
        }
        $s = PluginCatalog::refresh();
        if ($s['error']) {
            $this->warn('Offizielle Plugins: '.$s['error']);
        }
        foreach (Plugins::all() as $p) {
            $official = PluginCatalog::repoFor($p->id);
            if (! $official || strcasecmp((string) Plugins::updateRepo($p), $official) !== 0) {
                Plugins::checkLatest($p);   // eigene Quelle; die offizielle hat refresh() schon eingetragen
            }
        }
        foreach (Plugins::all() as $p) {
            $this->line("{$p->id}: {$p->version}".(($v = Plugins::updateAvailable($p)) ? " → {$v} verfügbar" : ''));
        }

        return $s['error'] ? self::FAILURE : self::SUCCESS;
    }
}
