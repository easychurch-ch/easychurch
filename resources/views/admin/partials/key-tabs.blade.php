{{-- Tabs der Schlüsselverwaltung --}}
<nav class="tabs" aria-label="Schlüsselverwaltung">
    @foreach (['admin.keys' => 'Schlüssel', 'admin.keys.people' => 'Personen', 'admin.keys.name' => 'Namenschablone'] as $r => $label)
        @continue($r === 'admin.keys.people' && Gate::denies('keys.view'))
        <a class="tab @if (request()->routeIs($r)) active @endif" href="{{ route($r) }}" @if (request()->routeIs($r)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
