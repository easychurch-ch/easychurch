{{-- Drei-Punkte-Menü mit Werten zum Kopieren. $items: list<array{label, value}>. Ohne Einträge erscheint nichts. --}}
@props(['items' => [], 'name' => ''])
@if ($items)
    <details class="row-menu">
        <summary title="Kopieren …" aria-label="Kontaktmenü {{ $name }}">⋯</summary>
        <div class="row-panel" role="menu">
            @foreach ($items as $i)
                <button type="button" role="menuitem" data-copy="{{ $i['value'] }}">{{ $i['label'] }}<small>{{ $i['value'] }}</small></button>
            @endforeach
        </div>
    </details>
@endif
