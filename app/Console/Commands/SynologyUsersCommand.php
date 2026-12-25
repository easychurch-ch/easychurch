<?php

namespace App\Console\Commands;

use App\Support\SynologyUsers;
use Illuminate\Console\Command;

/** Liest die Benutzer der Synology und ihre letzten Logins ein (täglich im Scheduler). Ohne eingetragenes DSM-Konto passiert nichts. */
class SynologyUsersCommand extends Command
{
    protected $signature = 'easychurch:synology-users';

    protected $description = 'Benutzer der Synology mit letztem Login einlesen';

    public function handle(): int
    {
        if (! SynologyUsers::configured()) {
            $this->info('Kein DSM-Konto eingetragen, nichts zu tun.');

            return self::SUCCESS;
        }
        $s = SynologyUsers::sync(3600);   // nachts darf die Suche in den persönlichen Ordnern länger dauern
        if ($error = $s['error'] ?? $s['log_error'] ?? $s['home_error']) {
            $this->warn($error);

            return self::FAILURE;
        }
        $this->info('Synology-Benutzer eingelesen.');

        return self::SUCCESS;
    }
}
