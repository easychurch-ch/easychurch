@extends('layouts.app')

@section('title', 'Werkreset')

@section('content')
<div class="page-head"><h1>Werkreset</h1></div>

<section class="card pad" aria-labelledby="clear-title">
    <h2 id="clear-title">Leeren und auf Stand nach der Einrichtung zurücksetzen</h2>
    <p>Löscht <strong>alle</strong> Daten: Personen, Gruppen, Kleingruppen, Termine, Reservationen, Dienste, Konten (ausser dem eingebauten Administrator), Ansichten, Zusatzfelder, Protokoll und Import-Läufe.
        Danach ist {{ site_name() }} so wie nach der ersten Einrichtung – ohne dass du sie wiederholen musst.</p>
    <p class="hint">Vorher wird automatisch ein Backup erstellt (Administration → System). Du wirst danach abgemeldet.</p>
    <form method="post" action="{{ route('admin.reset.run') }}">
        @csrf
        <input type="hidden" name="keep_settings" value="0">
        <label class="check">
            <input type="checkbox" name="keep_settings" value="1" checked>
            <span>Einstellungen behalten
                <small>SSO-Anbieter, Name der Gemeinde, Design und Logo bleiben erhalten. Abwählen = auch diese zurücksetzen.</small>
            </span>
        </label>
        <label class="field" style="max-width:320px">Zur Bestätigung „{{ $confirmWord }}“ eintippen
            <input type="text" name="confirm" value="" autocomplete="off" spellcheck="false">
        </label>
        @error('confirm')<p class="error-text" role="alert">{{ $message }}</p>@enderror
        <div class="actions"><button class="btn btn-danger" type="submit">Alles leeren und zurücksetzen</button></div>
    </form>
</section>

<section class="card pad" aria-labelledby="drop-title">
    <h2 id="drop-title">Datenbank löschen und von null einrichten</h2>
    <p>Löscht alle Tabellen. Danach muss die Anwendung neu eingerichtet werden. Das geht aus Sicherheitsgründen nur auf der Konsole (die Anwendung läuft danach nicht mehr, bis sie neu eingerichtet ist):</p>
    <pre><code>php artisan easychurch:factory-reset --drop
php artisan migrate
php artisan easychurch:setup</code></pre>
    <p class="hint">Das Passwort des eingebauten Administrators muss dafür wieder in der <code>.env</code> (<code>EASYCHURCH_ADMIN_PASSWORD</code>) stehen.</p>
</section>
@endsection
