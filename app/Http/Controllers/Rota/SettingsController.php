<?php

namespace App\Http\Controllers\Rota;

use App\Http\Controllers\Controller;
use App\Modules\Rota\RotaRepo;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Einstellungen Dienstplan: «Benutzer» (nur für mich: Startansicht, Namensformat, Sortierung) und «Global» (für alle:
 * Hinweistext und Darstellung im Konsensus, iCal-Rückblick). Global ändern darf, wer Einstellungen verwalten darf.
 */
class SettingsController extends Controller
{
    public const VIEWS = ['public' => 'Öffentlicher Dienstplan', 'edit' => 'Einteilen', 'overview' => 'Planungsübersicht', 'mine' => 'Meine Dienste'];

    public const FORMATS = ['full' => 'Vorname Nachname (Anna Muster)', 'short' => 'Vorname N. (Anna M.)', 'initial' => 'V. Nachname (A. Muster)'];

    public function show(Request $request): View
    {
        return view('rota.settings', [
            'prefs' => RotaRepo::prefs(), 'canGlobal' => Gate::allows('admin.settings'), 'tab' => $request->query('tab') === 'global' ? 'global' : 'user',
            'global' => [
                'consensus_description' => (string) Settings::get('rota', 'consensus_description', ''),
                'consensus_counts' => (string) Settings::get('rota', 'consensus_counts', 'count'),
                'ical_past_days' => (int) Settings::get('rota', 'ical_past_days', 30),
            ],
            'views' => array_filter(self::VIEWS, fn ($l, $k) => $k === 'public' || $k === 'mine' || Gate::allows('rota.write'), ARRAY_FILTER_USE_BOTH), 'formats' => self::FORMATS,
        ]);
    }

    public function saveUser(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'default_view' => ['required', 'in:'.implode(',', array_keys(self::VIEWS))], 'name_format' => ['required', 'in:'.implode(',', array_keys(self::FORMATS))], 'person_sort' => ['required', 'in:first,last'],
        ]);
        if (in_array($d['default_view'], ['edit', 'overview'], true) && ! Gate::allows('rota.write')) {
            $d['default_view'] = 'public';
        }
        Settings::set('rota', 'user.'.$request->user()->id, $d);

        return redirect()->route('rota.settings')->with('status', 'Deine Einstellungen sind gespeichert.');
    }

    public function saveGlobal(Request $request): RedirectResponse
    {
        Gate::authorize('admin.settings');
        $d = $request->validate([
            'consensus_description' => ['nullable', 'string', 'max:2000'], 'consensus_counts' => ['required', 'in:none,count,names'], 'ical_past_days' => ['required', 'in:0,30,90,365'],
        ]);
        Settings::set('rota', 'consensus_description', trim((string) ($d['consensus_description'] ?? '')));
        Settings::set('rota', 'consensus_counts', $d['consensus_counts']);
        Settings::set('rota', 'ical_past_days', (int) $d['ical_past_days']);

        return redirect()->route('rota.settings', ['tab' => 'global'])->with('status', 'Globale Einstellungen gespeichert.');
    }
}
