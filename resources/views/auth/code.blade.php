<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Code eingeben · {{ site_name() }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
<div class="login">
    <form class="card pad" method="post" action="{{ route('login.code.check') }}">
        @csrf
        @php $logo = logo_info(); @endphp
        <img class="login-logo {{ $logo['custom'] ? 'wide' : 'square' }}" src="{{ $logo['url'] }}" alt="">
        <h1>Code eingeben</h1>
        <p class="muted small">Öffne deine Authenticator-App und gib den sechsstelligen Code ein. Handy nicht dabei? Dann nimm einen Notfallcode.</p>
        <label class="field">Code
            <input type="text" name="code" autocomplete="one-time-code" maxlength="40" required autofocus>
        </label>
        @error('code')
            <p class="error-text" role="alert">{{ $message }}</p>
        @enderror
        <div class="actions">
            <button class="btn btn-primary" type="submit">Anmelden</button>
            <a class="btn" href="{{ route('syslogin') }}">Abbrechen</a>
        </div>
    </form>
</div>
</body>
</html>
