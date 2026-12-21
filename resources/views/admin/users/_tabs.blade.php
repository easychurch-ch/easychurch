{{-- Tabs der Benutzer-Seite; ohne SSO über eine Synology gibt es nur die easychurch-Benutzer und keine Tabs --}}
@if (\App\Support\SynologyUsers::available())
    <nav class="tabs" aria-label="Benutzer">
        @foreach (['admin.users' => __('admin.users.tab'), 'admin.users.synology' => __('admin.synologyUsers.title')] as $r => $label)
            <a class="tab @if (request()->routeIs($r)) active @endif" href="{{ route($r) }}" @if (request()->routeIs($r)) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
@endif
