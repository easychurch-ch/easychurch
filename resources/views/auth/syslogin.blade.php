<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>System-Anmeldung · {{ site_name() }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
<div class="login">
    <form class="card pad" method="post" action="{{ url('/login') }}">
        @csrf
        @php $logo = logo_info(); @endphp
<img class="login-logo {{ $logo["custom"] ? "wide" : "square" }}" src="{{ $logo["url"] }}" alt="">
        <h1>System-Anmeldung</h1>
        <p class="muted small">Nicht für Mitarbeiter</p>
        <label class="field">Benutzername
            <input type="text" name="username" value="{{ old('username') }}" autocomplete="username" required autofocus>
        </label>
        <label class="field">Passwort
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        @if (session('notice'))
            <p class="error-text" role="status">{{ session('notice') }}</p>
        @endif
        @error('username')
            <p class="error-text" role="alert">{{ $message }}</p>
        @enderror
        <div class="actions">
            <button class="btn btn-primary" type="submit">Anmelden</button>
        </div>
    </form>
</div>
</body>
</html>
