@php $has = ! empty($node['children']); $isSel = $sel === $node['id']; @endphp
<li class="gnode">
    @if ($has)
        <details @if ($contains($node, $sel)) open @endif>
            <summary><span class="gtri" aria-hidden="true"></span><a class="gbar-item{{ $isSel ? ' on' : '' }}" href="{{ $link($node['id']) }}">{{ $node['name'] }}<small>{{ $node['members'] }}</small></a></summary>
            <ul class="gtree">
                @foreach ($node['children'] as $child)
                    @include('people._groupbar_node', ['node' => $child])
                @endforeach
            </ul>
        </details>
    @else
        <div class="gleaf"><span class="gtri gtri-none" aria-hidden="true"></span><a class="gbar-item{{ $isSel ? ' on' : '' }}" href="{{ $link($node['id']) }}">{{ $node['name'] }}<small>{{ $node['members'] }}</small></a></div>
    @endif
</li>
