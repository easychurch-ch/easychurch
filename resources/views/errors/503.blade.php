@php
    // Wartungsseite (503): bei «Wartungsmodus» in der Systemadministration und bei php artisan down.
    // Eigenständig (Stile inline, keine Abhängigkeit vom Layout); Name und Logo nur, wenn die Datenbank antwortet.
    try { $name = site_name(); } catch (\Throwable) { $name = config('easychurch.site_name') ?: 'easychurch'; }
    try { $logo = logo_info()['url']; } catch (\Throwable) { $logo = asset('img/easychurch-logo.webp'); }
    $text = trim((string) ($text ?? ''));
    $logout = (bool) ($logout ?? false);
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="60">
    <meta name="robots" content="noindex">
    <title>Wartungsarbeiten · {{ $name }}</title>
    @include('errors.partials.maintenance-style')
</head>
<body>
<main class="mt-card" role="main">
    <header class="mt-head"><img src="{{ $logo }}" alt="{{ $name }}"></header>
    <div class="mt-body">
        <div class="mt-icon" aria-hidden="true">
            <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
        </div>
        <h1>Wir sind gleich wieder da</h1>
        <p class="mt-lead">Wir verbessern gerade die Webseite der {{ $name }} für dich. Deshalb ist die Seite für einen Moment nicht erreichbar.</p>
        @if ($text !== '')<p class="mt-note">{{ $text }}</p>@endif
        <p class="mt-small"><span class="mt-dot"></span> Die Seite lädt automatisch neu, sobald wir fertig sind. Danke für deine Geduld!</p>
        @if ($logout)
            <form method="post" action="{{ route('logout') }}">@csrf<button class="mt-link" type="submit">Abmelden</button></form>
        @endif
    </div>
</main>
</body>
</html>
