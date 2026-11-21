<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anmelden · {{ site_name() }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <script>try{var t=localStorage.getItem('ec-theme')||"light";if(t==='system')t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';if(t==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script>
</head>
@php
    use App\Support\Icon;
    $sso = \App\Support\Oidc::displayName();
    $register = (bool) \App\Http\Controllers\Admin\AuthSettingsController::get('registration_open');
@endphp
<body>
<main class="login-choose">
    <header>
        @php $logo = logo_info(); @endphp
<img class="login-logo {{ $logo["custom"] ? "wide" : "square" }}" src="{{ $logo["url"] }}" alt="">
        <h1>{{ site_name() }}</h1>
        <p>Willkommen – wie möchtest du weitermachen?</p>
    </header>
    @error('username')
        <p class="error-text login-error" role="alert">{{ $message }}</p>
    @enderror
    <div class="login-tiles{{ $register ? '' : ' single' }}">
        <article class="app-card c-groups">
            <a class="app-cover" href="{{ route('auth.sso') }}" aria-label="Anmelden"></a>
            <div class="app-top"><span class="app-icon">{!! Icon::svg('user', 22) !!}</span></div>
            <h2>Anmelden</h2>
            <p>Für Mitarbeitende und Mitglieder mit einem Konto für {{ $sso }}.</p>
            <span class="app-arrow">{!! Icon::svg('chev-right', 14) !!}</span>
        </article>
        @if ($register)
            <article class="app-card c-n3">
                <a class="app-cover" href="{{ route('register') }}" aria-label="Registrieren"></a>
                <div class="app-top"><span class="app-icon">{!! Icon::svg('user-plus', 22) !!}</span></div>
                <h2>Registrieren</h2>
                <p>Noch kein Konto? Zugang anfragen – das Sekretariat schaltet dich frei.</p>
                <span class="app-arrow">{!! Icon::svg('chev-right', 14) !!}</span>
            </article>
        @endif
    </div>
</main>
<a class="login-sys" href="{{ route('syslogin') }}">System-Anmeldung</a>
</body>
</html>
