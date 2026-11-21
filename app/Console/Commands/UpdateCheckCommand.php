<?php

namespace App\Console\Commands;

use App\Support\UpdateCheck;
use Illuminate\Console\Command;

/** Prüft auf GitHub, ob eine neuere Version freigegeben ist (täglich im Scheduler). */
class UpdateCheckCommand extends Command
{
    protected $signature = 'easychurch:update-check';

    protected $description = 'Prüfen, ob eine neuere Version freigegeben ist';

    public function handle(): int
    {
        $s = UpdateCheck::refresh();
        if ($s['error']) {
            $this->warn($s['error']);

            return self::FAILURE;
        }
        $this->info(UpdateCheck::available() ? "Neue Version verfügbar: {$s['version']} (installiert: ".UpdateCheck::installed().')' : 'Auf dem neuesten Stand ('.UpdateCheck::installed().').');

        return self::SUCCESS;
    }
}
