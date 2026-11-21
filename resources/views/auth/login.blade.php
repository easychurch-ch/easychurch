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
    <div class="card pad sso-box">
        @error('username')
            <p class="error-text" role="alert" style="margin-top:0">{{ $message }}</p>
        @enderror
        <a class="btn btn-dark btn-block" href="{{ route('auth.sso') }}">Mit {{ \App\Support\Oidc::displayName() }} anmelden</a>
        <p class="hint">Für Mitarbeitende und Mitglieder mit Konto bei {{ \App\Support\Oidc::displayName() }}.</p>
    </div>
</div>
<a class="login-sys" href="{{ route('syslogin') }}">System-Anmeldung</a>
</body>
</html>
