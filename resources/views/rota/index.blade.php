@extends('layouts.app')
@php
    use App\Modules\Rota\RotaRepo;
    use App\Support\Icon;
    $m = $month->format('Y-m');
    $base = ['view' => $view !== 'public' ? $view : null];
    $label = fn (string $n) => $fullNames ? $n : RotaRepo::short($n);
    $myNames = $myNames ?? [];
    $titles = ['public' => 'Öffentlicher Dienstplan', 'edit' => 'Einteilen', 'mine' => 'Meine Dienste'];
    $subs = ['public' => $fullNames ? 'Alle Dienste mit vollen Namen' : 'Für alle sichtbar, Namen gekürzt', 'edit' => 'Termine mit Diensten – Personen per Drag & Drop zuteilen', 'mine' => 'Deine nächsten Einsätze'];
@endphp

@section('title', 'Dienstplan')

@section('content')
    <div class="page-head">
        <h1>{{ $titles[$view] }} <small>{{ $subs[$view] }}</small></h1>
        <div class="page-actions">@auth<a class="btn btn-light" href="{{ route('rota.list') }}">{!! Icon::svg('list', 15) !!}Liste</a>@endauth
            @can('rota.write')<a class="btn btn-light" href="{{ route('rota.duties') }}">{!! Icon::svg('settings', 15) !!}Dienste</a>@endcan
            <button type="button" class="btn btn-light" onclick="window.print()">{!! Icon::svg('printer', 15) !!}Drucken</button></div>
    </div>

    @if ($view === 'mine')
        <section class="card table-wrap">
            <table class="table rota">
                <thead><tr><th>Datum</th><th>Anlass</th><th>Dienst</th></tr></thead>
                <tbody>
                @foreach ($mine as $r)
                    <tr><td class="nowrap"><b>{{ date_short($r->starts_at) }}</b></td><td>{{ dt($r->starts_at)->format('H:i') }} · {{ $r->title }}</td><td>{{ $r->duty }}</td></tr>
                @endforeach
                @if ($mine->isEmpty())
                    <tr><td colspan="3" class="empty">Keine Dienste eingeteilt{{ $myNames ? ' für «'.implode('» / «', $myNames).'»' : '' }}.</td></tr>
                @endif
                </tbody>
            </table>
        </section>
    @elseif ($view === 'edit')
        @include('rota.plan')
    @else
        <div class="toolbar">
            <div class="month-nav">
                <a class="btn btn-light btn-icon" href="{{ route('rota.index', array_filter($base + ['m' => $month->copy()->subMonth()->format('Y-m')])) }}" aria-label="Vorheriger Monat">{!! Icon::svg('chev-left', 15) !!}</a>
                <span class="month-label">{{ month_label($month) }}</span>
                <a class="btn btn-light btn-icon" href="{{ route('rota.index', array_filter($base + ['m' => $month->copy()->addMonth()->format('Y-m')])) }}" aria-label="Nächster Monat">{!! Icon::svg('chev-right', 15) !!}</a>
                <a class="btn btn-light btn-xs" href="{{ route('rota.index', array_filter($base)) }}">Heute</a>
            </div>
        </div>
        @php $usedDuties = $duties->filter(fn ($d) => collect($events)->contains(fn ($e) => in_array($d->id, $e->dutyIds, true))); @endphp
        <section class="card table-wrap">
            <table class="table rota">
                <thead><tr><th>Anlass</th>@foreach ($usedDuties as $t)<th>{{ $t->name }}</th>@endforeach</tr></thead>
                <tbody>
                @foreach ($events as $ev)
                    <tr>
                        <td class="rota-event"><b>{{ date_short($ev->starts_at) }}</b><span>{{ dt($ev->starts_at)->format('H:i') }} · {{ $ev->title }}</span></td>
                        @foreach ($usedDuties as $t)
                            @php $slots = $ev->slots[$t->id] ?? []; @endphp
                            <td @if (! in_array($t->id, $ev->dutyIds, true)) class="rota-na" @endif>
                                {!! $slots ? e(implode(', ', array_map(fn ($s) => $label($s['name']), $slots))) : (in_array($t->id, $ev->dutyIds, true) ? '<span class="muted">–</span>' : '') !!}
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                @if (empty($events))<tr><td colspan="{{ 1 + $usedDuties->count() }}" class="empty">Keine Anlässe mit Dienstplan in diesem Monat.</td></tr>@endif
                </tbody>
            </table>
        </section>
        <p class="legend">{{ \Illuminate\Support\Facades\Gate::allows('rota.write') ? 'Einteilen unter «Einteilen».' : ($fullNames ? '' : 'Zum Einteilen und für die vollen Namen bitte anmelden.') }}</p>
    @endif
@endsection
