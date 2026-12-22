{{-- Auswahl Alle / Meine / Meine Gruppen für Kalender, Belegungsplan und Liste. $url: fn (?string $who): string --}}
<div class="seg seg-who" role="group" aria-label="Reservationen eingrenzen">
    <a class="{{ $who === null ? 'active' : '' }}" href="{{ $url(null) }}" title="Alle Reservationen">Alle</a>
    <a class="{{ $who === 'me' ? 'active' : '' }}" href="{{ $url('me') }}" title="Reservationen, die du gebucht hast">Meine</a>
    @if ($hasOwnGroups || $who === 'groups')<a class="{{ $who === 'groups' ? 'active' : '' }}" href="{{ $url('groups') }}" title="Gebucht für deine Gruppen, Teams und Kleingruppen">Meine Gruppen</a>@endif
</div>
