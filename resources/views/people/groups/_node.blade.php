{{-- Knoten im Gruppenbaum: ganze Zeile klappt auf, «Öffnen» öffnet die Gruppe; ohne Untergruppen ist die ganze Zeile der Link --}}
@php $n = count($node['children']); @endphp
<li>
    @if ($n)
        <details>
            <summary class="g-row">
                @include('people.groups._row', ['node' => $node, 'n' => $n])
            </summary>
            <ul class="gtree">
                @foreach ($node['children'] as $child)
                    @include('people.groups._node', ['node' => $child])
                @endforeach
            </ul>
        </details>
    @else
        <div class="g-row g-leaf">@include('people.groups._row', ['node' => $node, 'n' => 0])</div>
    @endif
</li>
