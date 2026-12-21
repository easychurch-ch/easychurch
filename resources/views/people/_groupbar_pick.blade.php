{{-- Kreis zum Auswählen einer Gruppe im Filter --}}
@php $on = $sel === $g['id']; @endphp
<a class="g-pick{{ $go ? ' g-go' : '' }}" href="{{ $link($on ? null : $g['id']) }}" @if ($on) aria-current="true" @endif aria-label="{{ $on ? 'Filter entfernen: ' : 'Nach Gruppe filtern: ' }}{{ $g['name'] }}" title="{{ $on ? 'Filter entfernen' : 'Nach dieser Gruppe filtern' }}"><span class="g-dot">@if ($on){!! \App\Support\Icon::svg('check', 12) !!}@endif</span></a>
