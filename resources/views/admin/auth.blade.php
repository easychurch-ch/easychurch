@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Anmeldung & SSO')

@section('content')
    <div class="page-head"><h1>Anmeldung &amp; SSO <small>Systemadministration</small></h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <form method="post" action="{{ route('admin.auth.save') }}" class="admin-grid">
        @method('put')
        @csrf
        <section class="card pad">
            <h2 class="h2">{!! Icon::svg('key', 16) !!}Anmeldung</h2>
            <label class="check-inline"><input type="checkbox" name="registration_open" value="1" @checked(old('registration_open', $s['registration_open']))> Selbst-Registrierung erlauben (Anfragen erscheinen unter Registrierungen)</label>
            <label class="check-inline"><input type="checkbox" name="email_confirmation" value="1" @checked(old('email_confirmation', $s['email_confirmation']))> E-Mail-Adresse bestätigen lassen, bevor ein Konto mit einer Person verknüpft wird</label>
            <p class="muted small">Im Betrieb eingeschaltet lassen. Ausgeschaltet (nur zum Testen) gilt: Passen Vorname, Nachname und E-Mail zu genau einer Person, wird ohne Bestätigungsmail verknüpft (Registrierung: direkt zum Passwort wählen); wer sich über SSO anmeldet, wird anhand der E-Mail mit der Person verknüpft.</p>
            <label class="check-inline"><input type="checkbox" name="notify_role_change" value="1" @checked(old('notify_role_change', $s['notify_role_change']))> Per E-Mail informieren, wenn sich die Rolle einer Person ändert</label>
            <p class="muted small">Gilt nur für Konten, die sich schon angemeldet haben. Still angelegte Konten (Migration) bekommen nie eine Mail.</p>
            <p class="muted small">Das Formular steht unter <a href="{{ route('register') }}">{{ route('register') }}</a>.</p>
            <label for="a-min">Mindestlänge Passwort</label><input id="a-min" type="number" min="8" max="64" name="password_min" value="{{ old('password_min', $s['password_min'] ?: 10) }}">
            <p class="muted small">Der eingebaute Administrator aus der <code>.env</code> kann sich immer anmelden, auch wenn SSO nicht funktioniert.</p>
        </section>
        <section class="card pad">
            <h2 class="h2">Single Sign-On (OIDC)</h2>
            <p class="muted small">Anmeldung mit einem OpenID-Connect-Anbieter (Authorization Code mit PKCE). Das Secret wird verschlüsselt gespeichert. Die Stufe der Person ergibt sich bei jeder Anmeldung aus ihren Gruppen.</p>
            <label for="a-sso">Anbieter</label>
            <select id="a-sso" name="sso_provider"><option value="none">Kein SSO</option><option value="oidc" @selected(old('sso_provider', $s['sso_provider']) === 'oidc')>OpenID Connect (z. B. Synology SSO Server)</option></select>
            <label for="a-name">Anzeigename <small class="muted">(„Mit … anmelden“)</small></label><input id="a-name" name="sso_display_name" value="{{ old('sso_display_name', $s['sso_display_name']) }}" placeholder="z. B. Synology">
            <label for="a-iss">OIDC Issuer</label><input id="a-iss" name="oidc_issuer" value="{{ old('oidc_issuer', $s['oidc_issuer']) }}" placeholder="https://…/webman/sso">
            <label for="a-cid">Client-ID</label><input id="a-cid" name="oidc_client_id" value="{{ old('oidc_client_id', $s['oidc_client_id']) }}">
            <label for="a-sec">Client-Secret <small class="muted">{{ $hasSecret ? '(gespeichert – leer lassen = unverändert)' : '' }}</small></label><input id="a-sec" type="password" name="oidc_client_secret" autocomplete="new-password">
            <label for="a-cgrp">Gruppe Registriert</label><input id="a-cgrp" name="oidc_community_group" value="{{ old('oidc_community_group', $s['oidc_community_group']) }}" placeholder="z. B. users">
            <label for="a-agrp">Gruppe Administration</label><input id="a-agrp" name="oidc_admin_group" value="{{ old('oidc_admin_group', $s['oidc_admin_group']) }}" placeholder="gt-admin">
            <label for="a-claim">Name des Gruppen-Felds <small class="muted">(Standard: groups)</small></label><input id="a-claim" name="oidc_groups_claim" value="{{ old('oidc_groups_claim', $s['oidc_groups_claim']) }}" placeholder="groups">
            <p class="hint">Wer in der Gruppe «Registriert» ist, darf sich anmelden (leer = jedes Konto des Anbieters). Die Rolle in easychurch (Mitglied, Mitarbeiter, Leiter, …) bestimmen nicht die Gruppen des Anbieters, sondern die Regeln unter Administration → Rollen &amp; Rechte. Nur die Gruppe «Administration» macht jemanden zum Administrator.</p>
            <p class="hint">Redirect-URI beim Anbieter eintragen: <code>{{ $redirect }}</code></p>
        </section>
        <div class="form-actions wide"><button class="btn btn-dark">Speichern</button></div>
    </form>
@endsection
