<?php

namespace App\Modules\Kool;

use App\Support\Audit;
use App\Support\DataReset;
use App\Support\RoleRightsKeeper;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ein Lauf der kOOL-Migration – gemeinsam für `php artisan kool:migrate` und Administration → Migration.
 * Alles in einer Transaktion: Ein Fehler oder ein Probelauf hinterlässt keine halben Daten.
 */
class KoolMigrationRunner
{
    /**
     * @return array{run_id: int, ok: bool, dry_run: bool, reset: bool, deleted: int, stats: array<string, array{created: int, updated: int}>, error: ?string}
     */
    public function run(bool $dryRun = false, bool $reset = false, ?int $userId = null): array
    {
        $reset = $reset && ! $dryRun;
        $deleted = 0;
        $stats = [];
        $runId = $this->startRun($dryRun, $userId);

        try {
            DB::beginTransaction();
            $keep = null;
            if ($reset) {
                // Spezialrechte (Rollen-Gruppen) merken: Gruppen sind Fachdaten und werden mitgeleert, die Rechte sollen aber bleiben.
                $keep = RoleRightsKeeper::snapshot();
                $deleted = array_sum(DataReset::run('kool:migrate --reset', $userId));
                // Der Importlauf gehört zu den Fachdaten und wurde eben mitgelöscht – neu anlegen.
                $runId = $this->startRun(false, $userId);
            }
            $stats = (new KoolPeopleMigration)->run() + (new KoolEventsMigration)->run();
            if ($keep !== null) {
                $r = RoleRightsKeeper::restore($keep);
                $stats['role_rights'] = ['restored' => $r['restored'], 'kept' => $r['kept']];
            }
            // Regeln der Standardrollen auf alle Personen anwenden: Stufen bestehender Konten setzen (Konten entstehen erst bei der Anmeldung)
            \App\Support\LevelRules::syncAll();
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            // Nach dem Rollback ist ein beim Zurücksetzen neu angelegter Lauf weg – Fehler trotzdem festhalten.
            DB::table('core_import_runs')->updateOrInsert(['id' => $runId], [
                'source' => KoolPeopleMigration::SOURCE, 'user_id' => $userId, 'status' => 'failed', 'dry_run' => $dryRun,
                'error' => mb_substr($e->getMessage(), 0, 1000), 'started_at' => now(), 'finished_at' => now(),
            ]);

            return ['run_id' => $runId, 'ok' => false, 'dry_run' => $dryRun, 'reset' => $reset, 'deleted' => 0, 'stats' => [], 'error' => $e->getMessage()];
        }

        DB::table('core_import_runs')->updateOrInsert(['id' => $runId], [
            'source' => KoolPeopleMigration::SOURCE, 'user_id' => $userId, 'status' => 'done', 'dry_run' => $dryRun,
            'stats' => json_encode(['deleted' => $deleted, 'tables' => $stats]), 'finished_at' => now(),
        ]);
        if (! $dryRun) {
            Audit::log('kool', (string) $runId, 'imported', ['reset' => $reset, 'deleted' => $deleted, 'tables' => $stats], $userId);
        }

        return ['run_id' => $runId, 'ok' => true, 'dry_run' => $dryRun, 'reset' => $reset, 'deleted' => $deleted, 'stats' => $stats, 'error' => null];
    }

    private function startRun(bool $dryRun, ?int $userId): int
    {
        return DB::table('core_import_runs')->insertGetId([
            'source' => KoolPeopleMigration::SOURCE, 'user_id' => $userId, 'status' => 'running', 'dry_run' => $dryRun, 'started_at' => now(),
        ]);
    }
}
