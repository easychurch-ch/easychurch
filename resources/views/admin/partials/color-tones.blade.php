@php $tones = \App\Support\ColorTone::for($color); @endphp
<div class="tones" data-tones>
    <span><input type="color" name="color" value="{{ $color }}" aria-label="Grundfarbe"> Grundfarbe</span>
    <span class="tone">Hell <span class="ev-badge" data-tone="light" style="--c: {{ $tones['light'] }}" title="{{ $tones['light'] }}">{{ $name }}</span></span>
    <span class="tone dark">Dunkel <span class="ev-badge" data-tone="dark" style="--c: {{ $tones['dark'] }}" title="{{ $tones['dark'] }}">{{ $name }}</span></span>
</div>
