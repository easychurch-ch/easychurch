{{-- Haus mit Stockwerken. $floors aus House::split(). Mit $select sind die Räume Kästchen (Reservieren), sonst Links auf die Raumseite. --}}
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
                        <div class="room-wrap">
                            <label class="room" style="{{ ColorTone::css($r->color) }}">
                                <input type="checkbox" name="resources[]" value="{{ $r->id }}" @checked(in_array($r->id, $chosen, true)) @if (in_array($r->id, $rules, true)) data-rules="{{ route('rooms.show', $r->id) }}#rules" @endif>
                                <span class="room-name">{{ $r->name }}</span>
                                @if ($r->capacity)<span class="room-info">{{ $r->capacity }} Plätze</span>@endif
                                <span class="room-state" data-res-state></span>
                            </label>
                            <a class="room-more" href="{{ route('rooms.show', $r->id) }}" target="_blank" title="Angaben zum Raum in neuem Tab" aria-label="Angaben zu {{ $r->name }} in neuem Tab">{!! Icon::svg('info', 15) !!}</a>
                        </div>
                    @else
                        <a class="room{{ isset($now[$r->id]) ? ' is-busy' : '' }}" href="{{ route('rooms.show', $r->id) }}" style="{{ ColorTone::css($r->color) }}">
                            <span class="room-name">{{ $r->name }}</span>
                            @if ($r->capacity)<span class="room-info">{{ $r->capacity }} Plätze</span>@endif
                            <span class="room-state">{{ isset($now[$r->id]) ? 'belegt bis '.(substr($now[$r->id], 0, 10) === today()->format('Y-m-d') ? '' : dt($now[$r->id])->format('d.m. ')).dt($now[$r->id])->format('H:i') : '' }}</span>
                        </a>
                    @endif
                @endforeach
            </div>
        </div>
    @endforeach
    @unless ($below)<div class="house-ground" aria-hidden="true"></div>@endunless
</div>
