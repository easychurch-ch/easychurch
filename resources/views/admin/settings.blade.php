@extends('layouts.app')

@section('title', __('nav.settings'))

@section('content')
    <h1 style="margin-bottom:18px">{{ __('nav.settings') }}</h1>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="grid">
        <section class="card pad">
            @php $logo = logo_info(); @endphp
            <h2>Logo</h2>
            <p class="muted small">Erscheint oben links im Menü und auf der Anmeldeseite (dunkler Hintergrund – am besten ein weisses oder helles Logo). Ohne eigenes Logo gilt das Logo von easychurch.</p>
            @error('logo')<p class="error-text" role="alert">{{ $message }}</p>@enderror
            <div class="logo-preview"><img src="{{ $logo['url'] }}" alt="Aktuelles Logo" class="{{ $logo['custom'] ? 'logo-wide' : 'logo-square' }}"></div>
            <p class="hint">{{ $logo['custom'] ? 'Eigenes Logo' : 'Standard-Logo von easychurch' }}</p>
            <form method="post" action="{{ route('admin.settings.logo') }}" enctype="multipart/form-data">
                @csrf
                <label class="field">Eigenes Logo hochladen
                    <input type="file" name="logo" accept=".svg,.png,.webp,.jpg,.jpeg,image/svg+xml,image/png,image/webp,image/jpeg" required>
                    <span class="hint">SVG, PNG, WebP oder JPG, höchstens 1 MB. SVG mit aktiven Inhalten (Skripte) wird abgelehnt.</span>
                </label>
                <button class="btn btn-primary" type="submit">Logo speichern</button>
            </form>
            @if ($logo['custom'])
                <form method="post" action="{{ route('admin.settings.logo.reset') }}" style="margin-top:10px">@csrf @method('delete')<button class="btn-link" data-confirm="Standard-Logo von easychurch wieder verwenden?">Standard-Logo verwenden</button></form>
            @endif
        </section>
        <section class="card pad">
            <h2>Gemeinde</h2>
            <form method="post" action="{{ route('admin.settings.save') }}">
                @csrf @method('put')
                <label class="field">{{ __('setup.congregationName') }}
                    <input type="text" name="congregation_name" value="{{ $name }}" required maxlength="100">
                    <span class="hint">Erscheint in Kopfzeile, Anmeldung, Browser-Titel und E-Mails. Standard: „{{ $cnfName }}“.</span>
                </label>
                <label class="field">Adresse der Gemeinde
                    <input type="text" name="congregation_address" value="{{ $address }}" maxlength="200" placeholder="Strasse Nr, PLZ Ort">
                    <span class="hint">Wird für die Karte bei Terminen verwendet, wenn ein Ort allein nicht gefunden wird.</span>
                </label>
                <label class="field">Öffentliche Webseite
                    <input type="url" name="public_website" value="{{ $website }}" maxlength="255" placeholder="https://www.beispiel.ch/">
                    <span class="hint">Erscheint als Kachel «Öffentliche Webseite» auf der Anmeldeseite. Leer lassen = keine Kachel.</span>
                </label>
                <label class="field">Kontaktanfragen (E-Mail, Handy) an Personen ab Stufe
                    <select name="contact_request_min_level">
                        @foreach (\App\Support\ContactRequests::TARGET_LEVELS as $lv)
                            <option value="{{ $lv }}" @selected($requestMinLevel === $lv)>{{ __("tier.level.$lv") }}</option>
                        @endforeach
                    </select>
                    <span class="hint">Angefragt werden können nur Personen mit eigenem Konto und mindestens dieser Stufe; sie geben ihre Angaben selbst frei. Wer anfragen darf, steht unter Rollen &amp; Rechte (Personensuche).</span>
                </label>
                <button class="btn btn-primary" type="submit">{{ __('general.save') }}</button>
            </form>
        </section>

        @if ($mail)
            <section class="card pad" id="mail">
                <h2>E-Mail-Versand</h2>
                @if ($mail['test_mode'])
                    <p><b style="color:var(--danger)">Testmodus ist eingeschaltet:</b> E-Mails ausser Registrierung gehen an {{ $mail['test_address'] }}.</p>
                    @unless (\App\Support\MailTestMode::writable())
                        <p><b style="color:var(--danger)">Der Ordner {{ \App\Support\MailTestMode::directory() }} ist nicht beschreibbar:</b> Es werden keine .eml-Dateien abgelegt. Ordner freigeben oder <code>EASYCHURCH_MAIL_DIR</code> in der <code>.env</code> ändern.</p>
                    @endunless
                @endif
                <p class="muted small">
                    @if ($mail['host'] !== '') Versand über <b>{{ $mail['host'] }}</b>.
                    @elseif ($mailConfigured) Versand nach den Werten der <code>.env</code>.
                    @else <b style="color:var(--danger)">Es ist kein Versand eingerichtet.</b> Einladungen, Registrierung und alle anderen E-Mails kommen nicht an.
                    @endif
                </p>
                <form method="post" action="{{ route('admin.settings.mail') }}" autocomplete="off">
                    @csrf @method('put')
                    <label class="field">SMTP-Server
                        <input type="text" name="host" value="{{ old('host', $mail['host']) }}" maxlength="190" placeholder="smtp.beispiel.ch">
                        <span class="hint">Leer = Werte aus der <code>.env</code>.</span>
                    </label>
                    <label class="field">Verschlüsselung
                        <select name="encryption">
                            <option value="tls" @selected(old('encryption', $mail['encryption']) === 'tls')>STARTTLS (meist Port 587)</option>
                            <option value="ssl" @selected(old('encryption', $mail['encryption']) === 'ssl')>SSL/TLS (meist Port 465)</option>
                        </select>
                    </label>
                    <label class="field">Port
                        <input type="number" name="port" value="{{ old('port', $mail['port']) }}" min="1" max="65535" required>
                    </label>
                    <label class="field">Benutzername
                        <input type="text" name="username" value="{{ old('username', $mail['username']) }}" maxlength="190" autocomplete="off">
                    </label>
                    <label class="field">Passwort
                        <input type="password" name="password" maxlength="500" autocomplete="new-password" placeholder="{{ $mail['has_password'] ? '•••••••• (gespeichert)' : '' }}">
                        <span class="hint">{{ $mail['has_password'] ? 'Leer lassen, um das gespeicherte Passwort zu behalten.' : 'Wird verschlüsselt gespeichert.' }}</span>
                    </label>
                    <label class="field">Absenderadresse
                        <input type="email" name="from_address" value="{{ old('from_address', $mail['from_address']) }}" maxlength="190">
                    </label>
                    <label class="field">Absendername
                        <input type="text" name="from_name" value="{{ old('from_name', $mail['from_name']) }}" maxlength="100" placeholder="{{ $name }}">
                    </label>
                    <label class="check-inline">
                        <input type="checkbox" name="test_mode" value="1" @checked(old('_token') ? old('test_mode') : $mail['test_mode'])>
                        Testmodus
                    </label>
                    <p class="hint">Nur Registrierung und E-Mail-Bestätigung gehen an die echte Adresse. Alle anderen E-Mails gehen an die Testadresse. Jede E-Mail wird als <code>.eml</code> in <code>{{ \App\Support\MailTestMode::directory() }}</code> abgelegt.</p>
                    <label class="field">Testadresse
                        <input type="email" name="test_address" value="{{ old('test_address', $mail['test_address']) }}" maxlength="190">
                    </label>
                    <button class="btn btn-primary" type="submit">{{ __('general.save') }}</button>
                </form>
                <form method="post" action="{{ route('admin.settings.mail.test') }}" style="margin-top:18px;padding-top:14px;border-top:1px solid var(--line)">
                    @csrf
                    <label class="field">Testmail an
                        <input type="email" name="to" value="{{ old('to', auth()->user()->email) }}" required maxlength="190">
                        <span class="hint">Verwendet die gespeicherten Einstellungen – zuerst speichern.</span>
                    </label>
                    <button class="btn" type="submit">Testmail senden</button>
                </form>
            </section>
        @endif

        <section class="card pad">
            <h2>Betrieb</h2>
            <dl class="facts">
                <dt>Datenbank</dt><dd>{{ $db }}</dd>
                <dt>kOOL-Datenbank</dt><dd>{{ $kool ?: '–' }}</dd>
                <dt>Zurücksetzen beim Deployment</dt><dd>{{ $resetOnDeploy ? 'ja' : 'nein' }}</dd>
                <dt>Zeitzone</dt><dd>{{ config('app.timezone') }}</dd>
            </dl>
            <p class="hint">Diese Werte stehen in der <code>.env</code> bzw. in <code>.kooldb.cnf</code> (kOOL) im Projektordner.</p>
        </section>
    </div>
@endsection
