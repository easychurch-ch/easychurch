@extends('layouts.app')
@php
    use App\Support\Icon;
    $open = $poll->status === 'open';
    $mine = $matrix[$uid] ?? [];
    $sym = ['yes' => ['✓', 'ans-yes', 'kann'], 'maybe' => ['~', 'ans-maybe', 'wenn nötig'], 'no' => ['✗', 'ans-no', 'kann nicht']];
@endphp

@section('title', $poll->title)

@section('content')
    <p><a href="{{ route('finder.index') }}">‹ Alle Umfragen</a></p>
    <div class="page-head">
        <h1>{{ $poll->title }} <small>{{ $open ? 'Offen' : 'Abgeschlossen' }} · erstellt von {{ $poll->author ?? '–' }}@if ($poll->location) · {{ $poll->location }}@endif @if ($poll->deadline && $open) · Antworten bis {{ dt($poll->deadline)->format('d.m.Y') }}@endif</small></h1>
    </div>
    @if ($poll->description)<p class="mb">{!! nl2br(e($poll->description)) !!}</p>@endif

    <form method="post" action="{{ route('finder.vote', $poll->id) }}">
        @csrf
        <section class="card table-wrap">
            <table class="table poll-table">
                <thead><tr><th>Teilnehmende</th>
                    @foreach ($options as $o)
                        @php $isBest = $score[$o->id]['points'] === $best && $best > 0; $chosen = $poll->chosen_option_id === $o->id; @endphp
                        <th class="c{{ $isBest ? ' best' : '' }}{{ $chosen ? ' chosen' : '' }}">
                            <span class="opt-day">{{ EC_WEEKDAYS_SHORT[dt($o->starts_at)->dayOfWeek] }}</span>
                            <span class="opt-date">{{ dt($o->starts_at)->format('d.m.') }}</span>
                            <span class="opt-time">{{ dt($o->starts_at)->format('H:i') }}{{ $o->ends_at ? '–'.dt($o->ends_at)->format('H:i') : '' }}</span>
                            @if ($chosen)<span class="tag tag-open">gewählt</span>@endif
                        </th>
                    @endforeach</tr></thead>
                <tbody>
                @foreach ($people as $pid => $name)
                    @continue($pid === $uid && $open)
                    <tr><td>{{ $name }}</td>@foreach ($options as $o)@php $a = $matrix[$pid][$o->id] ?? null; @endphp<td class="c {{ $a ? $sym[$a][1] : '' }}" title="{{ $a ? $sym[$a][2] : 'keine Angabe' }}">{{ $a ? $sym[$a][0] : '' }}</td>@endforeach</tr>
                @endforeach
                @if ($open)
                    <tr class="my-row"><td><b>Ich</b></td>
                        @foreach ($options as $o)
                            @php $a = $mine[$o->id] ?? ''; @endphp
                            <td class="c"><div class="ans-pick">
                                @foreach ($sym as $k => [$s, $cls, $title])<label class="{{ $cls }}" title="{{ $title }}"><input type="radio" name="answer[{{ $o->id }}]" value="{{ $k }}" @checked($a === $k)><span>{{ $s }}</span></label>@endforeach
                            </div></td>
                        @endforeach
                    </tr>
                @endif
                <tr class="sum-row"><td>Zusagen</td>@foreach ($options as $o)@php $sc = $score[$o->id]; @endphp<td class="c{{ $sc['points'] === $best && $best > 0 ? ' best' : '' }}"><b>{{ $sc['yes'] }}</b>@if ($sc['maybe']) <span class="muted">(+{{ $sc['maybe'] }})</span>@endif</td>@endforeach</tr>
                <tr class="abs-row"><td class="muted small">Abwesend</td>@foreach ($options as $o)<td class="c muted small">{{ implode(', ', $absentAt[$o->id] ?? []) }}</td>@endforeach</tr>
                </tbody>
            </table>
        </section>
        @if ($open)<div class="form-actions start"><button class="btn btn-dark">Antwort speichern</button><span class="muted small">✓ kann · ~ wenn nötig · ✗ kann nicht</span></div>@endif
    </form>

    @if ($canManage)
        <section class="card pad mt">
            <h2 class="h2">Umfrage verwalten</h2>
            @if ($open)
                <form method="post" action="{{ route('finder.close', $poll->id) }}" class="form-grid">
                    @csrf
                    <div class="form-row"><label for="pc-opt">Gewählter Termin</label><select id="pc-opt" name="option_id"><option value="">– keiner –</option>
                        @foreach ($options as $o)<option value="{{ $o->id }}" @selected($score[$o->id]['points'] === $best && $best > 0)>{{ date_short($o->starts_at) }} {{ dt($o->starts_at)->format('H:i') }} ({{ $score[$o->id]['yes'] }} Zusagen)</option>@endforeach</select></div>
                    <div class="form-row"><label for="pc-grp">Termingruppe</label><select id="pc-grp" name="event_group_id"><option value="">–</option>@foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach</select></div>
                    <div class="form-row wide"><label class="check-inline"><input type="checkbox" name="create_event" value="1" checked> Gewählten Termin im Kalender eintragen</label></div>
                    <div class="form-actions wide start"><button class="btn btn-dark">{!! Icon::svg('check', 14) !!}Abschliessen</button></div>
                </form>
            @else
                <form class="inline" method="post" action="{{ route('finder.reopen', $poll->id) }}">@csrf<button class="btn btn-light btn-sm">Wieder öffnen</button></form>
                @if ($poll->event_id)<a class="btn btn-light btn-sm" href="{{ route('events.index') }}">Im Kalender ansehen</a>@endif
            @endif
            <form class="inline" method="post" action="{{ route('finder.destroy', $poll->id) }}">@csrf @method('delete')<button class="btn btn-danger btn-sm" data-confirm="Umfrage samt Antworten löschen?">{!! Icon::svg('trash', 13) !!}Löschen</button></form>
        </section>
    @endif
@endsection
