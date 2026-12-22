{{-- Rechte Leiste der Personenliste: Gruppenauswahl in drei Reitern (Alle hierarchisch, Teams, Kleingruppen). Das Kästchen nimmt eine Gruppe (inkl. Untergruppen) zum Filter dazu, die Zeile klappt auf. Jeder Reiter hat seine eigene, dauerhaft gemerkte Auswahl (GroupPicks). --}}
@php
    $contains = function (array $node) use (&$contains, $picks) {
        if ($picks->has('all', $node['id'])) return true;
        foreach ($node['children'] as $c) if ($contains($c)) return true;
        return false;
    };
@endphp
<div class="gbar" data-gbar>
    <div class="side-title">Gruppen</div>
    <div class="md-tabs gbar-tabs" role="tablist">
        @foreach (\App\Modules\People\GroupPicks::TABS as $key => $label)
            <a class="md-tab{{ $picks->tab === $key ? ' on' : '' }}" role="tab" aria-selected="{{ $picks->tab === $key ? 'true' : 'false' }}" data-gtab="{{ $key }}" href="{{ $picks->open($key) }}">{{ $label }}</a>
        @endforeach
    </div>
    @if (! empty($state->filter['groups']))
        <a class="gbar-clear" href="{{ $picks->clear() }}">{!! \App\Support\Icon::svg('x', 14) !!}Filter entfernen</a>
    @endif

    <div data-gpane="all" @if ($picks->tab !== 'all') hidden @endif>
        <ul class="gtree gtree-root gbar-tree">
            @foreach ($tree as $node)
                @include('people._groupbar_node', ['node' => $node, 'tab' => 'all'])
            @endforeach
        </ul>
    </div>
    @foreach (['teams' => $teams, 'small' => $small] as $key => $items)
        <div data-gpane="{{ $key }}" @if ($picks->tab !== $key) hidden @endif>
            <ul class="gtree gtree-root gbar-tree">
                @forelse ($items as $g)
                    <li>@include('people._groupbar_leaf', ['g' => $g, 'tab' => $key])</li>
                @empty
                    <li class="muted small">Keine {{ $key === 'teams' ? 'Teams' : 'Kleingruppen' }}.</li>
                @endforelse
            </ul>
        </div>
    @endforeach
</div>
<script>
    document.querySelectorAll('[data-gbar]').forEach((b) => {
        // Nach dem Auswählen oder Reiterwechsel lädt die Seite neu: aufgeklappte Gruppen, Position und (Handy) die offene Schublade behalten, damit man weitere wählen kann
        const store = 'ec-gbar', trees = [...b.querySelectorAll('.gbar-tree')], drawer = b.closest('[data-drawer]');
        const keep = (stay) => {
            try {
                sessionStorage.setItem(store, JSON.stringify({
                    open: [...b.querySelectorAll('details[open]')].map((d) => d.dataset.gid),
                    top: trees.map((x) => x.scrollTop), drawerTop: drawer ? drawer.scrollTop : 0, drawer: !!drawer && drawer.classList.contains('open'), stay,
                }));
            } catch (e) {}
        };
        (b.closest('.rightbar') || b).addEventListener('click', (e) => {   // auch die Box «Mitarbeiter» darüber
            if (e.target.closest('.g-pick, .gbar-clear')) keep(false);
            else if (e.target.closest('[data-gtab]')) keep(true);   // nach dem Reiterwechsel wählt man erst: Schublade bleibt offen
        });
        let was = null;
        try { was = JSON.parse(sessionStorage.getItem(store)); sessionStorage.removeItem(store); } catch (e) {}
        if (!was) return;
        b.querySelectorAll('details').forEach((d) => { if (was.open.includes(d.dataset.gid)) d.open = true; });
        trees.forEach((x, i) => (x.scrollTop = was.top[i] || 0));
        if (was.drawer) {
            drawer.setAttribute('data-drawer-resume', was.drawerTop);
            if (was.stay) drawer.setAttribute('data-drawer-stay', '');
        }
    });
</script>
