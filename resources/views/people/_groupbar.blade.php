{{-- Rechte Leiste der Personenliste: Gruppenauswahl in drei Bereichen (Alle hierarchisch, Teams, Kleingruppen). Der Kreis nimmt eine Gruppe (inkl. Untergruppen) zum Filter dazu, die Zeile klappt auf. Kombinieren geht nur innerhalb eines Bereichs (GroupPicks). --}}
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
            <button type="button" class="md-tab{{ $picks->tab === $key ? ' on' : '' }}" data-gtab="{{ $key }}" @if ($url = $picks->restore($key)) data-href="{{ $url }}" @endif>{{ $label }}</button>
        @endforeach
    </div>
    @if (! empty($state->filter['groups']))
        <a class="gbar-clear" href="{{ $picks->clear() }}">× Gruppenfilter entfernen</a>
        <p class="gbar-hint muted small" data-ghint="{{ $picks->tab }}" hidden>Die Liste zeigt noch die Auswahl aus «{{ \App\Modules\People\GroupPicks::TABS[$picks->tab] }}», bis du hier etwas wählst.</p>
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
        const hint = b.querySelector('[data-ghint]');
        b.querySelectorAll('[data-gtab]').forEach((t) => t.addEventListener('click', () => {
            if (t.dataset.href) { keep(); location.href = t.dataset.href; return; }   // gemerkte Auswahl dieses Bereichs gilt wieder
            b.querySelectorAll('[data-gtab]').forEach((x) => x.classList.toggle('on', x === t));
            b.querySelectorAll('[data-gpane]').forEach((p) => (p.hidden = p.dataset.gpane !== t.dataset.gtab));
            if (hint) hint.hidden = hint.dataset.ghint === t.dataset.gtab;
        }));

        // Nach dem Auswählen lädt die Seite neu: aufgeklappte Gruppen, Position und (Handy) die offene Schublade behalten, damit man weitere wählen kann
        const store = 'ec-gbar', trees = [...b.querySelectorAll('.gbar-tree')], drawer = b.closest('[data-drawer]');
        const keep = () => {
            try {
                sessionStorage.setItem(store, JSON.stringify({
                    open: [...b.querySelectorAll('details[open]')].map((d) => d.dataset.gid),
                    top: trees.map((x) => x.scrollTop), drawerTop: drawer ? drawer.scrollTop : 0, drawer: !!drawer && drawer.classList.contains('open'),
                }));
            } catch (e) {}
        };
        b.addEventListener('click', (e) => { if (e.target.closest('.g-pick')) keep(); });
        let was = null;
        try { was = JSON.parse(sessionStorage.getItem(store)); sessionStorage.removeItem(store); } catch (e) {}
        if (!was) return;
        b.querySelectorAll('details').forEach((d) => { if (was.open.includes(d.dataset.gid)) d.open = true; });
        trees.forEach((x, i) => (x.scrollTop = was.top[i] || 0));
        if (was.drawer) drawer.setAttribute('data-drawer-resume', was.drawerTop);
    });
</script>
