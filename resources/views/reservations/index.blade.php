@extends('layouts.app')
@php
    use App\Support\Icon;
    $m = $month->format('Y-m');
    $showRooms = auth()->check() && ! auth()->user()->isVisitor();   // Raumseiten ab Stufe Mitglied
    $todayStr = today()->format('Y-m-d');
    $keep = array_filter(['who' => $who]);   // Auswahl «Meine» / «Meine Gruppen» bleibt beim Blättern und Wechseln der Ansicht
    $isWeek = in_array($view, ['week', 'plan'], true);
    if ($isWeek) {
        $prev = ['view' => $view, 'd' => $weekStart->copy()->subDays(7)->format('Y-m-d')] + $keep;
        $next = ['view' => $view, 'd' => $weekStart->copy()->addDays(7)->format('Y-m-d')] + $keep;
        $label = 'KW '.$weekStart->format('W').' · '.$weekStart->format('d.m.').'–'.$weekStart->copy()->addDays(6)->format('d.m.Y');
    } else {
        $prev = array_filter(['view' => $view === 'month' ? null : $view, 'm' => $month->copy()->subMonth()->format('Y-m')]) + $keep;
        $next = array_filter(['view' => $view === 'month' ? null : $view, 'm' => $month->copy()->addMonth()->format('Y-m')]) + $keep;
        $label = month_label($month);
    }
    // Tooltip mit «Gebucht von» (ab Mitglied) und Couvert für eine Rückfrage (nicht bei eigenen Reservationen)
    $tipFor = fn ($r) => dt($r->starts_at)->format('H:i').'–'.dt($r->ends_at)->format('H:i').' '.$r->resource_name.($r->usage_type === 'private' ? ' · Privat' : '').($r->for_name ? ' · '.$r->for_name : '').($r->purpose ? ' · '.$r->purpose : '').($r->status === 'pending' ? ' (Anfrage)' : '').($r->booker ? "\nGebucht von: ".$r->booker : '').($r->entered_by ? "\nEingetragen von: ".$r->entered_by : '');
    $askBtn = fn ($r) => ($canInquire ?? false) && auth()->check() && (int) $r->owner_id !== (int) auth()->id()
        ? '<button type="button" class="res-ask" data-ask="'.e(route('reservations.inquiry', $r->id)).'" data-ask-label="'.e($r->resource_name.', '.date_short(substr($r->starts_at, 0, 10)).', '.dt($r->starts_at)->format('H:i').'–'.dt($r->ends_at)->format('H:i')).'" data-ask-to="'.e($r->owner_id ? ($r->booker ?? '') : 'Sekretariat (diese Reservation hat kein Konto)').'" title="Rückfrage an die Person, die reserviert hat" aria-label="Rückfrage senden">'.Icon::svg('mail', 14).'</button>'
        : '';
    // Monat: Kärtchen als Block (wegen Filter/«+ weitere») mit Link und Couvert daneben – ein Knopf darf nicht in einem Link stehen
    $entry = function ($r, bool $withTime = true) use ($keep, $tipFor, $askBtn) {
        return '<div class="res-ev'.($r->status === 'pending' ? ' pending' : '').'" style="--c: '.e($r->color).'" data-g="'.e($r->resource_id).'" title="'.e($tipFor($r)).'">'
            .'<a class="res-link" href="'.e(route('reservations.index', ['view' => 'list', 'm' => substr($r->starts_at, 0, 7)] + $keep)).'">'
            .($withTime ? '<span class="t">'.e(dt($r->starts_at)->format('H:i')).' </span>' : '').e($r->resource_name).'</a>'.$askBtn($r).'</div>';
    };
@endphp

@section('title', 'Reservationen')

@section('rightbar-label', 'Räume & Infrastruktur')
@section('rightbar')
    <div class="side-filter" data-filter-scope="res">
        <div class="side-title">Räume & Infrastruktur</div>
        <div class="side-links"><a href="#" data-filter-all>Alle</a><a href="#" data-filter-none>Keine</a></div>
        @foreach ($resourceGroups as $g)
            <div class="side-sub">{{ $g->name }}</div>
            <ul class="checks">
                @foreach ($g->items as $r)
                    <li><label class="chk"><input type="checkbox" checked data-filter-key="{{ $r->id }}"><i class="dot" style="--c: {{ $r->color }}"></i>{{ $r->name }}</label></li>
                @endforeach
            </ul>
        @endforeach
    </div>
