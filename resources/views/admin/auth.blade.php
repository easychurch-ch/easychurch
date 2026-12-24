@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Anmeldung & SSO')

@section('content')
    <div class="page-head"><h1>Anmeldung &amp; SSO <small>Systemadministration</small></h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <form method="post" action="{{ route('admin.auth.save') }}" class="admin-grid">
        @method('put')
        @csrf
        <div class="admin-col">
        <section class="card pad">
            <h2 class="h2">{!! Icon::svg('key', 16) !!}Anmeldung</h2>
            <label class="check-inline"><input type="checkbox" name="registration_open" value="1" @checked(old('registration_open', $s['registration_open']))> Selbst-Registrierung erlauben (Anfragen erscheinen unter Registrierungen)</label>
            <label class="check-inline"><input type="checkbox" name="email_confirmation" value="1" @checked(old('email_confirmation', $s['email_confirmation']))> E-Mail-Adresse bestätigen lassen, bevor ein Konto mit einer Person verknüpft wird</label>
            @if (app()->isProduction() && ! $s['email_confirmation'])<div class="flash flash-err" role="alert">Ausgeschaltet: Wer sich über SSO anmeldet, wird nur anhand der E-Mail-Adresse mit einer Person verknüpft und erhält deren Rechte. Lass das nur so, wenn auf der Synology niemand die eigene E-Mail-Adresse selbst ändern kann.</div>@endif
            <p class="muted small">Im Betrieb eingeschaltet lassen. Ausgeschaltet gilt: Wer sich über SSO anmeldet, wird anhand der E-Mail mit der Person verknüpft, wenn sie zu genau einer Person passt. Bei der Registrierung geht der Link zum Passwort im Betrieb trotzdem immer per E-Mail an die angegebene Adresse; nur in einer Testumgebung erscheint er direkt.</p>
            <label class="check-inline"><input type="checkbox" name="notify_role_change" value="1" @checked(old('notify_role_change', $s['notify_role_change']))> Per E-Mail informieren, wenn sich die Rolle einer Person ändert</label>
            <p class="muted small">Gilt nur für Konten, die sich schon angemeldet haben. Still angelegte Konten (Migration) bekommen nie eine Mail.</p>
            <p class="muted small">Das Formular steht unter <a href="{{ route('register') }}">{{ route('register') }}</a>.</p>
            <label for="a-min">Mindestlänge Passwort</label><input id="a-min" type="number" min="8" max="64" name="password_min" value="{{ old('password_min', $s['password_min'] ?: 10) }}">
            <p class="muted small">Der eingebaute Administrator aus der <code>.env</code> kann sich immer anmelden, auch wenn SSO nicht funktioniert.</p>
        </section>
        <section class="card pad">
            <h2 class="h2">{!! Icon::svg('external', 16) !!}Synology-Dienste</h2>
            @if ($synology)
                <input type="hidden" name="synology_present" value="1">
                <label class="check-inline"><input type="checkbox" id="a-syn" name="synology_embed" value="1" @checked(old('synology_embed', $s['synology_embed']))> Synology-Dienste einbetten</label>
                <p class="muted small">Die gewählten Dienste erscheinen im Hauptmenü unter einer Trennlinie, damit man sieht, dass sie nicht von easychurch stammen. Sehen kann sie nur, wer sich schon einmal per SSO angemeldet hat (also ein Konto auf der Synology hat). «DSM» bettet die ganze Oberfläche der Synology ein. Sie öffnen sich im Rahmen von easychurch; angemeldet wird über dasselbe SSO.</p>
                <div id="a-syn-services" @unless (old('synology_embed', $s['synology_embed'])) hidden @endunless>
                    <label for="a-synlabel">Name im Menü <small class="muted">(Überschrift der Trennlinie)</small></label><input id="a-synlabel" name="synology_menu_label" maxlength="40" value="{{ old('synology_menu_label', $s['synology_menu_label']) }}" placeholder="{{ \App\Support\Synology::DEFAULT_MENU_LABEL }}">
                    <p class="small">Dienste im Menü <small class="muted">(angeboten wird, was auf <code>{{ $synology['base'] }}</code> läuft; Reihenfolge durch Ziehen festlegen; rechts ein eigener Name fürs Menü, leer = Standardname)</small></p>
                    @php
                        $chosen = (array) old('synology_services', $s['synology_services']);
                        $names = (array) old('synology_service_labels', $s['synology_service_labels']);
                        $order = array_values(array_unique(array_merge(array_intersect($chosen, array_keys(\App\Support\Synology::SERVICES)), array_keys(\App\Support\Synology::SERVICES))));
                    @endphp
                    <div class="sort-list" id="a-syn-order">
                        @foreach ($order as $key)
                            @php [$label, $path, $icon] = \App\Support\Synology::SERVICES[$key]; $up = $synology['running'][$key] ?? false; $on = in_array($key, $chosen, true); @endphp
                            <div class="sort-item syn-row{{ $up ? '' : ' muted' }}" draggable="true">
                                <label class="check-block"><span class="sort-grip" title="Ziehen zum Sortieren" aria-hidden="true">{!! Icon::svg('grip', 14) !!}</span><input type="checkbox" name="synology_services[]" value="{{ $key }}" @checked($on) @disabled(! $up && ! $on)> <span>{!! Icon::svg($icon, 14) !!} {{ $label }} <code>{{ $path }}</code>@unless ($up) – läuft nicht @endunless</span></label>
                                <input class="syn-name" name="synology_service_labels[{{ $key }}]" maxlength="40" value="{{ $names[$key] ?? '' }}" placeholder="{{ $label }}" aria-label="Name im Menü für {{ $label }}" title="Name im Menü (leer = {{ $label }})">
                            </div>
                        @endforeach
                    </div>
                    <p class="muted small"><a href="{{ route('admin.auth', ['check' => 1]) }}">Neu prüfen</a> (sonst alle 10 Minuten)</p>
                    <label for="a-synurl">Adresse der Synology <small class="muted">(leer = aus dem OIDC Issuer)</small></label><input id="a-synurl" name="synology_url" value="{{ old('synology_url', $s['synology_url']) }}" placeholder="{{ $synology['base'] }}">
                    <p class="hint">Damit die Dienste im Rahmen erscheinen, muss die Synology das Einbetten erlauben: DSM → Systemsteuerung → Sicherheit → «Einbetten von DSM in iFrames» für die Adresse von easychurch zulassen. Sonst bleibt die Fläche leer; der Link «In eigenem Fenster öffnen» geht immer.</p>
                </div>
                <script>
                    document.getElementById('a-syn').addEventListener('change', e => { document.getElementById('a-syn-services').hidden = ! e.target.checked; });
                    // Reihenfolge per Ziehen: die Checkboxen werden in dieser Reihenfolge gesendet und so gespeichert
                    (() => {
                        const list = document.getElementById('a-syn-order');
                        let dragged = null;
                        // im Namensfeld Text markieren statt die Zeile ziehen
                        list.addEventListener('pointerdown', e => { const row = e.target.closest('.sort-item'); if (row) row.draggable = ! e.target.matches('.syn-name'); });
                        list.addEventListener('dragstart', e => { dragged = e.target.closest('.sort-item'); dragged?.classList.add('dragging'); e.dataTransfer.effectAllowed = 'move'; });
                        list.addEventListener('dragend', () => { dragged?.classList.remove('dragging'); dragged = null; });
                        list.addEventListener('dragover', e => {
                            if (! dragged) return;
                            e.preventDefault();
                            const after = [...list.querySelectorAll('.sort-item:not(.dragging)')].find(el => e.clientY < el.getBoundingClientRect().top + el.offsetHeight / 2);
                            list.insertBefore(dragged, after ?? null);
                        });
                    })();
                </script>
            @else
                <p class="muted small">Läuft easychurch mit SSO über eine Synology, lassen sich hier Dienste der Synology (File Station, Audio Station, Office, Photos) ins Hauptmenü einbetten. Dazu zuerst oben «OpenID Connect» mit dem Issuer der Synology einrichten und speichern.</p>
            @endif
        </section>
        @if ($synologyUsers)
            <section class="card pad">
                <h2 class="h2">{!! Icon::svg('users', 16) !!}Synology-Benutzer anzeigen</h2>
                <input type="hidden" name="synology_users_present" value="1">
                <p class="muted small">Mit diesem DSM-Konto liest easychurch jede Nacht die Benutzer der Synology und ihr letztes Login. Die Liste steht unter <a href="{{ route('admin.users.synology') }}">Benutzer → Synology-Benutzer</a>. Dort können Administratoren Synology-Benutzer auch löschen; sonst ändert easychurch auf der Synology nichts.</p>
                <label for="a-synuser">DSM-Konto <small class="muted">(leer = Zugang entfernen)</small></label><input id="a-synuser" name="synology_api_user" maxlength="64" autocomplete="off" value="{{ old('synology_api_user', $s['synology_api_user']) }}">
                <label for="a-synpass">Passwort <small class="muted">{{ $hasSynologyPassword ? '(gespeichert – leer lassen = unverändert)' : '' }}</small></label><input id="a-synpass" type="password" name="synology_api_password" maxlength="255" autocomplete="new-password">
                <p class="hint">Am besten ein eigenes Konto nur für easychurch, ohne Bestätigung in zwei Schritten (2FA). Es muss zur Gruppe «administrators» gehören, weil nur Administratoren das Verbindungsprotokoll lesen dürfen. Darum ein langes, einmaliges Passwort wählen; es wird verschlüsselt gespeichert.</p>
            </section>
        @endif
        </div>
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
