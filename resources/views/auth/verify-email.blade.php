<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>E-Mail bestätigen · {{ site_name() }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body>
<div class="login">
    <div class="card pad">
        @php $logo = logo_info(); @endphp
        <img class="login-logo {{ $logo['custom'] ? 'wide' : 'square' }}" src="{{ $logo['url'] }}" alt="">
        <h1>E-Mail bestätigen</h1>
        <p>Hallo {{ $user->name }}, bevor es losgeht, bestätige bitte deine E-Mail-Adresse.</p>
        @if ($sent)
            <p class="login-note-light" role="status">Wir haben ein E-Mail an <strong>{{ $user->email }}</strong> geschickt. Klicke auf den Link darin. Schau bitte auch im Spam-Ordner nach.</p>
        @elseif ($user->email)
            <p>Wir schicken den Bestätigungslink an <strong>{{ $user->email }}</strong>.</p>
        @else
            <p>Für dein Konto ist noch keine E-Mail-Adresse hinterlegt. Gib sie hier ein.</p>
        @endif
        @error('email')<p class="error-text" role="alert">{{ $message }}</p>@enderror
        @if ($user->email)
            <form method="post" action="{{ route('verification.send') }}" class="actions">
                @csrf
                <button class="btn btn-primary" type="submit">{{ $sent ? 'E-Mail nochmals senden' : 'Bestätigungs-E-Mail senden' }}</button>
            </form>
        @endif
        <details style="margin-top:14px" @if (! $user->email) open @endif>
            <summary class="muted small" style="cursor:pointer">{{ $user->email ? 'Falsche Adresse?' : 'E-Mail-Adresse eingeben' }}</summary>
            <form method="post" action="{{ route('verification.change') }}" class="add-row" style="margin-top:8px">
                @csrf @method('put')
                <input type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="190" autocomplete="email" aria-label="E-Mail-Adresse" style="flex:1">
                <button class="btn btn-dark" type="submit">Speichern und senden</button>
            </form>
        </details>
        <form method="post" action="{{ route('logout') }}" style="margin-top:16px">
            @csrf
            <button class="btn btn-light" type="submit">Abmelden</button>
        </form>
    </div>
</div>
</body>
</html>
