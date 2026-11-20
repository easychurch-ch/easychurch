@extends('layouts.app')
@php
    use App\Modules\Rota\RotaRepo;
    use App\Support\Icon;
    $m = $month->format('Y-m');
    $base = ['view' => $view !== 'public' ? $view : null];
    $label = fn (string $n) => $fullNames ? $n : RotaRepo::short($n);
    $absences = $absences ?? [];
    $myNames = $myNames ?? [];
    $absentOn = function (string $name, string $date) use ($absences) {
        foreach ($absences as $a) {
            if (mb_strtolower($a['person_name']) === mb_strtolower($name) && $a['starts_on'] <= $date && $a['ends_on'] >= $date) {
                return $a['reason'] ?: 'abwesend';
            }
        }

        return null;
    };
    $titles = ['public' => 'Öffentlicher Dienstplan', 'edit' => 'Dienstplan einteilen', 'mine' => 'Meine Dienste'];
    $subs = ['public' => $fullNames ? 'Alle Dienste mit vollen Namen' : 'Für alle sichtbar, Namen gekürzt', 'edit' => 'Personen den Diensten zuteilen', 'mine' => 'Deine nächsten Einsätze'];
@endphp

@section('title', 'Dienstplan')

@section('content')
    <div class="page-head">
        <h1>{{ $titles[$view] }} <small>{{ $subs[$view] }}</small></h1>
        <div class="page-actions">@auth<a class="btn btn-light" href="{{ route('rota.list') }}">{!! Icon::svg('list', 15) !!}Liste</a>@endauth<button type="button" class="btn btn-light" onclick="window.print()">{!! Icon::svg('printer', 15) !!}Drucken</button></div>
    </div>

    @if ($view === 'mine')
        <section class="card table-wrap">
            <table class="table rota">
                <thead><tr><th>Datum</th><th>Anlass</th><th>Dienst</th></tr></thead>
                <tbody>
                @foreach ($mine as $r)
                    <tr><td class="nowrap"><b>{{ date_short($r->starts_at) }}</b></td><td>{{ dt($r->starts_at)->format('H:i') }} · {{ $r->title }}</td><td>{{ $r->team }}</td></tr>
                @endforeach
                @if ($mine->isEmpty())
                    <tr><td colspan="3" class="empty">Keine Dienste eingeteilt{{ $myNames ? ' für «'.implode('» / «', $myNames).'»' : '' }}.</td></tr>
                @endif
                </tbody>
            </table>
        </section>
    @else
        <div class="toolbar">
            <div class="month-nav">
                <a class="btn btn-light btn-icon" href="{{ route('rota.index', array_filter($base + ['m' => $month->copy()->subMonth()->format('Y-m')])) }}" aria-label="Vorheriger Monat">{!! Icon::svg('chev-left', 15) !!}</a>
                <span class="month-label">{{ month_label($month) }}</span>
                <a class="btn btn-light btn-icon" href="{{ route('rota.index', array_filter($base + ['m' => $month->copy()->addMonth()->format('Y-m')])) }}" aria-label="Nächster Monat">{!! Icon::svg('chev-right', 15) !!}</a>
                <a class="btn btn-light btn-xs" href="{{ route('rota.index', array_filter($base)) }}">Heute</a>
            </div>
        </div>
        <section class="card table-wrap">
            <table class="table rota{{ $view === 'edit' ? ' rota-edit' : '' }}">
                <thead><tr><th>Anlass</th>@foreach ($teams as $t)<th>{{ $t->name }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach ($events as $ev)
                    @php $d = substr($ev->starts_at, 0, 10); @endphp
                    <tr>
                        <td class="rota-event"><b>{{ date_short($ev->starts_at) }}</b><span>{{ dt($ev->starts_at)->format('H:i') }} · {{ $ev->title }}</span></td>
                        @foreach ($teams as $t)
                            @php $slots = $ev->slots[$t->id] ?? []; @endphp
                            <td>
                                @if ($view === 'edit')
                                    @foreach ($slots as $s)
                                        @php $abs = $absentOn($s['name'], $d); @endphp
                                        <form class="slot" method="post" action="{{ route('rota.unassign', $s['id']) }}">@csrf @method('delete')<input type="hidden" name="m" value="{{ $m }}">
                                            <span class="{{ $abs ? 'absent' : '' }}" @if ($abs) title="Abwesend: {{ $abs }}" @endif>{{ $s['name'] }}{{ $abs ? ' ⚠' : '' }}</span>
                                            <button class="slot-x" aria-label="{{ $s['name'] }} entfernen">{!! Icon::svg('x', 11) !!}</button></form>
                                    @endforeach
                                    <form class="slot-add" method="post" action="{{ route('rota.assign') }}">@csrf<input type="hidden" name="event_id" value="{{ $ev->id }}"><input type="hidden" name="team_id" value="{{ $t->id }}"><input type="hidden" name="m" value="{{ $m }}">
                                        <input name="name" list="rota-people" placeholder="+ Person" aria-label="Person für {{ $t->name }} einteilen"></form>
                                @else
                                    {!! $slots ? e(implode(', ', array_map(fn ($s) => $label($s['name']), $slots))) : '<span class="muted">–</span>' !!}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                @if (empty($events))<tr><td colspan="{{ 1 + $teams->count() }}" class="empty">Keine Anlässe mit Dienstplan in diesem Monat.</td></tr>@endif
                </tbody>
            </table>
        </section>

        @if ($view === 'public')
            <p class="legend">{{ \Illuminate\Support\Facades\Gate::allows('rota.write') ? 'Einteilen unter «Einteilen».' : ($fullNames ? '' : 'Zum Einteilen und für die vollen Namen bitte anmelden.') }}</p>
        @else
            <datalist id="rota-people">@foreach ($people as $p)<option value="{{ $p }}">@endforeach</datalist>
            <p class="legend">Name eingeben und mit Enter bestätigen. ⚠ = Person ist laut Abwesenheiten an diesem Tag nicht da.</p>
            <div class="admin-grid mt">
                <section class="card pad">
                    <h2 class="h2">Dienste</h2>
                    <ul class="team-list">@foreach ($teams as $t)<li>{{ $t->name }}
                        <form class="inline" method="post" action="{{ route('rota.teams.destroy', $t->id) }}">@csrf @method('delete')<input type="hidden" name="m" value="{{ $m }}"><button class="slot-x" data-confirm="Dienst «{{ $t->name }}» samt Einteilungen entfernen?" aria-label="{{ $t->name }} entfernen">{!! Icon::svg('x', 11) !!}</button></form></li>@endforeach</ul>
                    <form class="btn-row" method="post" action="{{ route('rota.teams.store') }}">@csrf<input type="hidden" name="m" value="{{ $m }}"><input name="team_name" placeholder="Neuer Dienst, z. B. Kollekte" class="grow"><button class="btn btn-dark btn-sm">{!! Icon::svg('plus', 13) !!}Hinzufügen</button></form>
                </section>
                <section class="card pad">
                    <h2 class="h2">Anlässe im Dienstplan</h2>
                    <p class="muted small">Termine dieser Termingruppen erscheinen im Dienstplan.</p>
                    <form method="post" action="{{ route('rota.groups') }}">@csrf<input type="hidden" name="m" value="{{ $m }}">
                        <div class="check-cols">@foreach ($groups as $g)<label class="check-inline"><input type="checkbox" name="groups[]" value="{{ $g->id }}" @checked($g->has_rota)> <i class="dot" style="--c: {{ $g->color }}"></i>{{ $g->name }}</label>@endforeach</div>
                        <div class="form-actions"><button class="btn btn-dark btn-sm">Speichern</button></div>
                    </form>
                </section>
            </div>
        @endif
    @endif
@endsection
