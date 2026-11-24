@extends('layouts.app')

@section('title', 'Registrieren')

@section('content')
    <div class="page-head"><h1>Registrieren <small>Zugang zu {{ site_name() }} anfragen</small></h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->unique() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    @if ($sent)
        <div class="card pad"><h2 class="h2">Anfrage eingegangen</h2><p>Danke! Wenn deine Angaben mit unseren Kontaktdaten übereinstimmen, haben wir dir ein E-Mail mit einem Link geschickt – dort bestätigst du die Adresse und wählst dein Passwort. Schau bitte auch im Spam-Ordner nach. Sonst prüft das Sekretariat deine Anfrage und meldet sich.</p></div>
    @elseif (! $open)
        <div class="card pad"><p class="muted">Die Selbst-Registrierung ist im Moment nicht möglich. Bitte wende dich an das Sekretariat.</p></div>
    @else
        <form class="card form-card" method="post" action="{{ route('register.submit') }}">
            @csrf
            <p class="muted">Stimmen Name und E-Mail mit unseren Kontaktdaten überein, geht es sofort per E-Mail-Link weiter. Sonst schaltet das Sekretariat dich frei.</p>
            <div class="form-grid">
                <div class="form-row"><label for="r-f">Vorname *</label><input id="r-f" name="first_name" value="{{ old('first_name') }}" required></div>
                <div class="form-row"><label for="r-l">Nachname *</label><input id="r-l" name="last_name" value="{{ old('last_name') }}" required></div>
                <div class="form-row"><label for="r-m">E-Mail *</label><input id="r-m" type="email" name="email" value="{{ old('email') }}" required><small class="muted">Verwende die private E-Mail-Adresse, die du beim Sekretariat in deinen Kontaktdaten angegeben hast.</small></div>
                <div class="form-row"><label for="r-u">Gewünschter Benutzername</label><input id="r-u" name="username" value="{{ old('username') }}"></div>
                <div class="form-row wide"><label for="r-msg">Nachricht</label><textarea id="r-msg" name="message" rows="3">{{ old('message') }}</textarea></div>
            </div>
            <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
            <div class="form-actions"><button class="btn btn-dark">Anfrage senden</button></div>
        </form>
    @endif
@endsection
