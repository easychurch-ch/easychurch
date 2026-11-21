<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Anmelden · {{ site_name() }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
<div class="login">
    <form class="card pad" method="post" action="{{ url('/login') }}">
        @csrf
        <h1>{{ site_name() }}</h1>
        <p class="muted">Bitte melde dich an.</p>
        <label class="field">Benutzername
            <input type="text" name="username" value="{{ old('username') }}" autocomplete="username" required autofocus>
        </label>
        <label class="field">Passwort
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        @error('username')
            <p class="error-text" role="alert">{{ $message }}</p>
        @enderror
        <div class="actions">
            <button class="btn btn-primary" type="submit">Anmelden</button>
        </div>
    </form>
    @if (\App\Support\Oidc::enabled())
        <div class="card pad sso-box">
            <a class="btn btn-dark btn-block" href="{{ route('auth.sso') }}">Mit {{ \App\Support\Oidc::displayName() }} anmelden</a>
            <p class="hint">Für Mitarbeitende und Mitglieder mit Konto bei {{ \App\Support\Oidc::displayName() }}.</p>
        </div>
    @endif
</div>
</body>
</html>
