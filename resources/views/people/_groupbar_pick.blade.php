{{-- Kästchen: nimmt eine Gruppe im Filter dazu oder wieder weg --}}
@php $on = $picks->has($tab, $g['id']); @endphp
<a class="g-pick{{ $go ? ' g-go' : '' }}" href="{{ $picks->toggle($tab, $g['id']) }}" @if ($on) aria-current="true" @endif aria-label="{{ $on ? 'Aus dem Filter nehmen: ' : 'Nach Gruppe filtern: ' }}{{ $g['name'] }}" title="{{ $on ? 'Aus dem Filter nehmen' : 'Nach dieser Gruppe filtern' }}"><span class="g-box">@if ($on){!! \App\Support\Icon::svg('check', 12) !!}@endif</span></a>
