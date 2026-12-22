@php use App\Support\Icon; @endphp
{{--
    Planungsansicht «Einteilen»: Termine mit ihren Diensten (links), rechts pro Dienst die vorgesehenen Personen.
    Personen per Drag & Drop (oder Klick auf den markierten Termin) einteilen. Rot = an diesem Tag abwesend, «!» = am selben Tag schon in einem anderen Dienst eingeplant.
    Variablen: $month, $duties, $events, $groups, $candidates, $dutyTeams, $absent, $planned
--}}
@php
    $mm = $month->format('Y-m');
    $planData = [
        'absent' => (object) $absent, 'planned' => (object) $planned, 'consensus' => (object) $consensus,
        'assign' => route('rota.assign'), 'month' => $mm,
    ];
    $json = json_encode($planData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    $dutiesInPlan = $duties->filter(fn ($d) => collect($events)->contains(fn ($e) => in_array($d->id, $e->dutyIds, true)) || ! empty($candidates[$d->id]));
    $wd = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
@endphp

@error('rota')<div class="flash flash-err" role="alert">{{ $message }}</div>@enderror

<div class="toolbar plan-toolbar">
    <div class="month-nav">
        <a class="btn btn-light btn-icon" href="{{ route('rota.index', ['view' => 'edit', 'm' => $month->copy()->subMonth()->format('Y-m')]) }}" aria-label="Vorheriger Monat">{!! Icon::svg('chev-left', 15) !!}</a>
        <span class="month-label">{{ month_label($month) }}</span>
        <a class="btn btn-light btn-icon" href="{{ route('rota.index', ['view' => 'edit', 'm' => $month->copy()->addMonth()->format('Y-m')]) }}" aria-label="Nächster Monat">{!! Icon::svg('chev-right', 15) !!}</a>
        <a class="btn btn-light btn-xs" href="{{ route('rota.index', ['view' => 'edit']) }}">Heute</a>
    </div>
    <label class="plan-filter">Termingruppe
        <select data-plan-group><option value="">Alle</option>@foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach</select>
    </label>
    <label class="plan-filter">Dienst
        <select data-plan-duty><option value="">Alle</option>@foreach ($dutiesInPlan as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
    </label>
    <label class="check-inline"><input type="checkbox" data-plan-open> Nur offene Dienste</label>
</div>

<div class="plan">
    <div class="plan-events" data-plan-events>
        @forelse ($events as $ev)
            @php
                $date = substr($ev->starts_at, 0, 10);
                $evDuties = $duties->filter(fn ($d) => in_array($d->id, $ev->dutyIds, true));
                $filled = $evDuties->filter(fn ($d) => ! empty($ev->slots[$d->id]))->count();
                $stat = $evDuties->count() === 0 ? 'none' : ($filled === $evDuties->count() ? 'ok' : ($filled === 0 ? 'empty' : 'part'));
                $free = $duties->filter(fn ($d) => ! in_array($d->id, $ev->dutyIds, true));
            @endphp
            <article class="plan-ev" data-event="{{ $ev->id }}" data-date="{{ $date }}" data-group="{{ $ev->group_id }}" tabindex="0">
                <header class="plan-ev-head">
                    <div class="plan-date"><b>{{ $wd[(int) date('w', strtotime($date))] }}</b> {{ date('d.m.', strtotime($date)) }}<small>{{ dt($ev->starts_at)->format('H:i') }}</small></div>
                    <div class="plan-title">
                        <b>{{ $ev->title }}</b>
                        @if ($ev->group_name)<small><i class="dot" style="{{ \App\Support\ColorTone::css($ev->color) }}"></i>{{ $ev->group_name }}</small>@endif
                    </div>
                    <span class="plan-stat {{ $stat }}" title="Dienste mit Einteilung">{{ $filled }}/{{ $evDuties->count() }}</span>
                    <a class="btn btn-light btn-icon" href="{{ route('events.edit', $ev->id) }}" title="Termin und Dienste bearbeiten" aria-label="Termin bearbeiten">{!! Icon::svg('settings', 14) !!}</a>
                </header>
                <div class="plan-duties">
                    @foreach ($evDuties as $d)
                        @php $slots = $ev->slots[$d->id] ?? []; @endphp
                        <div class="plan-duty" data-duty="{{ $d->id }}" data-open="{{ $slots ? 0 : 1 }}">
                            <div class="plan-duty-name">
                                {{ $d->name }}
                                @unless ($slots)
                                    <form method="post" action="{{ route('rota.events.duties', $ev->id) }}" class="inline">@csrf<input type="hidden" name="duty_id" value="{{ $d->id }}"><input type="hidden" name="action" value="remove"><input type="hidden" name="m" value="{{ $mm }}">
                                        <button class="slot-x" title="Dienst an diesem Anlass nicht benötigt" aria-label="{{ $d->name }} an diesem Anlass entfernen">{!! Icon::svg('x', 11) !!}</button></form>
                                @endunless
                            </div>
                            <div class="plan-drop" data-event="{{ $ev->id }}" data-duty="{{ $d->id }}">
                                @foreach ($slots as $s)
                                    <span class="pchip slot" @if ($s['person_id']) data-person="{{ $s['person_id'] }}" @endif data-slot="{{ $s['id'] }}">
                                        @if ($s['person_id']){{ \App\Support\Avatar::forPerson($s['person_id'], $s['name'], 20) }}@endif{{ $s['name'] }}<b class="pmark" aria-hidden="true"></b>
                                        <form method="post" action="{{ route('rota.unassign', $s['id']) }}">@csrf @method('delete')<input type="hidden" name="m" value="{{ $mm }}"><button class="slot-x" aria-label="{{ $s['name'] }} entfernen">{!! Icon::svg('x', 11) !!}</button></form>
                                    </span>
                                @endforeach
                                <form method="post" action="{{ route('rota.assign') }}" class="plan-add">
                                    @csrf<input type="hidden" name="event_id" value="{{ $ev->id }}"><input type="hidden" name="duty_id" value="{{ $d->id }}"><input type="hidden" name="m" value="{{ $mm }}">
                                    <div class="picker" data-person-picker data-submit data-url="{{ route('people.lookup') }}">
                                        <input type="search" name="name" placeholder="{{ $slots ? '+' : '+ Person oder Gast' }}" aria-label="Person für {{ $d->name }} einteilen" autocomplete="off">
                                        <input type="hidden" name="person_id">
                                        <ul class="picker-list" hidden></ul>
                                    </div>
                                </form>
                            </div>
                        </div>
                    @endforeach
                    @if ($free->isNotEmpty())
                        <form method="post" action="{{ route('rota.events.duties', $ev->id) }}" class="plan-add-duty">
                            @csrf<input type="hidden" name="action" value="add"><input type="hidden" name="m" value="{{ $mm }}">
                            <select name="duty_id" aria-label="Dienst ergänzen" onchange="if(this.value)this.form.submit()"><option value="">+ Dienst ergänzen …</option>@foreach ($free as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <div class="card pad empty">Keine Termine mit Diensten in diesem Monat. Dienste legst du bei den <a href="{{ route('admin.event-groups') }}">Termingruppen</a> (standardmässig) oder pro Termin fest.</div>
        @endforelse
    </div>

    <x-drawer-tab for="plan-side" label="Personen" />
    <aside class="plan-side drawer" id="plan-side" data-drawer data-plan-side aria-label="Personen">
        <x-drawer-head>Personen einteilen</x-drawer-head>
        <div class="plan-ctx" data-plan-ctx>Fahre über einen Termin, um Abwesenheiten zu sehen.</div>
        <div class="plan-legend"><span class="pchip absent">rot</span> abwesend &nbsp; <span class="pchip warn">!</span> schon eingeplant<br><span class="pchip c-yes">grün</span> kann <span class="pchip c-maybe">gelb</span> vielleicht <span class="pchip c-no">grau</span> kann nicht (Konsensus)</div>
        @foreach ($dutiesInPlan as $d)
            @php $cand = $candidates[$d->id] ?? []; $teams = $dutyTeams[$d->id] ?? []; @endphp
            <details class="plan-side-duty" data-duty="{{ $d->id }}" open>
                <summary><b>{{ $d->name }}</b> <small class="muted">{{ count($cand) }}</small></summary>
                @if ($teams)
                    <div class="plan-teams">
                        @foreach ($teams as $t)
                            @if (count($t['members']) > 1)
                                <span class="pchip team" draggable="true" data-team="{{ collect($t['members'])->map(fn ($id) => ['id' => $id, 'name' => collect($cand)->firstWhere('id', $id)['name'] ?? ''])->values()->toJson(JSON_UNESCAPED_UNICODE) }}" title="Ganzes Team einteilen – auf einen Dienst ziehen">⠿ {{ $t['name'] }} ({{ count($t['members']) }})</span>
                            @endif
                        @endforeach
                    </div>
                @endif
                <div class="plan-people">
                    @forelse ($cand as $c)
                        <span class="pchip person" draggable="true" data-person="{{ $c['id'] }}" data-name="{{ $c['name'] }}" title="{{ $c['team'] ?? 'direkt zugeteilt' }}">{{ \App\Support\Avatar::forPerson($c['id'], $c['first'].' '.$c['last'], 20) }}{{ $c['name'] }}@if ($c['leader']) <small>★</small>@endif<b class="pmark" aria-hidden="true"></b></span>
                    @empty
                        <span class="muted small">Niemand vorgesehen – <a href="{{ route('rota.duties.edit', $d->id) }}">Teams oder Personen zuteilen</a>.</span>
                    @endforelse
                </div>
            </details>
        @endforeach
    </aside>
</div>

<script type="application/json" id="plan-data">{!! $json !!}</script>
<script>
    (() => {
        const P = JSON.parse(document.getElementById('plan-data').textContent);
        const csrf = document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('input[name=_token]')?.value;
        const cards = [...document.querySelectorAll('.plan-ev')];
        const ctxLabel = document.querySelector('[data-plan-ctx]');
        let ctx = null;

        const absentOn = (pid, date) => (P.absent[pid] || []).find((a) => a.from <= date && a.to >= date);
        const others = (pid, date, ev, duty) => (P.planned[date]?.[pid] || []).filter((x) => !(x.event === ev && x.duty === duty));

        function mark() {
            document.querySelectorAll('.pchip[data-person]').forEach((c) => c.classList.remove('absent', 'warn', 'done', 'c-yes', 'c-maybe', 'c-no'));
            document.querySelectorAll('.pmark').forEach((m) => (m.textContent = ''));
            if (!ctx) return;
            const date = ctx.dataset.date, ev = ctx.dataset.event;
            ctxLabel.textContent = ctx.querySelector('.plan-title b').textContent + ' · ' + ctx.querySelector('.plan-date').firstChild.textContent + ' ' + ctx.querySelector('.plan-date').childNodes[1].textContent.trim();
            document.querySelectorAll('.pchip[data-person]').forEach((c) => {
                const pid = c.dataset.person;
                const duty = (c.closest('[data-duty]') || {}).dataset?.duty;
                const slotEv = c.closest('.plan-ev');
                if (slotEv && slotEv !== ctx) return;           // eingeteilte Chips nur im markierten Termin bewerten
                const abs = absentOn(pid, date), oth = others(pid, date, ev, duty);
                const ans = P.consensus[ev]?.[duty]?.[pid];
                if (c.classList.contains('slot')) {
                    // Eingeteilte sehen immer gleich aus; Hinweise nur als «!» und beim Darüberfahren
                    if (abs || oth.length) c.querySelector('.pmark').textContent = '!';
                    c.title = abs ? 'Abwesend' + (abs.reason ? ': ' + abs.reason : '') + ' (' + abs.from + ' – ' + abs.to + ')'
                        : oth.length ? 'Am selben Tag schon in ' + oth.length + ' anderem Dienst eingeplant'
                        : ans === 'no' ? 'Hat für diesen Termin «Nein» angegeben' : '';
                    return;
                }
                if (ans) c.classList.add('c-' + ans);
                c.title = ans === 'no' ? 'Hat für diesen Termin «Nein» angegeben' : '';
                if (abs) { c.classList.add('absent'); c.title = 'Abwesend' + (abs.reason ? ': ' + abs.reason : '') + ' (' + abs.from + ' – ' + abs.to + ')'; }
                if (oth.length && !abs) { c.classList.add('warn'); c.querySelector('.pmark').textContent = '!'; c.title = 'Am selben Tag schon in ' + oth.length + ' anderem Dienst eingeplant'; }
                if (!slotEv && ctx.querySelector('.plan-drop[data-duty="' + duty + '"] .slot[data-person="' + pid + '"]')) c.classList.add('done');
            });
            // Antworten sortieren: Ja, Vielleicht, offen, Nein, abwesend (stabil nach Name)
            const w = (c) => (c.classList.contains('absent') ? 4 : c.classList.contains('c-no') ? 3 : c.classList.contains('c-yes') ? 0 : c.classList.contains('c-maybe') ? 1 : 2);
            document.querySelectorAll('.plan-people').forEach((box) => {
                [...box.children].filter((c) => c.classList.contains('pchip')).map((c, i) => [c, Number(c.dataset.i ??= i)]).sort((a, b) => w(a[0]) - w(b[0]) || a[1] - b[1]).forEach(([c]) => box.appendChild(c));
            });
        }
        function setCtx(card) { if (card === ctx) return; ctx = card; cards.forEach((x) => x.classList.toggle('ctx', x === card)); mark(); }
        cards.forEach((c) => { c.addEventListener('mouseenter', () => setCtx(c)); c.addEventListener('focusin', () => setCtx(c)); c.addEventListener('click', () => setCtx(c)); });
        if (cards[0]) setCtx(cards[0]);

        async function assign(zone, persons) {
            const date = zone.closest('.plan-ev').dataset.date;
            const absent = persons.filter((p) => absentOn(p.id, date));
            if (absent.length && !confirm(absent.map((p) => p.name).join(', ') + ' – am ' + date.split('-').reverse().join('.') + ' abwesend. Trotzdem einteilen?')) return;
            for (const p of persons) {
                await fetch(P.assign, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify({ event_id: zone.dataset.event, duty_id: zone.dataset.duty, person_id: p.id }) });
            }
            sessionStorage.setItem('plan-scroll', String(window.scrollY)); location.reload();
        }

        document.querySelectorAll('.pchip[draggable]').forEach((c) => c.addEventListener('dragstart', (e) => {
            const persons = c.dataset.team ? JSON.parse(c.dataset.team) : [{ id: c.dataset.person, name: c.dataset.name }];
            e.dataTransfer.setData('application/json', JSON.stringify(persons)); e.dataTransfer.effectAllowed = 'copy';
        }));
        document.querySelectorAll('.plan-drop').forEach((z) => {
            z.addEventListener('dragover', (e) => { e.preventDefault(); z.classList.add('over'); setCtx(z.closest('.plan-ev')); });
            z.addEventListener('dragleave', () => z.classList.remove('over'));
            z.addEventListener('drop', (e) => { e.preventDefault(); z.classList.remove('over'); try { assign(z, JSON.parse(e.dataTransfer.getData('application/json'))); } catch (x) {} });
        });
        // Klick auf eine Person rechts teilt sie in den markierten Termin ein (Handy/Tastatur)
        document.querySelectorAll('.pchip.person').forEach((c) => c.addEventListener('click', () => {
            if (!ctx) return;
            const zone = ctx.querySelector('.plan-drop[data-duty="' + c.closest('[data-duty]').dataset.duty + '"]');
            if (zone) assign(zone, [{ id: c.dataset.person, name: c.dataset.name }]); else alert('Dieser Termin hat den Dienst nicht – unten «Dienst ergänzen».');
        }));

        // Filter
        const gSel = document.querySelector('[data-plan-group]'), dSel = document.querySelector('[data-plan-duty]'), oChk = document.querySelector('[data-plan-open]');
        function filter() {
            cards.forEach((c) => {
                const g = !gSel.value || c.dataset.group === gSel.value;
                let any = false;
                c.querySelectorAll('.plan-duty').forEach((d) => {
                    const show = (!dSel.value || d.dataset.duty === dSel.value) && (!oChk.checked || d.dataset.open === '1');
                    d.hidden = !show; any = any || show;
                });
                c.hidden = !g || !any;
            });
            document.querySelectorAll('.plan-side-duty').forEach((d) => (d.hidden = !!dSel.value && d.dataset.duty !== dSel.value));
        }
        [gSel, dSel, oChk].forEach((x) => x.addEventListener('change', filter));
        const y = sessionStorage.getItem('plan-scroll'); if (y) { sessionStorage.removeItem('plan-scroll'); window.scrollTo(0, Number(y)); }
        window.addEventListener('beforeunload', () => sessionStorage.setItem('plan-scroll', String(window.scrollY)));
    })();
</script>
