{{-- Eine Zeile im Gruppenbaum: Name, Art, Mitglieder (Link zur Personenliste), Anzahl Untergruppen, Öffnen --}}
@php use App\Support\Icon; @endphp
<span class="g-text">
    <span class="g-name{{ $node['is_active'] ? '' : ' g-off' }}">{{ $node['name'] }}</span>
    @if ($node['is_team'])<span class="tag">Team</span>@endif
    @if (! $node['is_active'])<span class="tag">inaktiv</span>@endif
    <a class="g-count" href="{{ route('people.index', ['f' => ['groups' => $node['id']]]) }}" title="Personen dieser Gruppe anzeigen">{{ $node['members'] }} {{ $node['members'] === 1 ? 'Mitglied' : 'Mitglieder' }}</a>
</span>
@if ($n)
    <span class="g-pill">{{ $n }}<span> {{ $n === 1 ? 'Untergruppe' : 'Untergruppen' }}</span></span>
    <span class="g-chev" aria-hidden="true">{!! Icon::svg('chev-down', 18) !!}</span>
@endif
<a class="btn btn-sm g-open{{ $n ? '' : ' g-go' }}" href="{{ route('people.groups.show', $node['id']) }}" aria-label="{{ $node['name'] }} öffnen">Öffnen</a>
