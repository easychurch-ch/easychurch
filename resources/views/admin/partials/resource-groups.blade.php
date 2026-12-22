{{-- Gruppen für Buchungseinheiten und Material. $groups --}}
<details class="card pad res-groups"><summary>Gruppen verwalten</summary>
    <p class="muted small">Gruppen ordnen Buchungseinheiten und Material im Belegungsplan und im Filter der Reservationen.</p>
    <ul class="team-list">@foreach ($groups as $g)<li>{{ $g->name }}<form class="inline" method="post" action="{{ route('admin.resource-groups.destroy', $g->id) }}">@csrf @method('delete')<button class="slot-x" data-confirm="Gruppe «{{ $g->name }}» löschen? Buchungseinheiten und Material darin bleiben." aria-label="{{ $g->name }} löschen">×</button></form></li>@endforeach</ul>
    <form class="btn-row" method="post" action="{{ route('admin.resource-groups.save') }}">@csrf<input name="name" placeholder="Neue Gruppe, z. B. Technik" aria-label="Neue Gruppe" maxlength="120" required><button class="btn btn-dark btn-sm">Hinzufügen</button></form>
</details>
