<?php

namespace App\Http\Controllers\Rota;

use App\Http\Controllers\Controller;
use App\Modules\Rota\RotaSwaps;
use App\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Dienstbörse: Ersatz suchen, übernehmen, abtauschen (Regeln und Mails in RotaSwaps). */
class SwapController extends Controller
{
    public function index(Request $request): View
    {
        $me = RotaSwaps::personOf($request->user());
        $manage = Gate::allows('rota.write');
        $requests = $me ? RotaSwaps::forPerson($me->id) : collect();
        foreach ($requests as $r) {
            $r->offers = RotaSwaps::offers($r, $me->id);
        }
        $mine = $me ? RotaSwaps::byPerson($me->id) : collect();
        $shown = $requests->pluck('id')->merge($mine->pluck('id'))->all();

        return view('rota.swaps', [
            'me' => $me, 'requests' => $requests->sortBy(fn ($r) => $r->answer === 'no' ? 1 : 0)->values(), 'mine' => $mine, 'manage' => $manage,
            'others' => $manage ? RotaSwaps::allOpen()->whereNotIn('id', $shown)->values() : collect(),
            'done' => $manage ? RotaSwaps::done(null) : ($me ? RotaSwaps::done($me->id) : collect()),
        ]);
    }

    /** «Ersatz suchen» bei einem eigenen Dienst. */
    public function create(Request $request, string $slot): View|RedirectResponse
    {
        $me = $this->me($request);
        $s = RotaSwaps::ownSlot($slot, $me->id) ?? abort(404);
        if (isset(RotaSwaps::openBySlot($me->id)[$slot])) {
            return redirect()->route('rota.swaps');
        }
        $people = RotaSwaps::recipients($s, $me->id);

        return view('rota.swap-new', ['slot' => $s, 'people' => $people,
            'swapDates' => RotaSwaps::swapSlots($me->id, trim("{$me->first_name} {$me->last_name}"), $s->duty_id, $s->event_id, array_keys($people['ask']))->unique('event_id')->values()]);
    }

    public function store(Request $request, string $slot): RedirectResponse
    {
        $this->refuseImpersonation();
        $me = $this->me($request);
        $d = $request->validate(['note' => ['nullable', 'string', 'max:300'], 'swap' => ['nullable', 'boolean'], 'events' => ['nullable', 'array', 'max:400'], 'events.*' => ['uuid']]);
        $r = RotaSwaps::ask($me, $slot, trim((string) ($d['note'] ?? '')), $request->boolean('swap') ? array_values($d['events'] ?? []) : null);

        return redirect()->route('rota.swaps')->with($r['ok'] ? 'status' : 'error', $r['message']);
    }

    public function take(Request $request, string $id): RedirectResponse
    {
        $this->refuseImpersonation();
        $me = $this->asked($request, $id);
        $d = $request->validate(['swap' => ['nullable', 'boolean'], 'offer' => ['nullable', 'required_if_accepted:swap', 'uuid']], ['offer.required_if_accepted' => 'Bitte wähle den Dienst, den du abtauschen möchtest.']);
        $r = RotaSwaps::take($me, $id, $request->boolean('swap') ? $d['offer'] : null);

        return redirect()->route('rota.swaps')->with($r['ok'] ? 'status' : 'error', $r['message']);
    }

    public function decline(Request $request, string $id): RedirectResponse
    {
        $this->refuseImpersonation();
        RotaSwaps::decline($this->asked($request, $id), $id);

        return redirect()->route('rota.swaps')->with('status', 'Danke für deine Antwort.');
    }

    /** Zurückziehen: die anfragende Person oder wer den Dienstplan macht. */
    public function cancel(Request $request, string $id): RedirectResponse
    {
        $swap = RotaSwaps::find($id) ?? abort(404);
        abort_unless($swap->person_id === RotaSwaps::personOf($request->user())?->id || Gate::allows('rota.write'), 404);
        $ok = RotaSwaps::cancel($id);

        return redirect()->route('rota.swaps')->with($ok ? 'status' : 'error', $ok ? 'Anfrage zurückgezogen. Die Einteilung bleibt bestehen.' : 'Diese Anfrage ist schon erledigt.');
    }

    private function me(Request $request): object
    {
        return RotaSwaps::personOf($request->user()) ?? abort(404);
    }

    /** Nur Angefragte dürfen antworten. */
    private function asked(Request $request, string $id): object
    {
        $me = $this->me($request);
        abort_unless(DB::table('rota_swap_people')->where(['swap_id' => $id, 'person_id' => $me->id])->exists(), 404);

        return $me;
    }

    private function refuseImpersonation(): void
    {
        if (Impersonation::impersonatorId()) {
            abort(403, 'Mit angenommener Identität antwortest du nicht im Namen anderer.');
        }
    }
}
