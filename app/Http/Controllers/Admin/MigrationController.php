<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Kool\KoolMigrationRunner;
use App\Modules\Kool\KoolPeopleMigration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Throwable;

/**
 * Administration → Migration: Personen und Haushalte direkt aus der kOOL-Datenbank übernehmen
 * (dieselbe Funktion wie `php artisan kool:migrate`). Zugang zur kOOL-Datenbank aus .kooldb.cnf.
 */
class MigrationController extends Controller
{
    /** Ziel-Tabellen mit Anzeigenamen (Reihenfolge der Migration). */
    public const TABLES = [
        'people_households' => 'Haushalte',
        'people_persons' => 'Personen',
        'people_addresses' => 'Adressen',
        'people_contacts' => 'Kontakte',
        'people_relationships' => 'Beziehungen',
        'keys_keys' => 'Schlüssel',
        'keys_assignments' => 'Schlüssel bei Personen',
        'events_groups' => 'Termingruppen',
        'events_events' => 'Termine',
        'reservations_resources' => 'Räume & Material',
        'reservations_reservations' => 'Reservationen',
        'rota_duties' => 'Dienste',
        'rota_slots' => 'Einteilungen',
    ];

    /** Bestätigungswort für „vorher leeren“. */
    public const CONFIRM_WORD = 'LEEREN';

    public function index(): View
    {
        $local = [];
        foreach (self::TABLES as $table => $label) {
            $q = DB::table($table);
            $local[$table] = [
                'label' => $label,
                'total' => $q->count(),
                'active' => in_array($table, ['people_households', 'people_persons'], true) ? DB::table($table)->whereNull('deleted_at')->count() : null,
            ];
        }

        $runs = DB::table('core_import_runs as r')
            ->leftJoin('users as u', 'u.id', '=', 'r.user_id')
            ->where('r.source', KoolPeopleMigration::SOURCE)->whereNull('r.profile_id')
            ->orderByDesc('r.id')->limit(15)
            ->get(['r.*', 'u.name as user_name'])
            ->map(function ($r) {
                $s = json_decode((string) $r->stats, true) ?: [];
                $r->tables = $s['tables'] ?? $s; // ältere Läufe: Tabellen direkt
                $r->deleted = $s['deleted'] ?? 0;

                return $r;
            });

        return view('admin.migration', [
            'source' => $this->source(),
            'local' => $local,
            'runs' => $runs,
            'tables' => self::TABLES,
            'confirmWord' => self::CONFIRM_WORD,
            'resetOnDeploy' => config('easychurch.reset_on_deploy'),
        ]);
    }

    public function run(Request $request, KoolMigrationRunner $runner): RedirectResponse
    {
        $data = $request->validate([
            'mode' => ['required', 'in:dry,run'],
            'reset' => ['nullable', 'boolean'],
            'clear' => ['nullable', 'array'],
            'clear.*' => ['in:'.implode(',', KoolMigrationRunner::CLEARABLE)],
            'confirm' => ['nullable', 'string'],
        ]);
        $dry = $data['mode'] === 'dry';
        $reset = ! $dry && (bool) ($data['reset'] ?? false);
        if ($reset && trim((string) ($data['confirm'] ?? '')) !== self::CONFIRM_WORD) {
            return back()->withInput()->withErrors(['confirm' => 'Zum Leeren bitte „'.self::CONFIRM_WORD.'“ eintippen.']);
        }

        @set_time_limit(600);
        $result = $runner->run($dry, $reset, $request->user()->id, $data['clear'] ?? []);

        return redirect()->route('admin.migration')->with('result', $result);
    }

    /** Verbindung zur kOOL-Datenbank prüfen und Mengen lesen (ohne Zugangsdaten anzuzeigen). */
    private function source(): array
    {
        $cfg = config('database.connections.kool');
        $info = ['configured' => ! empty($cfg['host']) && ! empty($cfg['database']), 'host' => $cfg['host'] ?? null, 'database' => $cfg['database'] ?? null];
        if (! $info['configured']) {
            return $info + ['ok' => false, 'error' => 'Keine kOOL-Datenbank eingetragen (.kooldb.cnf fehlt oder ist unvollständig).'];
        }
        try {
            $db = DB::connection('kool');
            $leute = $db->table('ko_leute');

            return $info + [
                'ok' => true,
                'version' => $db->selectOne('select version() v')->v,
                'households' => $db->table('ko_familie')->count(),
                'people' => $leute->count(),
                'peopleActive' => $db->table('ko_leute')->where('deleted', '0')->count(),
            ];
        } catch (Throwable $e) {
            return $info + ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}
