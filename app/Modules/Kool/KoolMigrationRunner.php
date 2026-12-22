<?php

namespace App\Modules\Kool;

use App\Support\Audit;
use App\Support\ChatDefaults;
use App\Support\DataReset;
use App\Support\RoleRightsKeeper;
use App\Support\UserLinkKeeper;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ein Lauf der kOOL-Migration – gemeinsam für `php artisan kool:migrate` und Administration → Migration.
 * Alles in einer Transaktion: Ein Fehler oder ein Probelauf hinterlässt keine halben Daten.
 */
class KoolMigrationRunner
{
    /** Tabelle → Entität: behalten beim Leeren ihre ID. */
    private const STABLE = ['people_households' => 'people.household', 'people_persons' => 'people.person', 'people_groups' => 'people.group', 'people_small_groups' => 'people.small_group', 'reservations_reservations' => 'reservations.reservation', 'reservations_resources' => 'reservations.resource'];

    /** Was beim Leeren normalerweise bleibt und nur auf Wunsch auch geleert wird. */
    public const CLEARABLE = ['rights', 'chat', 'channels'];

    /**
     * @param  list<string>  $clear  mit $reset zusätzlich leeren (CLEARABLE): rights = Spezialrechte und Handänderungen an Gruppen, chat = Beiträge und Tickets,
     *                              channels = Kanäle und Kategorien auf den Standard (schliesst chat ein)
     * @return array{run_id: int, ok: bool, dry_run: bool, reset: bool, deleted: int, stats: array<string, array{created: int, updated: int}>, error: ?string}
     */
    public function run(bool $dryRun = false, bool $reset = false, ?int $userId = null, array $clear = []): array
    {
        $reset = $reset && ! $dryRun;
        $clear = $reset ? array_values(array_intersect(self::CLEARABLE, $clear)) : [];
        $clearRights = in_array('rights', $clear, true);
        $clearChannels = in_array('channels', $clear, true);
        $clearChat = $clearChannels || in_array('chat', $clear, true);   // ohne Kanal kann kein Beitrag bestehen
        $deleted = 0;
        $stats = [];
        $runId = $this->startRun($dryRun, $userId);

        try {
            DB::beginTransaction();
            // Von Hand vergebene Rechte an Gruppen und Teams merken: Das Einlesen (und erst recht das Leeren) würde sie überschreiben.
            $groups = $clearRights ? [] : RoleRightsKeeper::snapshot();
            $links = null;
            if ($reset) {
                // Verknüpfungen Konto–Person merken. Personen, Haushalte, Gruppen und Kleingruppen behalten ihre ID, damit auch andere Verweise auf sie gültig bleiben.
                $links = UserLinkKeeper::snapshot();
                $ids = DB::table('core_external_ids')->where('source', KoolPeopleMigration::SOURCE)->whereIn('entity', self::STABLE)->get(['source', 'entity', 'external_id', 'local_id', 'created_at', 'updated_at']);
                $rooms = DB::table('reservations_resources')->get(['id', 'kind', 'floor', 'capacity', 'description']);
                // Auch noch nie benutzte Konten bleiben, wenn sie an einem privaten Chat beteiligt sind (z. B. Empfänger einer Rückfrage)
                $chatUsers = $clearChat ? [] : DB::table('chat_private_members')->distinct()->pluck('user_id')->all();
                $deleted = array_sum(DataReset::run('kool:migrate --reset', $userId, [...UserLinkKeeper::userIds($links), ...$chatUsers], $clearChat ? [] : DataReset::CHAT_TABLES));
                if ($clearRights) {
                    $deleted += DB::table('people_role_rights_kept')->delete();
                }
                if ($clearChannels) {
                    $deleted += ChatDefaults::reset();
                }
                foreach ($ids->chunk(500) as $chunk) {
                    DB::table('core_external_ids')->insert($chunk->map(fn ($r) => (array) $r)->values()->all());
                }
                // Der Importlauf gehört zu den Fachdaten und wurde eben mitgelöscht – neu anlegen.
                $runId = $this->startRun(false, $userId);
            }
            $stats = (new KoolPeopleMigration)->run() + (new KoolEventsMigration)->run();
            $personMap = [];
            if ($links !== null) {
                $l = UserLinkKeeper::restore($links);
                $personMap = $l['map'];
                \App\Modules\Keys\Keys::remapPeople($personMap);
                $stats['user_links'] = ['restored' => $l['restored'], 'kept' => $l['kept']];
                foreach (self::STABLE as $table => $entity) {   // in kOOL nicht mehr vorhanden: Zuordnung aufräumen
                    DB::table('core_external_ids')->where(['source' => KoolPeopleMigration::SOURCE, 'entity' => $entity])->whereNotIn('local_id', DB::table($table)->select('id'))->delete();
                }
            }
            $stats['role_rights'] = RoleRightsKeeper::restore($groups, $personMap);
            if (\App\Modules\Access\AccessGroups::ready()) {
                $stats['access_groups'] = \App\Modules\Access\AccessGroups::resolve();   // hinterlegte Zuordnung: neue Teams berechtigen
            }
            if ($reset) {
                // Von Hand gepflegte Angaben zu den Räumen behalten; kOOL kennt weder Art noch Geschoss und Plätze
                foreach ($rooms as $r) {
                    DB::table('reservations_resources')->where('id', $r->id)->update(['kind' => $r->kind, 'floor' => $r->floor, 'capacity' => $r->capacity] + ($r->description === null ? [] : ['description' => $r->description]));
                }
                // Der Austausch bleibt; Verweise auf Gruppen und Reservationen, die es nicht mehr gibt, lösen
                DB::table('chat_categories')->whereNotNull('moderator_group_id')->whereNotIn('moderator_group_id', DB::table('people_groups')->select('id'))->update(['moderator_group_id' => null]);
                DB::table('chat_private_threads')->whereNotNull('reservation_id')->whereNotIn('reservation_id', DB::table('reservations_reservations')->select('id'))->update(['reservation_id' => null]);
                $stats['chat'] = ['kept' => DB::table('chat_messages')->count() + DB::table('chat_private_messages')->count()];
            }
            // Neue Buchungseinheiten auf Räume aufteilen; bestehende Räume, auch nicht buchbare, bleiben, wie sie sind
            \App\Modules\Reservations\Units::ensureRooms();
            \App\Modules\Reservations\Rooms::forgetMissing();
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
            Audit::log('kool', (string) $runId, 'imported', ['reset' => $reset, 'cleared' => $clear, 'deleted' => $deleted, 'tables' => $stats], $userId);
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
