{{-- Verantwortlich: eine Person mit oder ohne Stellvertretung, oder eine Gruppe. $owner = bisheriger Eintrag (Rooms::owner) oder null, $teams = Gruppen zur Auswahl --}}
@php
    $owner = $owner ?? null;
    $type = old('owner_type', $owner?->group_id ? 'group' : 'person');
    $url = route('rooms.people');
@endphp
<div class="owner-fields" data-owner-fields>
    <div class="owner-type" role="radiogroup" aria-label="Verantwortlich">
        <label class="check-inline"><input type="radio" name="owner_type" value="person" @checked($type !== 'group')> Person</label>
        <label class="check-inline"><input type="radio" name="owner_type" value="group" @checked($type === 'group')> Gruppe oder Team</label>
    </div>
    <div class="owner-people" data-owner="person">
        <div class="field"><span>Verantwortliche Person *</span>
            <div class="picker" data-person-picker data-url="{{ $url }}"><input type="search" name="person_name" value="{{ old('person_name', $owner?->person) }}" placeholder="Name suchen …" aria-label="Verantwortliche Person" autocomplete="off"><input type="hidden" name="person_id" value="{{ old('person_id', $owner?->person_id) }}"><ul class="picker-list" hidden></ul></div>
        </div>
        <div class="field"><span>Stellvertretung</span>
            <div class="picker" data-person-picker data-url="{{ $url }}"><input type="search" name="deputy_name" value="{{ old('deputy_name', $owner?->deputy) }}" placeholder="Name suchen … (freiwillig)" aria-label="Stellvertretung" autocomplete="off"><input type="hidden" name="deputy_id" value="{{ old('deputy_id', $owner?->deputy_id) }}"><ul class="picker-list" hidden></ul></div>
        </div>
    </div>
    <label class="field" data-owner="group">Verantwortliche Gruppe *
        <select name="group_owner"><option value="">Bitte wählen …</option>@foreach ($teams as $gid => $name)<option value="{{ $gid }}" @selected(old('group_owner', $owner?->group_id) === $gid)>{{ $name }}</option>@endforeach</select>
        <span class="hint">Alle in dieser Gruppe sind verantwortlich.</span>
    </label>
</div>
