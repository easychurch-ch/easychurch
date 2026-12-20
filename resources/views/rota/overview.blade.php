@php use App\Support\Icon; @endphp
{{--
    Planungsübersicht (wie kOOL): Termine als Spalten, pro Dienst die vorgesehenen Personen als Zeilen.
    Ein Klick auf den Kreis teilt die Person ein oder aus. Rot = abwesend, grün/gelb/grau = Konsensus (Ja/Vielleicht/Nein).
--}}
@php
    $q = fn (array $p = []) => route('rota.index', array_filter(['view' => 'overview', 'm' => $month->format('Y-m'), 'span' => $span !== 3 ? $span : null, 'd' => $selection] + $p));
    $spans = [1 => '1 Monat', 3 => '3 Monate', 6 => '6 Monate', 12 => '1 Jahr'];
    $wd = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
    $evList = collect($events)->values();
    $shown = $duties->filter(fn ($d) => $evList->contains(fn ($e) => in_array($d->id, $e->dutyIds, true)));
    $choosable = $shown;
    if ($selection !== null) { $shown = $shown->filter(fn ($d) => in_array($d->id, $selection, true)); }
    $picked = $duties->whereIn('id', $selection ?? [])->pluck('name');
    $pickLabel = $selection === null ? 'Alle' : ($picked->count() > 2 ? $picked->count().' ausgewählt' : $picked->implode(', '));
    // Einteilungen in der Ansicht: je Dienst und Person, und je Person über alle Dienste
    $perDuty = [];
    $perPerson = [];
    // Vorschläge des Entwurfs: zählen in der Übersicht mit, stehen aber erst nach dem Annehmen im Plan
    $proposed = [];
    $shownEvents = $evList->pluck('id')->flip();
    foreach ($draftSlots as $s) {
        if (isset($shownEvents[$s->event_id])) {
            $proposed[$s->event_id][$s->duty_id][$s->person_id] = true;
            $perDuty[$s->duty_id][$s->person_id] = ($perDuty[$s->duty_id][$s->person_id] ?? 0) + 1;
            $perPerson[$s->person_id] = ($perPerson[$s->person_id] ?? 0) + 1;
        }
    }
    $sameRange = $draft && substr((string) $draft->from_date, 0, 10) === $from->format('Y-m-d') && substr((string) $draft->to_date, 0, 10) === $to->format('Y-m-d');
    $sameDuties = $draft && \App\Modules\Rota\RotaPlanner::draftDuties($draft) === $selection;
    $same = $sameRange && $sameDuties;
    $outside = $draft ? $draftSlots->reject(fn ($s) => isset($shownEvents[$s->event_id]) && ($selection === null || in_array($s->duty_id, $selection, true)))->count() : 0;
    // Automatisch einteilen nur mit 1 bis 5 ausgewählten Diensten (bei «Alle» gesperrt)
    $canPlan = $selection !== null && count($selection) <= \App\Modules\Rota\RotaPlanner::MAX_DUTIES;
    $planHint = 'Wähle mindestens einen Dienst aus, maximal aber '.\App\Modules\Rota\RotaPlanner::MAX_DUTIES.', um die Dienste automatisch zu planen.';
    $rangeFields = '<input type="hidden" name="m" value="'.e($month->format('Y-m')).'"><input type="hidden" name="span" value="'.(int) $span.'">';
    foreach ($selection ?? [] as $id) { $rangeFields .= '<input type="hidden" name="d[]" value="'.e($id).'">'; }
    foreach ($evList as $e) {
        foreach ($e->slots as $dutyId => $slots) {
            foreach ($slots as $s) {
                if ($s['person_id']) {
                    $perDuty[$dutyId][$s['person_id']] = ($perDuty[$dutyId][$s['person_id']] ?? 0) + 1;
                    $perPerson[$s['person_id']] = ($perPerson[$s['person_id']] ?? 0) + 1;
                }
            }
        }
    }
@endphp

<div class="toolbar plan-toolbar">
    <div class="month-nav">
        <a class="btn btn-light btn-icon" href="{{ $q(['m' => $from->copy()->subMonths($span)->format('Y-m')]) }}" aria-label="Zurück">{!! Icon::svg('chev-left', 15) !!}</a>
        <span class="month-label">{{ month_label($from) }}{{ $span > 1 ? ' – '.month_label($to->copy()->subMonth()) : '' }}</span>
        <a class="btn btn-light btn-icon" href="{{ $q(['m' => $from->copy()->addMonths($span)->format('Y-m')]) }}" aria-label="Weiter">{!! Icon::svg('chev-right', 15) !!}</a>
        <a class="btn btn-light btn-xs" href="{{ route('rota.index', ['view' => 'overview']) }}">Heute</a>
    </div>
    <form method="get" action="{{ route('rota.index') }}" class="inline" style="gap:10px">
        <input type="hidden" name="view" value="overview"><input type="hidden" name="m" value="{{ $month->format('Y-m') }}">
        <label class="plan-filter">Zeitraum <select name="span" onchange="this.form.submit()">@foreach ($spans as $k => $l)<option value="{{ $k }}" @selected($span === $k)>{{ $l }}</option>@endforeach</select></label>
        <details class="ov-pick">
            <summary class="btn btn-light">Dienste: <b>{{ $pickLabel }}</b></summary>
            <div class="ov-pick-box">
                @foreach ($choosable as $d)<label class="chk"><input type="checkbox" name="d[]" value="{{ $d->id }}" @checked(in_array($d->id, $selection ?? [], true))> <span>{{ $d->name }}</span></label>@endforeach
                <div class="ov-pick-foot"><button class="btn btn-dark btn-sm">Anzeigen</button> <a class="btn-link" href="{{ route('rota.index', array_filter(['view' => 'overview', 'm' => $month->format('Y-m'), 'span' => $span !== 3 ? $span : null])) }}">Alle</a></div>
            </div>
        </details>
    </form>
    <span class="muted small">{!! Icon::svg('check', 12) !!} Klick auf einen Kreis teilt die Person ein oder aus.</span>
