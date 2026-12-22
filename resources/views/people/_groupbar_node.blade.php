{{-- Gruppe im Filter: Kästchen wählt aus (nochmals: Filter weg), die Zeile klappt die Untergruppen auf; ohne Untergruppen wählt die ganze Zeile --}}
@php $n = count($node['children']); @endphp
<li>
    @if ($n)
        <details data-gid="{{ $node['id'] }}" @if ($contains($node)) open @endif>
            <summary class="g-row{{ $picks->has($tab, $node['id']) ? ' on' : '' }}">
                @include('people._groupbar_pick', ['g' => $node, 'go' => false])
                <span class="g-name" title="{{ $node['members'] }} {{ $node['members'] === 1 ? 'Mitglied' : 'Mitglieder' }}">{{ $node['name'] }}</span>
                @include('people._groupbar_open', ['g' => $node])
                <span class="g-pill" title="{{ $n }} {{ $n === 1 ? 'Untergruppe' : 'Untergruppen' }}">{{ $n }}</span>
                <span class="g-chev" aria-hidden="true">{!! \App\Support\Icon::svg('chev-down', 18) !!}</span>
            </summary>
            <ul class="gtree">
                @foreach ($node['children'] as $child)
                    @include('people._groupbar_node', ['node' => $child])
                @endforeach
            </ul>
        </details>
    @else
        @include('people._groupbar_leaf', ['g' => $node])
    @endif
</li>
