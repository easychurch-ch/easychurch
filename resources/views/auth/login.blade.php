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
        @if ($website !== '')
            <a href="{{ $website }}" target="_blank" rel="noopener noreferrer" title="Öffentliche Webseite ({{ parse_url($website, PHP_URL_HOST) }})" aria-label="Öffentliche Webseite"><img class="login-logo {{ $logo['custom'] ? 'wide' : 'square' }}" src="{{ $logo['url'] }}" alt=""></a>
        @else
            <img class="login-logo {{ $logo['custom'] ? 'wide' : 'square' }}" src="{{ $logo['url'] }}" alt="">
        @endif
        <h1>{{ site_name() }}</h1>
    </header>
    @error('username')
        <p class="error-text login-error" role="alert">{{ $message }}</p>
    @enderror
    <div class="login-actions">
        <a class="login-btn login-btn-main" href="{{ route('auth.sso') }}">Anmelden</a>
        <p class="login-hint">Mit deinem Konto für {{ $sso }}</p>
        @if ($register)
            <a class="login-btn" href="{{ route('register') }}">Registrieren</a>
            <p class="login-hint">Mit der privaten E-Mail registrieren, die du beim Sekretariat in deinen Kontaktdaten angegeben hast.</p>
        @endif
        <button type="button" class="login-link" data-help-open>Hilfe – nicht sicher, ob du ein Login hast?</button>
    </div>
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