</div>

<script>
    document.addEventListener('click', (e) => document.querySelectorAll('.ov-pick[open]').forEach((d) => { if (! d.contains(e.target)) d.removeAttribute('open'); }));
</script>

<div class="card pad ov-plan">
    <x-help topic="rota-auto" />
    @if (! $draft || ! $same)
        <form method="post" action="{{ route('rota.draft') }}" @if ($draft && $outside) onsubmit="return confirm('Der Entwurf wird an das Angezeigte angepasst. {{ $outside }} Vorschläge ausserhalb werden gelöscht.')" @endif>
            @csrf {!! $rangeFields !!}
            @if ($canPlan)
                <button class="btn btn-dark">{{ $draft ? 'Entwurf anpassen' : 'Automatisch einteilen' }}</button>
            @else
                <span title="{{ $planHint }}"><button type="button" class="btn btn-light" disabled aria-disabled="true">{{ $draft ? 'Entwurf anpassen' : 'Automatisch einteilen' }}</button></span>
            @endif
        </form>
    @endif
    @if ($draft)
        <form method="post" action="{{ route('rota.draft.accept') }}" onsubmit="return confirm('Entwurf annehmen? Die Vorschläge werden in den Plan eingetragen.')">@csrf {!! $rangeFields !!}<button class="btn btn-dark">Entwurf annehmen</button></form>
        <form method="post" action="{{ route('rota.draft.discard') }}" onsubmit="return confirm('Entwurf verwerfen? Alle Vorschläge gehen verloren.')">@csrf @method('delete') {!! $rangeFields !!}<button class="btn">Verwerfen</button></form>
        <span class="small">
            <b>Entwurf</b> {{ dt($draft->from_date)->format('d.m.Y') }} – {{ dt($draft->to_date)->subDay()->format('d.m.Y') }}, {{ $draftSlots->count() }} Vorschläge <span class="ov-dot draft" aria-hidden="true"></span>
            @unless ($same) <span class="muted">– du siehst gerade {{ $sameRange ? 'eine andere Auswahl' : 'einen anderen Zeitraum' }}.</span>@endunless
        </span>
    @else
        @if ($canPlan)
            <span class="muted small">Füllt alle künftigen Termine im angezeigten Zeitraum als Entwurf, für die ausgewählten Dienste ({{ $shown->count() }}). Berücksichtigt Vorgaben pro Monat, Abwesenheiten, «Nein» und bisherige Einsätze.</span>
        @else
            <span class="muted small">{{ $planHint }}</span>
        @endif
    @endif
</div>

@if ($evList->isEmpty())
    <div class="card pad empty">Keine Termine mit Diensten in diesem Zeitraum.</div>
