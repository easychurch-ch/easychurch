@extends('layouts.app')
@php
    use App\Support\Icon;
    $mm = $month->format('Y-m');
    $wd = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
    $q = fn (array $p = []) => route('rota.consensus', array_filter($p + ['person' => $person && $person->id !== $ownPerson ? $person->id : null]));
    $labels = ['yes' => 'Ja', 'maybe' => 'Vielleicht', 'no' => 'Nein'];
    $absUrl = route('finder.index', ['view' => 'absences']);
@endphp

@section('title', 'Verfügbarkeit')

@section('content')
    <style>
        .cv-hint{display:flex;gap:14px;align-items:flex-start;padding:16px 18px;margin:4px 0 18px;border-radius:var(--r-lg);background:var(--chip-bg);border:1px solid var(--line)}
        .cv-hint .ic{flex:none;margin-top:2px;color:var(--teal)}
        .cv-hint p{margin:0 0 6px;line-height:1.5}
        .cv-hint p:last-child{margin:0}
        .cv-hint .big{font-size:16px;font-weight:600}
        .cv-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(310px,1fr));gap:16px;margin-bottom:24px}
        .cv-card{display:flex;flex-direction:column;gap:12px;padding:16px 18px;border:1px solid var(--line);border-radius:var(--r-lg);background:var(--soft);box-shadow:var(--shadow)}
        .cv-card.is-abs{border-color:#dc2626}
        .cv-date{display:flex;align-items:baseline;gap:10px;flex-wrap:wrap}
        .cv-date b{font-size:17px}
        .cv-title{color:var(--muted);font-size:14px;margin-top:-6px}
        .cv-ask{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:10px 0;border-top:1px solid var(--line);border-bottom:1px solid var(--line)}
        .cv-ask span{font-weight:600;font-size:14px}
        .cv-duties{list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:6px}
        .cv-duties li{display:flex;justify-content:space-between;gap:10px;font-size:14px}
        .cv-duties small{color:var(--muted);text-align:right}
        .cv-mixed{font-size:12px;color:var(--muted)}
        .cv-settings{display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:16px}
        .cv-settings .card{padding:16px 18px}
        .cv-settings h3{margin:0 0 6px;font-size:15px}
        .cv-settings form{display:flex;gap:8px;margin-top:8px}
        .cv-settings input{flex:1;min-width:0}
    </style>

    <div class="page-head">
        <div>
            <h1>Verfügbarkeit</h1>
            <p class="muted">Gib pro Termin an, ob du Einsatz leisten kannst. Die Teamverantwortlichen sehen deine Antwort beim Einteilen.</p>
        </div>
    </div>

    <div class="cv-hint" role="note">
        <span class="ic">{!! Icon::svg('cal', 22) !!}</span>
        <div>
            <p class="big">Ferien oder längere Abwesenheit? Trag sie am Stück unter <a href="{{ $absUrl }}">Terminfinder → Abwesenheiten</a> ein – das ist einfacher.</p>
            <p>Einzelne Termine, an denen du nicht kannst, gibst du hier an.</p>
            <p><b>Hinweis:</b> Bitte möglichst das ganze Jahr eintragen.</p>
        </div>
    </div>

    @if ($manage)
        <form method="get" action="{{ route('rota.consensus') }}" class="inline" style="margin-bottom:14px;gap:8px">
            <input type="hidden" name="m" value="{{ $mm }}">
            <div class="picker" data-person-picker data-submit data-url="{{ route('people.lookup') }}" style="min-width:280px">
                <input type="search" placeholder="Für andere Person eintragen …" autocomplete="off"><input type="hidden" name="person"><ul class="picker-list" hidden></ul>
            </div>
            @if ($person && $person->id !== $ownPerson)<span class="tag">Du trägst für <b>{{ $person->first_name }} {{ $person->last_name }}</b> ein</span> <a class="btn-link" href="{{ route('rota.consensus', ['m' => $mm]) }}">zurück zu mir</a>@endif
        </form>
    @endif

    <div class="toolbar">
        <div class="month-nav">
            @if ($isPastMonth || $isCurrentMonth)
                <span class="btn btn-light btn-icon" aria-disabled="true" style="opacity:.4">{!! Icon::svg('chev-left', 15) !!}</span>
            @else
                <a class="btn btn-light btn-icon" href="{{ $q(['m' => $month->copy()->subMonth()->format('Y-m')]) }}" aria-label="Vorheriger Monat">{!! Icon::svg('chev-left', 15) !!}</a>
            @endif
            <span class="month-label">{{ month_label($month) }}</span>
            <a class="btn btn-light btn-icon" href="{{ $q(['m' => $month->copy()->addMonth()->format('Y-m')]) }}" aria-label="Nächster Monat">{!! Icon::svg('chev-right', 15) !!}</a>
            <a class="btn btn-light btn-xs" href="{{ $q() }}">Heute</a>
        </div>
    </div>

    @if (! $person)
        <div class="card pad empty">Für dein Konto ist keine Person hinterlegt – bitte beim Sekretariat melden.</div>
    @else
        @if ($duties->isEmpty())
            <div class="card pad empty" style="margin-bottom:24px">Für {{ $person->first_name }} gibt es keinen Dienst mit Konsensus. Der Konsensus wird pro Dienst eingeschaltet (Dienstplan → Dienste).</div>
        @else
        @if ($intro)<p class="card pad" style="margin-bottom:16px">{{ $intro }}</p>@endif

        @if ($days->isEmpty())
            <div class="card pad empty" style="margin-bottom:24px">Keine kommenden Termine in diesem Monat. Blättere mit dem Pfeil zum nächsten Monat.</div>
        @else
            <div class="cv-grid">
                @foreach ($days as $day)
                    @php
                        $ev = $day->event;
                        $ts = strtotime($ev->starts_at);
                        $assigned = $day->duties->filter(fn ($d) => in_array($ev->id, $d->assigned, true));
                    @endphp
                    <article class="cv-card {{ $day->absence ? 'is-abs' : '' }}">
                        <div class="cv-date">
                            <b>{{ $wd[(int) date('w', $ts)] }}, {{ date('d.m.', $ts) }}</b>
                            <span class="muted">{{ date('H:i', $ts) }}</span>
                            @if ($day->absence)<span class="tag tag-red" title="{{ $day->absence->reason }}">abwesend</span>@endif
                            @if ($assigned->isNotEmpty())<span class="tag tag-open">eingeteilt</span>@endif
                        </div>
                        <div class="cv-title">{{ $ev->title }}</div>

                        <div class="cv-ask">
                            <span>Kann ich?</span>
                            <div class="cons-btns">
                                @foreach ($labels as $key => $label)
                                    @php $on = $day->answer === $key; @endphp
                                    <form method="post" action="{{ route('rota.consensus.answer') }}" class="inline">
                                        @csrf<input type="hidden" name="event_id" value="{{ $ev->id }}"><input type="hidden" name="person_id" value="{{ $person->id }}">
                                        @foreach ($day->duties as $d)<input type="hidden" name="duty_ids[]" value="{{ $d->id }}">@endforeach
                                        <input type="hidden" name="answer" value="{{ $on ? 'clear' : $key }}">
                                        <button class="cons-btn cons-{{ $key }} {{ $on ? 'on' : '' }}" aria-pressed="{{ $on ? 'true' : 'false' }}" title="{{ $on ? 'Antwort zurücknehmen' : $label.' – gilt für alle Dienste an diesem Termin' }}">{{ $label }}</button>
                                    </form>
                                @endforeach
                            </div>
                        </div>
                        @if ($day->mixed)<div class="cv-mixed">Unterschiedliche Antworten je Dienst – ein Klick oben gilt für alle.</div>@endif

                        <ul class="cv-duties" aria-label="Dienste an diesem Termin">
                            @foreach ($day->duties as $d)
                                @php $c = $d->counts[$ev->id] ?? []; $mine = $d->mine[$ev->id] ?? null; @endphp
                                <li>
                                    <span>{{ $d->name }}
                                        @if (in_array($ev->id, $d->assigned, true))<span class="tag tag-open">eingeteilt</span>@endif
                                        @if ($day->mixed && $mine)<span class="tag">{{ $labels[$mine] }}</span>@endif
                                    </span>
                                    @if ($mode !== 'none')
                                        <small title="{{ $mode === 'names' && ! empty($d->names[$ev->id] ?? null) ? collect($d->names[$ev->id])->map(fn ($n, $k) => $labels[$k].': '.$n)->implode(' · ') : '' }}">{{ $c['yes'] ?? 0 }} Ja · {{ $c['maybe'] ?? 0 }} Vielleicht · {{ $c['no'] ?? 0 }} Nein</small>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </article>
                @endforeach
            </div>
        @endif

        @endif

        @if ($myDuties->isNotEmpty())
            <h2 style="margin:0 0 4px">Meine Dienste</h2>
            <p class="muted small" style="margin:0 0 10px">Wie oft möchtest du höchstens pro Monat eingeteilt werden? Diese Vorgabe gilt für das automatische Einteilen.</p>
            <div class="cv-settings">
                @foreach ($myDuties as $d)
                    <section class="card">
                        <h3>{{ $d->name }}</h3>
                        @if ($d->allow_consensus && $d->consensus_description)<p class="muted small" style="margin:0">{{ stripslashes($d->consensus_description) }}</p>@endif
                        <form method="post" action="{{ route('rota.consensus.preference') }}">
                            @csrf<input type="hidden" name="duty_id" value="{{ $d->id }}"><input type="hidden" name="person_id" value="{{ $person->id }}">
                            @php $max = $preferences[$d->id] ?? null; @endphp
                            <select name="max_per_month" aria-label="Höchstens pro Monat: {{ $d->name }}" style="flex:1;min-width:0">
                                <option value="">Keine Vorgabe</option>
                                <option value="0" @selected($max !== null && (int) $max === 0)>0 – bis auf Weiteres nicht einteilen</option>
                                @foreach (range(1, 5) as $n)<option value="{{ $n }}" @selected((int) $max === $n)>höchstens {{ $n }}× pro Monat</option>@endforeach
                            </select>
                            <button class="btn btn-light btn-sm">Speichern</button>
                        </form>
                    </section>
                @endforeach
            </div>
        @endif
    @endif
@endsection
