<?php

namespace App\Console\Commands;

use App\Support\LocalAdmin;
use Illuminate\Console\Command;

/** Eingebauten Administrator aus easychurch.cnf anlegen (Passwort nur beim ersten Mal oder mit --reset-password). */
class EasychurchSetup extends Command
{
    protected $signature = 'easychurch:setup {--reset-password : Passwort des Admins auf den Wert aus easychurch.cnf zurücksetzen}';

    protected $description = 'Eingebauten Administrator aus easychurch.cnf anlegen';

    public function handle(): int
    {
        $result = LocalAdmin::ensure((bool) $this->option('reset-password'));
        $this->info(match ($result) {
            'created' => 'Administrator angelegt.',
            'reset' => 'Passwort des Administrators zurückgesetzt.',
            'exists' => 'Administrator ist bereits vorhanden.',
            'no-password' => 'Kein admin_password in easychurch.cnf – nichts angelegt.',
        });

        return self::SUCCESS;
    }
}