@else
<div class="ov-wrap" data-ov data-toggle="{{ route('rota.toggle') }}">
    @php $planData = ['absent' => (object) $absent, 'consensus' => (object) $consensus]; @endphp
    <table class="ov">
        <thead>
        <tr>
            <th class="ov-corner"></th>
            @foreach ($evList as $e)
                <th class="ov-ev" title="{{ $e->title }} · {{ date('d.m.Y H:i', strtotime($e->starts_at)) }}"><div><b>{{ $e->title }}</b> {{ $wd[(int) date('w', strtotime($e->starts_at))] }} {{ date('d.m.y', strtotime($e->starts_at)) }}</div></th>
            @endforeach
            <th class="ov-ev ov-sum" title="Anzahl Einteilungen je Person in diesem Dienst und Zeitraum"><div>Anzahl Dienste</div></th>
        </tr>
        </thead>
        @foreach ($shown as $d)
            @php $people = $candidates[$d->id] ?? []; @endphp
            <tbody data-duty="{{ $d->id }}">
            <tr class="ov-duty">
                <th class="ov-name">{{ $d->name }}</th>
                @foreach ($evList as $e)
                    @if (in_array($d->id, $e->dutyIds, true))
                        <td class="ov-count" data-count="{{ $e->id }}">{{ count($e->slots[$d->id] ?? []) + count($proposed[$e->id][$d->id] ?? []) }}</td>
                    @else
                        <td class="ov-na" title="Kein Dienst an diesem Termin">⊘</td>
                    @endif
                @endforeach
                <td class="ov-sum" data-duty-sum>{{ array_sum(array_intersect_key($perDuty[$d->id] ?? [], array_flip(array_column($people, 'id')))) }}</td>
            </tr>
            @foreach ($people as $p)
                <tr class="ov-row">
                    <th class="ov-name">
                        <span class="ov-person"><span>{{ $p['name'] }}@if ($p['leader']) <small class="muted">★</small>@endif
                                @php $max = $preferences[$d->id][$p['id']] ?? null; @endphp
                                @if ($max !== null)<small class="ov-pref" title="Vorgabe der Person für diesen Dienst">{{ (int) $max === 0 ? 'Pause' : 'max. '.$max.'×' }}</small>@endif</span>
                            <span class="ov-total" data-total="{{ $p['id'] }}" data-n="{{ $perPerson[$p['id']] ?? 0 }}" title="Dienste dieser Person über alle Dienste im Zeitraum">{{ $perPerson[$p['id']] ?? 0 }}</span></span>
                    </th>
                    @foreach ($evList as $e)
                        @if (in_array($d->id, $e->dutyIds, true))
                            @php
                                $date = substr($e->starts_at, 0, 10);
                                $on = collect($e->slots[$d->id] ?? [])->contains(fn ($s) => $s['person_id'] === $p['id']);
                                $isDraft = ! $on && isset($proposed[$e->id][$d->id][$p['id']]);
                                $abs = collect($absent[$p['id']] ?? [])->first(fn ($a) => $a['from'] <= $date && $a['to'] >= $date);
                                $ans = $consensus[$e->id][$d->id][$p['id']] ?? null;
                            @endphp
                            <td class="ov-cell{{ $abs ? ' abs' : '' }}{{ $ans ? ' c-'.$ans : '' }}"
                                @if ($abs) title="Abwesend{{ $abs['reason'] ? ': '.$abs['reason'] : '' }}" @elseif ($ans) title="Konsensus: {{ ['yes' => 'Ja', 'maybe' => 'Vielleicht', 'no' => 'Nein'][$ans] }}" @endif>
                                <button type="button" class="ov-dot{{ $on ? ' on' : ($isDraft ? ' draft' : '') }}" data-event="{{ $e->id }}" data-duty="{{ $d->id }}" data-person="{{ $p['id'] }}" data-abs="{{ $abs ? 1 : 0 }}"
                                        aria-pressed="{{ $on || $isDraft ? 'true' : 'false' }}" @if ($isDraft) title="Vorschlag aus dem Entwurf – Klick entfernt ihn" @endif aria-label="{{ $p['name'] }}, {{ $e->title }} {{ date('d.m.', strtotime($e->starts_at)) }}"></button>
                            </td>
                        @else
                            <td class="ov-gap"></td>
                        @endif
                    @endforeach
                    <td class="ov-sum" data-row-sum>{{ $perDuty[$d->id][$p['id']] ?? 0 }}</td>
                </tr>
            @endforeach
            </tbody>
        @endforeach
    </table>
</div>
<p class="legend"><span class="ov-key abs"></span> abwesend &nbsp; <span class="ov-key c-yes"></span> Konsensus Ja &nbsp; <span class="ov-key c-maybe"></span> Vielleicht &nbsp; <span class="ov-key c-no"></span> Nein</p>

<script>
    (() => {
        const wrap = document.querySelector('[data-ov]'); if (!wrap) return;
        const csrf = document.querySelector('input[name=_token]')?.value || document.querySelector('meta[name=csrf-token]')?.content;
        wrap.addEventListener('click', async (ev) => {
            const b = ev.target.closest('.ov-dot'); if (!b || b.disabled) return;
            if (b.dataset.abs === '1' && !b.classList.contains('on') && !confirm('Die Person ist an diesem Tag abwesend. Trotzdem einteilen?')) return;
            b.disabled = true;
            try {
                const r = await fetch(wrap.dataset.toggle, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ event_id: b.dataset.event, duty_id: b.dataset.duty, person_id: b.dataset.person }) });
                if (!r.ok) throw new Error();
                const j = await r.json();
                const delta = (j.on ? 1 : 0) - (b.classList.contains('on') || b.classList.contains('draft') ? 1 : 0);
                b.classList.remove('draft'); b.removeAttribute('title');
                const add = (el) => { if (el) el.textContent = Number(el.textContent) + delta; };
                add(b.closest('tr').querySelector('[data-row-sum]')); add(b.closest('tbody').querySelector('[data-duty-sum]'));
                wrap.querySelectorAll('[data-total="' + b.dataset.person + '"]').forEach((t) => { add(t); t.dataset.n = t.textContent; });
                b.classList.toggle('on', j.on); b.setAttribute('aria-pressed', j.on ? 'true' : 'false');
                const c = b.closest('tbody').querySelector('[data-count="' + b.dataset.event + '"]'); if (c) c.textContent = j.count;
            } catch (e) { alert('Das Einteilen hat nicht geklappt.'); }
            b.disabled = false;
        });
    })();
</script>
@endif
