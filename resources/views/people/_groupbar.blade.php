{{-- Rechte Leiste der Personenliste: Gruppenauswahl in drei Bereichen (Alle hierarchisch, Teams, Kleingruppen). Klick filtert die Liste (inkl. Untergruppen). --}}
@php
    $sel = $state->filter['groups'] ?? null;
    $link = fn (?string $id) => route('people.index', $state->toQuery(['f' => array_filter(array_merge($state->filter, ['groups' => $id])), 'page' => null]));
    $contains = function (array $node, ?string $id) use (&$contains) {
        if (! $id) return false;
        if ($node['id'] === $id) return true;
        foreach ($node['children'] as $c) if ($contains($c, $id)) return true;
        return false;
    };
    $inTeams = $sel && collect($teams)->contains(fn ($g) => $g['id'] === $sel);
    $inSmall = $sel && collect($small)->contains(fn ($g) => $g['id'] === $sel);
    $tab = $inTeams ? 'teams' : ($inSmall ? 'small' : 'all');
@endphp
<div class="gbar" data-gbar>
    <div class="side-title">Gruppen</div>
    <div class="md-tabs gbar-tabs" role="tablist">
        <button type="button" class="md-tab{{ $tab === 'all' ? ' on' : '' }}" data-gtab="all">Alle</button>
        <button type="button" class="md-tab{{ $tab === 'teams' ? ' on' : '' }}" data-gtab="teams">Teams</button>
        <button type="button" class="md-tab{{ $tab === 'small' ? ' on' : '' }}" data-gtab="small">Kleingruppen</button>
    </div>
    @if ($sel)<a class="gbar-clear" href="{{ $link(null) }}">× Gruppenfilter entfernen</a>@endif

    <div data-gpane="all" @if ($tab !== 'all') hidden @endif>
        <ul class="gtree gtree-root gbar-tree">
            @foreach ($tree as $node)
                @include('people._groupbar_node', ['node' => $node])
            @endforeach
        </ul>
    </div>
    @foreach (['teams' => $teams, 'small' => $small] as $key => $items)
        <div data-gpane="{{ $key }}" @if ($tab !== $key) hidden @endif>
            <ul class="gtree gtree-root gbar-tree">
                @forelse ($items as $g)
                    <li><div class="gleaf"><a class="gbar-item{{ $sel === $g['id'] ? ' on' : '' }}" href="{{ $link($g['id']) }}">{{ $g['name'] }}<small>{{ $g['members'] }}</small></a></div></li>
                @empty
                    <li class="muted small">Keine {{ $key === 'teams' ? 'Teams' : 'Kleingruppen' }}.</li>
                @endforelse
            </ul>
        </div>
    @endforeach
</div>
<script>
    document.querySelectorAll('[data-gbar]').forEach((b) => b.querySelectorAll('[data-gtab]').forEach((t) => t.addEventListener('click', () => {
        b.querySelectorAll('[data-gtab]').forEach((x) => x.classList.toggle('on', x === t));
        b.querySelectorAll('[data-gpane]').forEach((p) => (p.hidden = p.dataset.gpane !== t.dataset.gtab));
    })));
</script>
