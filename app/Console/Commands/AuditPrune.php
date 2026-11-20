<?php

namespace App\Console\Commands;

use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Protokolleinträge älter als die Aufbewahrung löschen (nachts um 3 Uhr, routes/console.php). Der Lauf wird selbst protokolliert. */
class AuditPrune extends Command
{
    protected $signature = 'audit:prune';

    protected $description = 'Alte Protokolleinträge nach der eingestellten Aufbewahrung löschen';

    public function handle(): int
    {
        $days = Settings::auditRetentionDays();
        if ($days <= 0) {
            $this->info('Aufbewahrung unbegrenzt – nichts gelöscht.');

            return self::SUCCESS;
        }
        $n = DB::table('core_audit_log')->where('created_at', '<', now()->subDays($days))->delete();
        Audit::log('core_audit_log', null, 'purged', ['deleted' => ['from' => null, 'to' => $n], 'days' => ['from' => null, 'to' => $days]]);
        $this->info("{$n} Einträge gelöscht.");

        return self::SUCCESS;
    }
}
