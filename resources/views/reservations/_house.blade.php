{{-- Haus mit Stockwerken. $floors aus House::split(). Mit $select sind es Buchungseinheiten als Kästchen (Reservieren; $r->rooms aus Units::withRooms), sonst Räume als Links auf die Raumseite. --}}
@php
    use App\Modules\Reservations\House;
    use App\Support\ColorTone;
    use App\Support\Icon;
    $below = false;
@endphp
<div class="house">
    <div class="house-roof" aria-hidden="true"><i></i></div>
    @foreach ($floors as $f)
        @if ($f->level < 0 && ! $below)
            @php $below = true; @endphp
            <div class="house-ground" aria-hidden="true"></div>
        @endif
        <div class="house-floor{{ $f->level < 0 ? ' below' : '' }}" role="group" aria-label="{{ $f->name }}">
            <div class="house-label">{{ $f->name }}</div>
            <div class="house-rooms">
                @foreach ($f->items as $r)
                    @if ($select ?? false)
                        @php $many = $r->rooms->count() > 1; @endphp
                        <div class="room-wrap{{ $many ? ' multi' : '' }}">
                            <label class="room" style="{{ ColorTone::css($r->color) }}">
                                <input type="checkbox" name="resources[]" value="{{ $r->id }}" @checked(in_array($r->id, $chosen, true)) @include('reservations._pick-data')>
                                <span class="room-name">{{ $r->name }}</span>
                                @if ($r->capacity)<span class="room-info">{{ $r->capacity }} Plätze</span>@endif
                                <span class="room-state" data-res-state></span>
                            </label>
                            @if ($many)
                                <div class="room-parts"><small>{{ $r->rooms->count() }} Räume:</small>@foreach ($r->rooms as $m)<a href="{{ route('rooms.show', $m->id) }}" target="_blank" title="Angaben zu {{ $m->name }} in neuem Tab">{{ $m->name }}</a>@endforeach</div>
                            @else
                                <a class="room-more" href="{{ route('rooms.show', $r->rooms->first()->id ?? $r->id) }}" target="_blank" title="Angaben zum Raum in neuem Tab" aria-label="Angaben zu {{ $r->name }} in neuem Tab">{!! Icon::svg('info', 15) !!}</a>
                            @endif
                        </div>
                    @else
                        <a class="room{{ $r->until ? ' is-busy' : '' }}{{ $r->bookable ? '' : ' no-book' }}" href="{{ route('rooms.show', $r->id) }}" style="{{ ColorTone::css($r->color) }}">
                            <span class="room-name">{{ $r->name }}</span>
                            @if ($r->capacity)<span class="room-info">{{ $r->capacity }} Plätze</span>@endif
                            @unless ($r->bookable)<span class="room-info">nicht buchbar</span>@endunless
                            <span class="room-state">{{ $r->until ? 'belegt bis '.(substr($r->until, 0, 10) === today()->format('Y-m-d') ? '' : dt($r->until)->format('d.m. ')).dt($r->until)->format('H:i') : '' }}</span>
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    @endforeach
    @unless ($below)<div class="house-ground" aria-hidden="true"></div>@endunless
</div>
