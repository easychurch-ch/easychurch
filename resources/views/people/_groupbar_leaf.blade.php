{{-- Gruppe ohne Untergruppen, Team oder Kleingruppe im Filter: die ganze Zeile wählt aus --}}
<div class="g-row g-leaf{{ $picks->has($tab, $g['id']) ? ' on' : '' }}">
    @include('people._groupbar_pick', ['g' => $g, 'go' => true])
    <span class="g-name">{{ $g['name'] }}</span>
    @include('people._groupbar_open')
    <small class="g-count" title="{{ $g['members'] === 1 ? 'Mitglied' : 'Mitglieder' }}">{{ $g['members'] }}</small>
</div>
