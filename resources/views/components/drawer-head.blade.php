{{-- Kopf der Schublade mit Schliessen-Knopf (nur Handy/Tablet sichtbar) --}}
<div class="drawer-head"><b>{{ $slot }}</b><button type="button" class="btn btn-light btn-icon" data-drawer-close aria-label="Ausblenden">{!! \App\Support\Icon::svg('chev-right', 16) !!}</button></div>
