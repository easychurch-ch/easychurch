{{--
    Lasche am rechten Rand (nur Handy/Tablet): öffnet die Schublade mit der id aus «for» (Element mit Klasse «drawer» und data-drawer).
    Punkt an der Lasche = es ist etwas ausgewählt bzw. ausgeblendet. Auf dem PC steht die Leiste fest neben dem Inhalt.
--}}
@props(['for', 'label', 'active' => false])
<button type="button" class="drawer-tab{{ $active ? ' on' : '' }}" data-drawer-open="{{ $for }}" aria-controls="{{ $for }}" aria-expanded="false" aria-label="{{ $label }} einblenden">{!! \App\Support\Icon::svg('filter', 14) !!}<span>{{ $label }}</span></button>
