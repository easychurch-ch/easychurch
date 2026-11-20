<?php

namespace App\Console\Commands;

use App\Support\Audit;
use App\Support\Backup;
use Illuminate\Console\Command;

/** Datenbank-Sicherung (storage/app/backups). Nachts automatisch (routes/console.php). */
class BackupCommand extends Command
{
    protected $signature = 'easychurch:backup {kind=manual : Art, z. B. nightly, manual, pre-migrate}';

    protected $description = 'Datenbank sichern (SQL, gzip)';

    public function handle(): int
    {
        $name = Backup::create((string) $this->argument('kind'));
        Audit::log('system', null, 'backup', ['file' => ['from' => null, 'to' => $name]]);
        $this->info("Backup erstellt: {$name}");

        return self::SUCCESS;
    }
}
