@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Zweiter Faktor')

@section('content')
    <div class="page-head"><h1>Zweiter Faktor <small>{{ $active ? 'Neu einrichten' : 'Einrichten' }}</small></h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <div class="admin-grid">
        <section class="card pad">
            <h2 class="h2">1. App verbinden</h2>
            <p>Öffne auf deinem Handy eine Authenticator-App, zum Beispiel Synology Secure SignIn, Google Authenticator oder Microsoft Authenticator. Füge ein Konto hinzu und lies diesen Code ein:</p>
            <p>{!! $qr !!}</p>
            <p class="muted small">Kannst du ihn nicht einlesen? Gib in der App diesen Schlüssel ein (zeitbasiert, 6 Ziffern): <code>{{ implode(' ', str_split($secret, 4)) }}</code></p>
        </section>
        <section class="card pad">
            <h2 class="h2">2. Bestätigen</h2>
            <form method="post" action="{{ route('account.second-factor.enable') }}" autocomplete="off">
                @csrf
                @if ($active)
                    <label for="tf-old">Code vom bisherigen Handy oder ein Notfallcode</label><input id="tf-old" name="current_code" maxlength="40" required>
                @endif
                <label for="tf-code">{{ $active ? 'Code vom neuen Eintrag in der App' : 'Code aus der App' }}</label><input id="tf-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required>
                <label for="tf-pw">Dein Passwort</label><input id="tf-pw" type="password" name="password" autocomplete="current-password" required>
                <div class="form-actions"><button class="btn btn-dark">Einschalten</button><a class="btn" href="{{ route('account') }}">Abbrechen</a></div>
            </form>
            <p class="hint">Danach zeigt easychurch dir einmal acht Notfallcodes. Sie helfen, wenn du dein Handy verlierst.</p>
        </section>
    </div>
@endsection
