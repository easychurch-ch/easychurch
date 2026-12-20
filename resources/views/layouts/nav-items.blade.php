{{-- Menüpunkte eines Abschnitts im Hauptmenü (eigene Menüpunkte, Synology-Dienste, Plugins) --}}
<ul class="nav nav-section">
    @foreach ($items as $i)
        <li>
            <a class="nav-link{{ $i['active'] ? ' active' : '' }}" href="{{ $i['url'] }}" @if ($i['active']) aria-current="page" @endif>{!! \App\Support\Icon::svg($i['icon'], 16) !!}<span>{{ $i['label'] }}</span>@if (! empty($i['todo']))<span class="badge badge-{{ $i['todo']['level'] }}" title="{{ $i['todo']['label'] }}">{{ $i['todo']['count'] }}</span>@endif</a>
            @if ($i['active'] && ! empty($i['children']))
                <ul class="subnav">
                    @foreach ($i['children'] as $c)
                        <li><a class="sub-link{{ $c['active'] ? ' active' : '' }}" href="{{ $c['url'] }}">{{ $c['label'] }}</a></li>
                    @endforeach
                </ul>
            @endif
        </li>
    @endforeach
</ul>
