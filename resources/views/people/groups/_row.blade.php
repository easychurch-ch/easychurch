{{-- Eine Zeile im Gruppenbaum: Name (Klick = eine Ebene tiefer), Art, Mitglieder, Bearbeiten --}}
<span class="grow">
    <a class="gname{{ $node['is_active'] ? '' : ' muted' }}" href="{{ $has ? route('people.groups', ['parent' => $node['id']]) : route('people.groups.show', $node['id']) }}">{{ $node['name'] }}</a>
    @if ($node['is_team'])<span class="tag">Team</span>@endif
    @if ($node['is_small_group'])<span class="tag tag-open">Kleingruppe</span>@endif
    @if (! $node['is_active'])<span class="tag">inaktiv</span>@endif
    <a class="gcount" href="{{ route('people.index', ['f' => ['groups' => $node['id']]]) }}" title="Personen dieser Gruppe anzeigen">{{ $node['members'] }} {{ $node['members'] === 1 ? 'Mitglied' : 'Mitglieder' }}</a>
    <a class="gedit btn-link" href="{{ route('people.groups.show', $node['id']) }}">Bearbeiten</a>
</span>
