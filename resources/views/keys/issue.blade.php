@extends('layouts.app')
@php $chosen = old('key_id', request('key')); $fromPerson = old('from', request('person') ? 'person' : ''); @endphp

@section('title', 'Schlüssel ausgeben')

@section('content')
    <div class="page-head"><h1>Schlüssel ausgeben</h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <form class="card form-card" method="post" action="{{ route('keys.issue') }}">
        @csrf <input type="hidden" name="from" value="{{ $fromPerson }}">
        <div class="form-grid">
            <div class="form-row"><label for="k-key">Schlüssel *</label>
                <select id="k-key" name="key_id" required><option value="">Bitte wählen …</option>
                    @foreach ($keys as $k)<option value="{{ $k->id }}" @selected($chosen === $k->id) @disabled($k->free === 0)>{{ $k->name }}{{ $k->description ? ' – '.$k->description : '' }}{{ $k->free === null ? '' : ($k->free === 0 ? ' (alle ausgegeben)' : " ({$k->free} da)") }}</option>@endforeach
                </select></div>
            <div class="form-row"><label for="k-person">Person *</label>
                <div class="picker" data-person-picker data-url="{{ route('keys.people') }}"><input id="k-person" type="search" name="person_name" value="{{ $person ? trim($person->first_name.' '.$person->last_name) : old('person_name') }}" placeholder="Name suchen …" autocomplete="off"><input type="hidden" name="person_id" value="{{ $person?->id }}"><ul class="picker-list" hidden></ul></div></div>
            <div class="form-row"><label for="k-date">Ausgegeben am</label><input id="k-date" type="date" name="issued_on" value="{{ old('issued_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}"></div>
            <div class="form-row"><label for="k-note">Bemerkung</label><input id="k-note" name="note" value="{{ old('note') }}" maxlength="500" placeholder="z. B. Depot bezahlt, Nummer des Exemplars"></div>
        </div>
        @if ($keys->isEmpty())<p class="muted">Es ist noch kein Schlüssel erfasst.@can('reservations.resources') <a href="{{ route('admin.keys.create') }}">Neuer Schlüssel</a>@endcan</p>@endif
        <div class="form-actions"><a class="btn btn-light" href="{{ $fromPerson && $person ? route('people.show', $person->id) : route('keys.index') }}">Abbrechen</a><button class="btn btn-dark" type="submit">Ausgeben</button></div>
    </form>
@endsection
