{{-- Unscheinbarer Link nach dem Namen: öffnet die Gruppe, das Team oder die Kleingruppe in einem neuen Tab --}}
<a class="g-tab" href="{{ route($tab === 'small' ? 'people.small.show' : 'people.groups.show', $g['id']) }}" target="_blank" rel="noopener" title="In neuem Tab öffnen" aria-label="{{ $g['name'] }} in neuem Tab öffnen">{!! \App\Support\Icon::svg('external', 13) !!}</a>
