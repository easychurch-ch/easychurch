{{-- Auswahl beim Reservieren: Buchungseinheiten als Haus, Infrastruktur und Übriges darunter. Belegte Objekte sind zur gewählten Zeit gesperrt (public/js/app.js: data-res-pick). --}}
@php
    use App\Modules\Reservations\House;
    use App\Modules\Reservations\Rooms;
    use App\Modules\Reservations\Units;
    use App\Support\ColorTone;
    Units::withRooms($resourceGroups->pluck('items')->flatten(1));
    $house = House::split($resourceGroups);
    $chosen = (array) old('resources', array_filter([request()->query('room')], 'is_string'));
    $rules = Rooms::withRules();
@endphp
<div data-res-pick="{{ route('reservations.busy') }}">
    @if ($house['floors']->isNotEmpty())
        <fieldset class="res-pick">
            <legend>Räume</legend>
            <p class="muted small house-hint">Tippe im Haus auf einen oder mehrere Räume. Manche Räume lassen sich nur zusammen buchen. Das (i) oder der Raumname darunter zeigt Plan und Raumordnung.</p>
            @include('reservations._house', ['floors' => $house['floors'], 'select' => true])
        </fieldset>
    @endif
    @if ($house['others']->isNotEmpty() || $house['floors']->isEmpty())
        <fieldset class="res-pick">
            <legend>{{ $house['floors']->isEmpty() ? 'Räume & Material *' : 'Material & Weiteres' }}</legend>
            @forelse ($house['others'] as $g)
                <div class="res-group"><div class="side-sub">{{ $g->name }}</div>
                    @foreach ($g->items as $r)
                        <label class="check-inline"><input type="checkbox" name="resources[]" value="{{ $r->id }}" @checked(in_array($r->id, $chosen, true)) @include('reservations._pick-data')> <i class="dot" style="{{ ColorTone::css($r->color) }}"></i>{{ $r->name }} <span class="room-state" data-res-state></span></label>
                    @endforeach
                </div>
            @empty
                <p class="muted">Noch keine Räume oder Materialien erfasst.</p>
            @endforelse
        </fieldset>
    @endif
    <p class="res-sum" data-res-sum aria-live="polite" hidden></p>
</div>
