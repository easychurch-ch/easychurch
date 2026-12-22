@extends('layouts.app')
@php
    use App\Modules\Reservations\House;
    $picked = (array) old('rooms', $chosen);
@endphp

@section('title', $unit ? $unit->name : 'Neue Buchungseinheit')

@section('content')
    <div class="page-head"><h1>{{ $unit ? $unit->name : 'Neue Buchungseinheit' }} @if ($unit)<small>Buchungseinheit</small>@endif</h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <form class="card form-card" method="post" action="{{ $unit ? route('admin.units.update', $unit->id) : route('admin.units.save') }}">
        @csrf @if ($unit)@method('put')@endif
        <div class="form-grid">
            <div class="form-row"><label for="u-name">Name *</label><input id="u-name" name="name" value="{{ old('name', $name) }}" maxlength="190" required placeholder="z. B. O01+4 Cafeteria/Küche"></div>
            <div class="form-row"><label for="u-cap">Plätze</label><input id="u-cap" type="number" name="capacity" value="{{ old('capacity', $unit?->capacity) }}" min="0" placeholder="leer = Summe der Räume"></div>
            <div class="form-row"><label for="u-group">Gruppe</label><select id="u-group" name="group_id"><option value="">ohne Gruppe</option>@foreach ($groups as $g)<option value="{{ $g->id }}" @selected(old('group_id', $unit?->group_id) === $g->id)>{{ $g->name }}</option>@endforeach</select></div>
            <div class="form-row"><label for="u-color">Farbe im Kalender</label><input id="u-color" type="color" name="color" value="{{ old('color', $unit?->color ?? '#3281be') }}"></div>
            <div class="form-row"><label for="u-sort">Reihenfolge</label><input id="u-sort" type="number" name="sort_order" value="{{ old('sort_order', $unit?->sort_order ?? 0) }}"></div>
            @if ($unit)<div class="form-row"><label class="check-inline"><input type="checkbox" name="is_active" value="1" @checked($errors->any() ? old('is_active') : $unit->is_active)> kann reserviert werden</label></div>@endif
        </div>
        <fieldset>
            <legend>Räume, die man damit bucht *</legend>
            <p class="muted small">Kommt ein Raum in mehreren Buchungseinheiten vor, lässt sich zur gleichen Zeit nur eine davon reservieren.</p>
            @forelse (House::byFloor($rooms) as $f)
                <div class="res-group"><div class="side-sub">{{ $f->name }}</div>
                    @foreach ($f->items as $r)
                        @php $also = ($units[$r->id] ?? collect())->where('id', '<>', $unit?->id)->pluck('name')->reject(fn ($n) => $n === $r->name); @endphp
                        <label class="check-inline"><input type="checkbox" name="rooms[]" value="{{ $r->id }}" @checked(in_array($r->id, $picked, true))> {{ $r->name }}@if ($also->isNotEmpty()) <small class="muted">auch in {{ $also->implode(', ') }}</small>@endif</label>
                    @endforeach
                </div>
            @empty
                <p class="muted">Noch keine Räume erfasst. <a href="{{ route('admin.resources.create') }}">Neuer Raum</a></p>
            @endforelse
        </fieldset>
        <div class="form-actions"><a class="btn btn-light" href="{{ route('admin.units') }}">Abbrechen</a><button class="btn btn-dark" type="submit">{{ $unit ? 'Speichern' : 'Anlegen' }}</button></div>
    </form>
    @if ($unit)
        <div class="card pad mt unit-more">
            <form method="post" action="{{ route('admin.units.destroy', $unit->id) }}">@csrf @method('delete')<button class="btn-link" data-confirm="{{ $used ? '«'.$unit->name.'» hat Reservationen und wird nur deaktiviert. Weiterfahren?' : '«'.$unit->name.'» löschen? Die Räume bleiben.' }}">{{ $used ? 'Deaktivieren' : 'Buchungseinheit löschen' }}</button></form>
            <form method="post" action="{{ route('admin.units.material', $unit->id) }}">@csrf<button class="btn-link" data-confirm="«{{ $unit->name }}» zum Material verschieben? Die Reservationen bleiben.">Das ist kein Raum, sondern Material</button></form>
        </div>
    @endif
@endsection
