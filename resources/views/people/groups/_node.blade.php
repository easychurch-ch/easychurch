@php
    $has = ! empty($node['children']);

@endphp
<li class="gnode">
    @if ($has)
        <details @if ($open ?? false) open @endif>
            <summary>
                <span class="gtri" aria-hidden="true"></span>
                @include('people.groups._row', ['node' => $node, 'has' => true])
            </summary>
            <ul class="gtree">
                @foreach ($node['children'] as $child)
                    @include('people.groups._node', ['node' => $child, 'open' => false])
                @endforeach
            </ul>
        </details>
    @else
        <div class="gleaf"><span class="gtri gtri-none" aria-hidden="true"></span>@include('people.groups._row', ['node' => $node, 'has' => false])</div>
    @endif
</li>
