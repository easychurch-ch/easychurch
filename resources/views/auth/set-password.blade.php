<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Passwort wählen · {{ site_name() }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
<div class="login">
    <div class="card pad">
        @php $logo = logo_info(); @endphp
        <img class="login-logo {{ $logo['custom'] ? 'wide' : 'square' }}" src="{{ $logo['url'] }}" alt="">
        <h1>Passwort wählen</h1>
        <p class="login-note-light" role="status">Danke, deine E-Mail-Adresse ist bestätigt.</p>
        <p>Hallo {{ $user->name }}. Dein Benutzername ist <strong>{{ $user->username }}</strong>. Wähle jetzt dein Passwort (mindestens 10 Zeichen, Buchstaben und Ziffern).</p>
        @if ($errors->any())<p class="error-text" role="alert">{{ $errors->first() }}</p>@endif
        <form method="post" action="{{ request()->fullUrl() }}" class="stack">
            @csrf
            <label class="field">Passwort <input type="password" name="password" required minlength="10" autocomplete="new-password" autofocus></label>
            <label class="field">Passwort wiederholen <input type="password" name="password_confirmation" required minlength="10" autocomplete="new-password"></label>
            <div class="actions"><button class="btn btn-primary" type="submit">Passwort speichern und anmelden</button></div>
        </form>
    </div>
</div>
</body>
</html>