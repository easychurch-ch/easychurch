<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Security\Finding;
use App\Support\Security\PhpFunctions;
use App\Support\Security\PortChecks;
use App\Support\Security\SecurityCheck;
use App\Support\Security\SecurityChecklist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Administration → System → Sicherheitsprüfung. Auch das Ansehen braucht das Recht admin.system: Die Seite nennt Schwachstellen. */
class SecurityController extends Controller
{
    public function index(): View
    {
        Gate::authorize('admin.system');
        $state = SecurityCheck::state();
        $external = SecurityCheck::external();
        $checklist = SecurityCheck::checklist();
        $count = array_count_values(array_column(SecurityCheck::findings(), 'status'));

        return view('admin.security', [
            'state' => $state, 'external' => $external, 'checklist' => $checklist, 'open' => SecurityChecklist::open($checklist), 'total' => array_sum(array_map('count', $checklist)),
            'count' => array_map(fn ($s) => $count[$s] ?? 0, array_combine(array_keys(Finding::STATUS), array_keys(Finding::STATUS))),
            'hosting' => SecurityCheck::hosting(), 'host' => PortChecks::host(), 'outdated' => SecurityCheck::outdated($state['at']),
            'line' => PhpFunctions::line(),
        ]);
    }

    public function run(): RedirectResponse
    {
        Gate::authorize('admin.system');
        @set_time_limit(180);
        SecurityCheck::run();

        return redirect()->to(route('admin.security').'#automatisch')->with('status', 'Prüfung abgeschlossen.');
    }

    public function external(): RedirectResponse
    {
        Gate::authorize('admin.system');
        if (! PortChecks::host()) {
            return back()->with('error', 'Die Adresse von easychurch (APP_URL) ist nur im internen Netz gültig und lässt sich von aussen nicht prüfen.');
        }
        if (! Cache::add('security.external', 1, 60)) {   // fremde, kostenlose Dienste schonen
            return back()->with('error', 'Bitte eine Minute warten, bevor du nochmals von aussen prüfst.');
        }
        @set_time_limit(120);
        SecurityCheck::runExternal();

        return redirect()->to(route('admin.security').'#aussen')->with('status', 'Prüfung von aussen abgeschlossen.');
    }

    public function hosting(Request $request): RedirectResponse
    {
        Gate::authorize('admin.system');
        $v = $request->validate(['hosting' => ['required', 'in:'.implode(',', array_keys(SecurityChecklist::HOSTING))]])['hosting'];
        SecurityCheck::store('security_hosting', $v);

        return back()->with('status', 'Gespeichert. Bitte die Prüfung neu starten.');
    }

    public function confirm(Request $request): RedirectResponse
    {
        Gate::authorize('admin.system');
        $d = $request->validate(['shown' => ['required', 'array'], 'shown.*' => ['string', 'max:60'], 'done' => ['array'], 'done.*' => ['string', 'max:60'], 'na' => ['array'], 'na.*' => ['string', 'max:60']]);
        // Nur Punkte, die beim Öffnen der Seite angezeigt wurden (die Liste kann sich durch eine neue Prüfung geändert haben)
        $list = array_map(fn ($items) => array_values(array_filter($items, fn ($i) => in_array($i['key'], $d['shown'], true))), SecurityCheck::checklist());
        $n = SecurityChecklist::save($list, $d['done'] ?? [], $d['na'] ?? [], $request->user());

        return redirect()->to(route('admin.security').'#bestaetigen')->with('status', $n === 0 ? 'Nichts geändert.' : ($n === 1 ? '1 Punkt gespeichert.' : "{$n} Punkte gespeichert."));
    }
}
