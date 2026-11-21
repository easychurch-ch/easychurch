@extends('layouts.app')
@php
    use App\Support\Icon;
    $mm = $month->format('Y-m');
    $wd = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
    $q = fn (array $p = []) => route('rota.consensus', array_filter($p + ['person' => $person && $person->id !== $ownPerson ? $person->id : null]));
    $labels = ['yes' => 'Ja', 'maybe' => 'Vielleicht', 'no' => 'Nein'];
@endphp

@section('title', 'Verfügbarkeit')

@section('content')
    <div class="page-head">
        <div>
            <h1>Verfügbarkeit <small>Konsensus</small></h1>
            <p class="muted">Gib pro Termin an, ob du Einsatz leisten kannst. Die Teamverantwortlichen sehen deine Antwort beim Einteilen. Abwesenheiten trägst du unter <a href="{{ route('finder.index', ['view' => 'absences']) }}">Terminfinder → Abwesenheiten</a> ein.</p>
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
            <a class="btn btn-light btn-icon" href="{{ $q(['m' => $month->copy()->subMonth()->format('Y-m')]) }}" aria-label="Vorheriger Monat">{!! Icon::svg('chev-left', 15) !!}</a>
            <span class="month-label">{{ month_label($month) }}</span>
            <a class="btn btn-light btn-icon" href="{{ $q(['m' => $month->copy()->addMonth()->format('Y-m')]) }}" aria-label="Nächster Monat">{!! Icon::svg('chev-right', 15) !!}</a>
            <a class="btn btn-light btn-xs" href="{{ $q() }}">Heute</a>
        </div>
    </div>

    @if (! $person)
        <div class="card pad empty">Für dein Konto ist keine Person hinterlegt – bitte beim Sekretariat melden.</div>
    @else
        @if ($intro)<p class="card pad" style="margin-bottom:16px">{{ $intro }}</p>@endif
        @forelse ($duties as $d)
            <section class="card pf-section cons-duty" style="margin-bottom:16px">
                <h2>{{ $d->name }}</h2>
                @if ($d->consensus_description)<p class="muted">{{ $d->consensus_description }}</p>@endif
                <form method="post" action="{{ route('rota.consensus.comment') }}" class="inline cons-comment">
                    @csrf<input type="hidden" name="duty_id" value="{{ $d->id }}"><input type="hidden" name="person_id" value="{{ $person->id }}">
                    <input name="comment" value="{{ $d->comment }}" maxlength="1000" placeholder="Kommentar zu diesem Dienst (z. B. nur jeden zweiten Sonntag)" aria-label="Kommentar" style="flex:1">
                    <button class="btn btn-light btn-sm">Speichern</button>
                </form>
                <table class="table compact">
                    <thead><tr><th>Termin</th>@if ($mode !== 'none')<th>Bisher</th>@endif<th>Ich kann</th></tr></thead>
                    <tbody>
                    @forelse ($d->events as $ev)
                        @php
                            $date = substr($ev->starts_at, 0, 10);
                            $abs = $absences->first(fn ($a) => $a->starts_on <= $date && $a->ends_on >= $date);
                            $mine = $d->mine[$ev->id] ?? null;
                            $c = $d->counts[$ev->id] ?? [];
                        @endphp
                        <tr class="{{ $abs ? 'cons-abs' : '' }}">
                            <td><b>{{ $wd[(int) date('w', strtotime($date))] }} {{ date('d.m.', strtotime($date)) }}</b> {{ dt($ev->starts_at)->format('H:i') }} · {{ $ev->title }}
                                @if ($abs)<span class="tag tag-red" title="{{ $abs->reason }}">abwesend</span>@endif
                                @if (in_array($ev->id, $d->assigned, true))<span class="tag tag-open">eingeteilt</span>@endif</td>
                            @if ($mode !== 'none')<td class="muted">{{ ($c['yes'] ?? 0) }} Ja · {{ ($c['maybe'] ?? 0) }} Vielleicht · {{ ($c['no'] ?? 0) }} Nein
                                @if ($mode === 'names' && ! empty($d->names[$ev->id] ?? null))<br><small>@foreach ([['yes', 'Ja'], ['maybe', 'Vielleicht'], ['no', 'Nein']] as [$k, $l])@if (! empty($d->names[$ev->id][$k]))<b>{{ $l }}:</b> {{ $d->names[$ev->id][$k] }} @endif @endforeach</small>@endif</td>@endif
                            <td class="nowrap">
                                <div class="cons-btns" data-cons data-event="{{ $ev->id }}" data-duty="{{ $d->id }}">
                                    @foreach ($labels as $key => $label)
                                        <form method="post" action="{{ route('rota.consensus.answer') }}" class="inline">
                                            @csrf<input type="hidden" name="event_id" value="{{ $ev->id }}"><input type="hidden" name="duty_id" value="{{ $d->id }}"><input type="hidden" name="person_id" value="{{ $person->id }}">
                                            <input type="hidden" name="answer" value="{{ $mine === $key ? 'clear' : $key }}">
                                            <button class="cons-btn cons-{{ $key }} {{ $mine === $key ? 'on' : '' }}" aria-pressed="{{ $mine === $key ? 'true' : 'false' }}" title="{{ $mine === $key ? 'Antwort zurücknehmen' : $label }}">{{ $label }}</button>
                                        </form>
                                    @endforeach
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="empty">Keine Termine in diesem Monat.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </section>
        @empty
            <div class="card pad empty">Für {{ $person->first_name }} gibt es keinen Dienst mit Konsensus. Der Konsensus wird pro Dienst eingeschaltet (Dienstplan → Dienste).</div>
        @endforelse
    @endif
@endsection
