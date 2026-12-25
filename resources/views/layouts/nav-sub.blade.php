{{-- Unterseiten des offenen Menüpunkts --}}
<ul class="subnav">
    @foreach ($children as $c)
        <li><a class="sub-link{{ $c['active'] ? ' active' : '' }}" href="{{ $c['url'] }}">{{ $c['label'] }}@if (! empty($c['todo']))<span class="badge badge-{{ $c['todo']['level'] }}" title="{{ $c['todo']['label'] }}">{{ $c['todo']['count'] }}</span>@endif</a></li>
    @endforeach
</ul>
