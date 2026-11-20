<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@hasSection('title')@yield('title') · @endif{{ config('easychurch.site_name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
@php
    $user = auth()->user();
    $navLink = fn (string $route) => request()->routeIs($route) ? 'aria-current=page' : '';
@endphp
<div class="shell">
    <aside class="sidebar">
        <a class="brand" href="{{ route('home') }}">{{ config('easychurch.site_name') }}</a>
        <nav aria-label="Hauptmenü">
            <a href="{{ route('home') }}" {{ $navLink('home') }}>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/></svg>
                Portal
            </a>

            @if ($user?->hasTier('staff') && $user->can('people.read'))
                <a href="{{ route('people.index') }}" {{ $navLink('people.*') }}>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2"/><circle cx="12" cy="11" r="3"/><path d="M7 20a5 5 0 0 1 10 0"/><path d="M8 2v2M16 2v2"/></svg>
                    {{ __('nav.people') }}
                </a>
            @endif

            @if ($user?->hasTier('admin'))
                <div class="section" role="presentation">Administration</div>
                <a href="{{ route('admin.migration') }}" {{ $navLink('admin.migration*') }}>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/><path d="M3 12c0 1.66 4 3 9 3s9-1.34 9-3"/></svg>
                    Migration
                    <span class="badge-new">Neu</span>
                </a>
            @endif
        </nav>
        <div class="foot">easychurch {{ config('app.version', '0.1') }}</div>
    </aside>

    <div class="content">
        <header class="topbar">
            <span>{{ $user?->name }}</span>
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button class="btn-link" type="submit">Abmelden</button>
            </form>
        </header>
        <main>
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
