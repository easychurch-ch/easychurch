<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@hasSection('title')@yield('title') · @endif{{ site_name() }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <style id="design">{!! \App\Support\Design::css() !!}</style>
</head>
<body>
<div class="shell">
    @include('layouts.sidebar')

    <div class="content">
        @if (\App\Support\Settings::maintenance()['active'])
            <div role="status" style="background:#fbbf24;color:#451a03;padding:6px 16px;text-align:center;font-weight:600">{{ __('admin.system.maintenanceActive') }}</div>
        @endif
        <header class="topbar">
            <span>{{ auth()->user()?->name }}</span>
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button class="btn-link" type="submit">{{ __('nav.logout') }}</button>
            </form>
        </header>
        <main>
            @if (session('status'))
                <div class="alert alert-success" role="status" style="margin-bottom:16px">{{ session('status') }}</div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
