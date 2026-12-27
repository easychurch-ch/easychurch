@extends('layouts.app')
@php $chosen = (array) old('key_ids', request('key', [])); $from = old('from', request('from', request('person') ? 'person' : '')); @endphp

@section('title', 'Schlüssel ausgeben')

@section('content')
    <div class="page-head"><h1>Schlüssel ausgeben</h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <form class="card form-card" method="post" action="{{ route('keys.issue') }}">
        @csrf <input type="hidden" name="from" value="{{ $from }}">
        <div class="form-grid">
            <div class="form-row"><label for="k-person">Person *</label>
                <div class="picker" data-person-picker data-url="{{ route('keys.people') }}"><input id="k-person" type="search" name="person_name" value="{{ $person ? trim($person->first_name.' '.$person->last_name) : old('person_name') }}" placeholder="Name suchen …" autocomplete="off"><input type="hidden" name="person_id" value="{{ $person?->id }}"><ul class="picker-list" hidden></ul></div></div>
            <div class="form-row"><label for="k-date">Ausgegeben am</label><input id="k-date" type="date" name="issued_on" value="{{ old('issued_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}"></div>
            <div class="form-row"><label for="k-note">Bemerkung</label><input id="k-note" name="note" value="{{ old('note') }}" maxlength="500" placeholder="z. B. Depot bezahlt, Nummer des Exemplars"></div>
            <fieldset class="wide key-pick" data-check-filter>
                <legend>Schlüssel * <span class="hint">Du kannst mehrere ankreuzen.</span></legend>
                <input type="search" placeholder="Schlüssel suchen …" aria-label="Schlüssel suchen" autocomplete="off">
                <div class="key-pick-list">
                    @foreach ($keys as $k)
                        @php $off = in_array($k->id, $has, true) ? 'hat die Person schon' : ($k->free === 0 ? 'alle ausgegeben' : null); @endphp
                        <label @class(['muted' => $off])><input type="checkbox" name="key_ids[]" value="{{ $k->id }}" @checked(! $off && in_array($k->id, $chosen, true)) @disabled($off)>
                            <span>{{ $k->name }}<small class="key-facts">{{ implode(' · ', array_filter([$k->description, $off ?? ($k->free === null ? null : "noch {$k->free} da")])) }}</small></span></label>
                    @endforeach
                </div>
            </fieldset>
        </div>
        @if ($keys->isEmpty())<p class="muted">Es ist noch kein Schlüssel erfasst.@can('reservations.resources') <a href="{{ route('admin.keys.create') }}">Neuer Schlüssel</a>@endcan</p>@endif
        <div class="form-actions"><a class="btn btn-light" href="{{ match (true) { $from === 'person' && $person && Gate::allows('people.read') => route('people.show', $person->id), $from === 'admin' => route('admin.keys.people'), default => route('keys.index') } }}">Abbrechen</a><button class="btn btn-dark" type="submit">Ausgeben</button></div>
    </form>
@endsection
