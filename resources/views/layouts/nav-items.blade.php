{{-- Menüpunkte eines Teils des Hauptmenüs. Unterseiten erscheinen beim offenen Punkt; untergeordnete Punkte (Darstellung → Menü) ebenso oder mit dem Pfeil --}}
@php use App\Support\Icon; use App\Support\Navigation; @endphp
<ul class="nav nav-section">
    @foreach ($items as $i)
        @php $todo = Navigation::sumTodos(array_column(Navigation::flatten([$i]), 'todo')); $nested = $i['nested'] ?? []; $open = Navigation::isOpen($i); @endphp
        <li{!! $nested ? ' class="has-nested"' : '' !!}>
            <a class="nav-link{{ $i['active'] ? ' active' : '' }}" data-nav="{{ $i['key'] }}" href="{{ $i['url'] }}" @if ($i['active']) aria-current="page" @endif>{!! Icon::svg($i['icon'], 16) !!}<span>{{ $i['label'] }}</span>@if ($todo)<span class="badge badge-{{ $todo['level'] }}" title="{{ $todo['label'] }}">{{ $todo['count'] }}</span>@endif</a>
            @if ($nested)<button type="button" class="nav-toggle" data-nav-toggle aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="nested-{{ $i['key'] }}" aria-label="Untergeordnete Menüpunkte von {{ $i['label'] }}">{!! Icon::svg('chev-down', 14) !!}</button>@endif
            @if ($i['active'] && ! empty($i['children']))
                @include('layouts.nav-sub', ['children' => $i['children']])
            @endif
            @if ($nested)
                <ul class="subnav" id="nested-{{ $i['key'] }}"{{ $open ? '' : ' hidden' }}>
                    @foreach ($nested as $c)
                        <li>
                            <a class="sub-link sub-app{{ $c['active'] ? ' active' : '' }}" data-nav="{{ $c['key'] }}" href="{{ $c['url'] }}" @if ($c['active']) aria-current="page" @endif>{!! Icon::svg($c['icon'], 14) !!}<span>{{ $c['label'] }}</span>@if (! empty($c['todo']))<span class="badge badge-{{ $c['todo']['level'] }}" title="{{ $c['todo']['label'] }}">{{ $c['todo']['count'] }}</span>@endif</a>
                            @if ($c['active'] && ! empty($c['children']))
                                @include('layouts.nav-sub', ['children' => $c['children']])
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </li>
    @endforeach
</ul>
