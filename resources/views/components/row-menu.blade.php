{{-- Drei-Punkte-Menü mit Werten zum Kopieren. $items: list<array{label, value}>. Ohne Einträge erscheint nichts. --}}
@props(['items' => [], 'name' => ''])
@if ($items)
    <details class="row-menu">
        <summary title="Weitere Aktionen" aria-label="Menü {{ $name }}">⋯</summary>
        <div class="row-panel" role="menu">
            @foreach ($items as $i)
                @if (isset($i['post']))
                    <form method="post" action="{{ $i['post'] }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from($i['confirm']) }})">@csrf <button type="submit" role="menuitem">{{ $i['label'] }}</button></form>
                @elseif (isset($i['href']))
                    <a role="menuitem" href="{{ $i['href'] }}">{{ $i['label'] }}</a>
                @elseif (isset($i['url']))
                    <button type="button" role="menuitem" data-copy-url="{{ $i['url'] }}">{{ $i['label'] }}</button>
                @else
                    <button type="button" role="menuitem" data-copy="{{ $i['value'] }}">{{ $i['label'] }}<small>{{ $i['value'] }}</small></button>
                @endif
            @endforeach
        </div>
    </details>
@endif
