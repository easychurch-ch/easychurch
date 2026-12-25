{{-- Tabs der Schlüsselverwaltung --}}
<nav class="tabs" aria-label="Schlüsselverwaltung">
    @foreach (['admin.keys' => 'Schlüssel', 'admin.keys.name' => 'Namenschablone'] as $r => $label)
        <a class="tab @if (request()->routeIs($r)) active @endif" href="{{ route($r) }}" @if (request()->routeIs($r)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