@endsection

@section('content')
    <div class="page-head">
        <h1>Reservationen <small>{{ $isWeek ? $label : month_label($month) }}</small></h1>
        <div class="page-actions">
            @if ($showRooms)<a class="btn btn-light" href="{{ route('rooms.index') }}">{!! Icon::svg('building', 15) !!}Räume</a>@endif
            @auth
                <a class="btn btn-dark" href="{{ route('reservations.create') }}">{!! Icon::svg('plus', 15) !!}Reservation erfassen</a>
            @else
                <a class="btn btn-dark" href="{{ request()->url() }}?login=1" data-open-login>{!! Icon::svg('user', 15) !!}Anmelden zum Reservieren</a>
            @endauth
        </div>
    </div>

    <div class="toolbar">
        <div class="month-nav">
            <a class="btn btn-light btn-icon" href="{{ route('reservations.index', $prev) }}" aria-label="Zurück">{!! Icon::svg('chev-left', 15) !!}</a>
            <span class="month-label">{{ $isWeek ? 'KW '.$weekStart->format('W') : $label }}</span>
            <a class="btn btn-light btn-icon" href="{{ route('reservations.index', $next) }}" aria-label="Weiter">{!! Icon::svg('chev-right', 15) !!}</a>
            <a class="btn btn-light btn-xs" href="{{ route('reservations.index', ($view === 'month' ? [] : ['view' => $view]) + $keep) }}">Heute</a>
        </div>
        @if ($canFilterWho)
            @php $here = $isWeek ? ['view' => $view, 'd' => $weekStart->format('Y-m-d')] : array_filter(['view' => $view === 'month' ? null : $view, 'm' => $m]); @endphp
            @include('reservations._who', ['url' => fn (?string $w) => route('reservations.index', $here + array_filter(['who' => $w]))])
        @endif
        <div class="seg">
            <a class="{{ $view === 'month' ? 'active' : '' }}" href="{{ route('reservations.index', $keep) }}">{!! Icon::svg('cal', 14) !!}Monat</a>
            <a class="{{ $view === 'week' ? 'active' : '' }}" href="{{ route('reservations.index', ['view' => 'week'] + $keep) }}">{!! Icon::svg('week', 14) !!}Woche</a>
            <a class="{{ $view === 'plan' ? 'active' : '' }}" href="{{ route('reservations.index', ['view' => 'plan'] + $keep) }}">{!! Icon::svg('week', 14) !!}Plan</a>
            <a class="{{ $view === 'list' ? 'active' : '' }}" href="{{ route('reservations.list', $who ? ['f' => ['mine' => $who]] : []) }}">{!! Icon::svg('list', 14) !!}Liste</a>
        </div>
    </div>

    @if ($view === 'month')
        <section class="card cal cal-fit" data-filter-target="res">
            <div class="cal-head">@foreach (['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] as $wd)<div>{{ $wd }}</div>@endforeach</div>
            <div class="cal-grid">
                @php $byDay = $items->groupBy(fn ($r) => substr($r->starts_at, 0, 10)); @endphp
                @for ($d = $gridStart->copy(); $d < $gridEnd; $d->addDay())
                    @php $key = $d->format('Y-m-d'); $dayItems = $byDay[$key] ?? collect(); @endphp
                    <div class="cal-cell{{ $d->month !== $month->month ? ' out' : '' }}" data-more="{{ route('reservations.index', ['view' => 'week', 'd' => $key] + $keep) }}">
                        @auth
                            <a class="cal-num{{ $key === $todayStr ? ' today' : '' }}" href="{{ route('reservations.create', ['date' => $key]) }}" title="Reservation am {{ $d->format('d.m.Y') }} erfassen">{{ $d->day }}</a>
                        @else
                            <span class="cal-num{{ $key === $todayStr ? ' today' : '' }}">{{ $d->day }}</span>
                        @endauth
                        @foreach ($dayItems->take(40) as $r){!! $entry($r) !!}@endforeach
                    </div>
                @endfor
            </div>
        </section>
        <p class="legend">Schraffiert = Anfrage noch nicht bestätigt.</p>

    @elseif ($view === 'week')
        <section class="card week cal-fit" data-filter-target="res">
            @for ($i = 0; $i < 7; $i++)
                @php $d = $weekStart->copy()->addDays($i); $key = $d->format('Y-m-d'); $dayItems = $items->filter(fn ($r) => substr($r->starts_at, 0, 10) === $key); @endphp
                <div class="week-day{{ $key === $todayStr ? ' is-today' : '' }}">
                    <div class="list-head">{{ date_short($d) }}</div>
                    <div class="week-items">
                        @forelse ($dayItems as $r)
                            <div class="week-item{{ $r->status === 'pending' ? ' pending' : '' }}" style="--c: {{ $r->color }}" data-g="{{ $r->resource_id }}" title="{{ $tipFor($r) }}">
                                {!! $askBtn($r) !!}<b>{{ dt($r->starts_at)->format('H:i') }}–{{ dt($r->ends_at)->format('H:i') }}</b> {{ $r->resource_name }}@if ($r->usage_type === 'private') <span class="muted">· Privat</span>@endif @if ($r->for_name) <span class="muted">· {{ $r->for_name }}</span>@endif @if ($r->purpose) <span class="muted">· {{ $r->purpose }}</span>@endif
                            </div>
                        @empty
                            <div class="muted small">Keine Reservationen</div>
                        @endforelse
                    </div>
                </div>
            @endfor
        </section>
        <p class="legend">Schraffiert = Anfrage noch nicht bestätigt.</p>

    @elseif ($view === 'plan')
        <section class="card plan-wrap fit-scroll" data-filter-target="res">
            <table class="plan">
                <thead><tr><th>Objekt</th>
                    @for ($i = 0; $i < 7; $i++)@php $d = $weekStart->copy()->addDays($i); @endphp<th class="{{ $d->format('Y-m-d') === $todayStr ? 'is-today' : '' }}">{{ EC_WEEKDAYS_SHORT[$d->dayOfWeek] }} {{ $d->format('d.m.') }}</th>@endfor
                </tr></thead>
                <tbody>
                @foreach ($resourceGroups as $g)
                    <tr class="plan-group"><td colspan="8">{{ $g->name }}</td></tr>
                    @foreach ($g->items as $res)
                        <tr data-g="{{ $res->id }}">
                            <td class="plan-res"><i class="dot" style="--c: {{ $res->color }}"></i>@if ($showRooms)<a href="{{ route('rooms.show', $res->id) }}" title="Angaben zum Raum">{{ $res->name }}</a>@else{{ $res->name }}@endif</td>
                            @for ($i = 0; $i < 7; $i++)
                                @php $key = $weekStart->copy()->addDays($i)->format('Y-m-d'); @endphp
                                <td>@foreach ($items as $r)@if ($r->resource_id === $res->id && substr($r->starts_at, 0, 10) === $key)<span class="plan-slot{{ $r->status === 'pending' ? ' pending' : '' }}" style="--c: {{ $r->color }}" title="{{ $tipFor($r) }}">{{ dt($r->starts_at)->format('H:i') }}–{{ dt($r->ends_at)->format('H:i') }}{!! $askBtn($r) !!}</span>@endif @endforeach</td>
                            @endfor
                        </tr>
                    @endforeach
                @endforeach
                </tbody>
            </table>
        </section>
        <p class="legend">Schraffiert = Anfrage noch nicht bestätigt.</p>

    @else
        <section class="card day-list" data-filter-target="res">
            @foreach ($items->groupBy(fn ($r) => substr($r->starts_at, 0, 10)) as $day => $dayItems)
                <div class="list-head">{{ date_short($day) }}</div>
                <ul class="ev-list">
                    @foreach ($dayItems as $r)
                        <li class="ev{{ $r->status === 'pending' ? ' pending' : '' }}" style="--c: {{ $r->color }}" data-g="{{ $r->resource_id }}">
                            <div class="ev-title">{{ $r->resource_name }}@if ($r->status === 'pending') <span class="tag">Anfrage</span>@endif {!! $askBtn($r) !!}</div>
                            @if ($canManage)
                                <div class="res-actions">
                                    @if ($r->status === 'pending')
                                        <form method="post" action="{{ route('reservations.status', $r->id) }}">@csrf @method('put')<input type="hidden" name="status" value="confirmed"><button class="btn btn-dark btn-xs">{!! Icon::svg('check', 13) !!}Bestätigen</button></form>
                                        <form method="post" action="{{ route('reservations.status', $r->id) }}">@csrf @method('put')<input type="hidden" name="status" value="rejected"><button class="btn btn-light btn-xs" data-confirm="Anfrage ablehnen?">Ablehnen</button></form>
                                    @endif
                                    <form method="post" action="{{ route('reservations.destroy', $r->id) }}">@csrf @method('delete')<button class="btn btn-light btn-xs" data-confirm="Reservation löschen?">{!! Icon::svg('trash', 13) !!}</button></form>
                                </div>
                            @endif
                            <div class="ev-meta">
                                <span>{!! Icon::svg('clock', 13) !!}{{ dt($r->starts_at)->format('H:i') }} – {{ dt($r->ends_at)->format('H:i') }}</span>
                                @if ($r->usage_type === 'private')<span>{!! Icon::svg('user', 13) !!}Privat</span>@elseif ($r->for_name)<span>{!! Icon::svg('users', 13) !!}{{ $r->for_name }}</span>@endif
                                @if ($r->purpose)<span>{!! Icon::svg('chat', 13) !!}{{ $r->purpose }}</span>@endif
                                @if ($canManage && $r->contact_name)<span>{!! Icon::svg('author', 13) !!}{{ $r->contact_name }}@if ($r->contact_phone) · {{ $r->contact_phone }}@endif</span>@elseif ($r->booker)<span>{!! Icon::svg('author', 13) !!}{{ $r->booker }}</span>@endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endforeach
            @if ($items->isEmpty())<p class="empty pad">Keine Reservationen in diesem Monat.</p>@endif
        </section>
    @endif

    @if ($canInquire ?? false)
        <dialog class="news-modal" id="ask-dlg" aria-labelledby="ask-title">
            <div class="news-modal-head">
                <h3 id="ask-title">Rückfrage<small id="ask-label"></small></h3>
                <button type="button" class="btn" id="ask-close">Schliessen</button>
            </div>
            <form method="post" id="ask-form" action="">
                @csrf
                <p class="muted small" id="ask-to"></p>
                <label class="field">Deine Frage
                    <textarea name="body" rows="5" maxlength="2000" required style="width:100%;box-sizing:border-box" placeholder="z. B. Braucht ihr den Raum den ganzen Abend? Wir hätten ab 20 Uhr gerne …"></textarea>
                </label>
                <p class="muted small">Die Antwort erhältst du im Austausch unter «Privat». Die Person bekommt eine E-Mail, dass eine Rückfrage auf sie wartet.</p>
                <div class="actions"><button class="btn btn-dark" type="submit">{!! Icon::svg('mail', 15) !!}Rückfrage senden</button></div>
            </form>
        </dialog>
        <script>
            (() => {
                const dlg = document.getElementById('ask-dlg'), form = document.getElementById('ask-form');
                document.addEventListener('click', (e) => {
                    const b = e.target.closest('.res-ask');
                    if (!b) { return; }
                    e.preventDefault(); e.stopPropagation();
                    form.action = b.dataset.ask;
                    document.getElementById('ask-label').textContent = b.dataset.askLabel;
                    document.getElementById('ask-to').textContent = b.dataset.askTo ? 'An: ' + b.dataset.askTo : 'An die Person, die reserviert hat (ohne Konto: an das Sekretariat).';
                    form.reset();
                    dlg.showModal();
                    form.querySelector('textarea').focus();
                });
                document.getElementById('ask-close').addEventListener('click', () => dlg.close());
            })();
        </script>
    @endif
@endsection
