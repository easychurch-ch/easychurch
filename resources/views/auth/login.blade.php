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
    $website = (string) \App\Support\Settings::get(\App\Support\Settings::CORE, 'public_website', '');
@endphp
<body>
<main class="login-choose">
    <header>
        @php $logo = logo_info(); @endphp
<img class="login-logo {{ $logo['custom'] ? 'wide' : 'square' }}" src="{{ $logo['url'] }}" alt="">
        <h1>{{ site_name() }}</h1>
        <p>Willkommen – wie möchtest du weitermachen?</p>
    </header>
    @error('username')
        <p class="error-text login-error" role="alert">{{ $message }}</p>
    @enderror
    <div class="login-tiles">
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
                <p>Mit der privaten E-Mail registrieren, die du beim Sekretariat in deinen Kontaktdaten angegeben hast.</p>
                <span class="app-arrow">{!! Icon::svg('chev-right', 14) !!}</span>
            </article>
        @endif
        <article class="app-card c-n2">
            <button type="button" class="app-cover app-cover-btn" data-help-open aria-label="Hilfe"></button>
            <div class="app-top"><span class="app-icon">{!! Icon::svg('info', 22) !!}</span></div>
            <h2>Hilfe</h2>
            <p>Nicht sicher, ob du ein Login hast?</p>
            <span class="app-arrow">{!! Icon::svg('chev-right', 14) !!}</span>
        </article>
        @if ($website !== '')
            <article class="app-card c-n4">
                <a class="app-cover" href="{{ $website }}" target="_blank" rel="noopener noreferrer" aria-label="Öffentliche Webseite"></a>
                <div class="app-top"><span class="app-icon">{!! Icon::svg('globe', 22) !!}</span></div>
                <h2>Öffentliche Webseite</h2>
                <p>{{ parse_url($website, PHP_URL_HOST) }}</p>
                <span class="app-arrow">{!! Icon::svg('chev-right', 14) !!}</span>
            </article>
        @endif
    </div>
    @if (session('notice'))
        <p class="login-note" role="status">{{ session('notice') }}</p>
    @endif
    @if (session('help_sent'))
        <p class="login-note" role="status">Danke! Wir haben dir ein E-Mail geschickt. Falls nichts ankommt, schau bitte auch im Spam-Ordner nach.</p>
    @endif
</main>

<dialog class="news-modal" id="help-modal" aria-label="Hilfe" @if ($errors->has('help_email')) data-open @endif>
    <form method="dialog" class="news-modal-head c-n2"><h3>Hilfe</h3><button class="btn btn-light btn-icon" aria-label="Schliessen">{!! Icon::svg('x', 14) !!}</button></form>
    <p>Bist du nicht sicher, ob du ein Login hast? Gib hier deine private E-Mail-Adresse ein, wir schicken dir automatisch ein E-Mail zu.</p>
    <form method="post" action="{{ route('login.help') }}" class="add-row" style="margin-bottom:0">
        @csrf
        <input type="email" name="help_email" value="{{ old('help_email') }}" placeholder="name@beispiel.ch" required maxlength="190" autocomplete="email" aria-label="E-Mail-Adresse" style="flex:1">
        <button class="btn btn-dark" type="submit">E-Mail senden</button>
    </form>
    @error('help_email')<p class="error-text" role="alert">{{ $message }}</p>@enderror
</dialog>
<script>
    (() => {
        const d = document.getElementById('help-modal');
        document.querySelector('[data-help-open]').addEventListener('click', () => d.showModal());
        d.addEventListener('click', (e) => { if (e.target === d) d.close(); });
        if (d.hasAttribute('data-open')) d.showModal();
    })();
</script>
<a class="login-sys" href="{{ route('syslogin') }}">System-Anmeldung</a>
</body>
</html>
