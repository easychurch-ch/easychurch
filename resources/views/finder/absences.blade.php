@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Abwesenheiten')

@section('content')
    <div class="page-head"><h1>Abwesenheiten <small>Ferien, Weiterbildung, Krankheit – sichtbar für die Planung von Diensten und Terminen</small></h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <div class="admin-grid">
        <section class="card pad">
            <h2 class="h2">{!! Icon::svg('plus', 15) !!}Abwesenheit eintragen</h2>
            <form method="post" action="{{ route('finder.absences.store') }}">
                @csrf
                <div class="form-grid">
                    @if ($isAdmin)
                        <div class="form-row wide"><label>Für wen? <small class="muted">(leer = für mich; als Dienstplan-Verantwortliche/r auch für andere)</small></label>
                            <div class="picker" data-person-picker data-url="{{ route('people.lookup') }}">
                                <input type="search" placeholder="Person suchen …" autocomplete="off"><input type="hidden" name="person_id"><ul class="picker-list" hidden></ul>
                            </div></div>
                    @endif
                    <div class="form-row"><label for="ab-s">Von *</label><input id="ab-s" type="date" name="starts_on" value="{{ old('starts_on') }}" required></div>
                    <div class="form-row"><label for="ab-e">Bis</label><input id="ab-e" type="date" name="ends_on" value="{{ old('ends_on') }}"></div>
                    <div class="form-row wide"><label for="ab-r">Grund <small class="muted">(optional, für alle sichtbar)</small></label><input id="ab-r" name="reason" value="{{ old('reason') }}" placeholder="z. B. Ferien"></div>
                </div>
                <div class="form-actions start"><button class="btn btn-dark">Eintragen</button></div>
            </form>
            <h2 class="h2 mt">Meine Abwesenheiten</h2>
            <ul class="abs-list">
                @foreach ($mine as $a)
                    <li><span><b>{{ dt($a->starts_on)->format('d.m.Y') }}</b>@if ($a->ends_on !== $a->starts_on) – <b>{{ dt($a->ends_on)->format('d.m.Y') }}</b>@endif @if ($a->reason) · {{ $a->reason }}@endif</span>
                        <form class="inline" method="post" action="{{ route('finder.absences.destroy', $a->id) }}">@csrf @method('delete')<button class="slot-x" data-confirm="Abwesenheit löschen?" aria-label="Löschen">{!! Icon::svg('x', 11) !!}</button></form></li>
                @endforeach
                @if ($mine->isEmpty())<li class="muted">Keine Abwesenheiten eingetragen.</li>@endif
            </ul>
        </section>
        <section class="card table-wrap">
            <div class="card-tools"><b>Alle kommenden Abwesenheiten</b></div>
            <table class="table compact">
                <thead><tr><th>Person</th><th>Von</th><th>Bis</th><th>Grund</th>@if ($isAdmin)<th></th>@endif</tr></thead>
                <tbody>
                @foreach ($all as $a)
                    @php $now = $a->starts_on <= today()->format('Y-m-d'); @endphp
                    <tr class="{{ $now ? 'is-now' : '' }}"><td><b>{{ $a->person_name }}</b>@if ($now) <span class="tag tag-open">jetzt</span>@endif</td><td>{{ dt($a->starts_on)->format('d.m.Y') }}</td><td>{{ dt($a->ends_on)->format('d.m.Y') }}</td><td>{{ $a->reason }}</td>
                        @if ($isAdmin)<td class="num"><form class="inline" method="post" action="{{ route('finder.absences.destroy', $a->id) }}">@csrf @method('delete')<button class="slot-x" data-confirm="Abwesenheit löschen?" aria-label="Löschen">{!! Icon::svg('x', 11) !!}</button></form></td>@endif</tr>
                @endforeach
                @if ($all->isEmpty())<tr><td colspan="5" class="empty">Keine Abwesenheiten.</td></tr>@endif
                </tbody>
            </table>
        </section>
    </div>
@endsection
