{{-- Stammdaten von Raum (Name, Geschoss, Plätze) oder Material (Name, Gruppe, Farbe). $r = Datensatz oder null --}}
@php $r = $r ?? null; @endphp
<div class="form-grid">
    <div class="form-row"><label for="rs-name">Name *</label><input id="rs-name" name="name" value="{{ old('name', $r?->name) }}" maxlength="190" required placeholder="{{ $kind === 'room' ? 'z. B. E12 Saal' : 'z. B. Beamer mobil' }}"></div>
    @if ($kind === 'room')
        <div class="form-row"><label for="rs-floor">Geschoss</label><input id="rs-floor" name="floor" value="{{ old('floor', $r?->floor) }}" list="floors" maxlength="40" placeholder="{{ ($r ? \App\Modules\Reservations\House::fromName($r->name) : null) ?? 'aus der Raumnummer (U, E, O)' }}">
            <datalist id="floors"><option value="Dachgeschoss"><option value="2. Obergeschoss"><option value="Obergeschoss"><option value="Erdgeschoss"><option value="Untergeschoss"></datalist></div>
        <div class="form-row"><label for="rs-cap">Plätze</label><input id="rs-cap" type="number" name="capacity" value="{{ old('capacity', $r?->capacity) }}" min="0"></div>
    @else
        <div class="form-row"><label for="rs-group">Gruppe</label><select id="rs-group" name="group_id"><option value="">ohne Gruppe</option>@foreach ($groups as $g)<option value="{{ $g->id }}" @selected(old('group_id', $r?->group_id) === $g->id)>{{ $g->name }}</option>@endforeach</select></div>
        <div class="form-row"><label for="rs-color">Farbe im Kalender</label><input id="rs-color" type="color" name="color" value="{{ old('color', $r?->color ?? '#3281be') }}"></div>
        <div class="form-row"><label for="rs-sort">Reihenfolge</label><input id="rs-sort" type="number" name="sort_order" value="{{ old('sort_order', $r?->sort_order ?? 0) }}"></div>
    @endif
</div>
