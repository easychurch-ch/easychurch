@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Mein Profil')

@section('content')
    <div class="page-head">
        <div class="pf-hero">
            {{ \App\Support\Avatar::html($user->id, $user->name, 72) }}
            <div><h1 style="margin:0">{{ $user->name }}</h1><p class="muted" style="margin:2px 0 0">{{ $user->username }} · {{ $user->tier === 'admin' ? __('tier.admin') : __('tier.level.'.($user->level ?? 'visitor')) }}</p></div>
        </div>
    </div>

    @if ($errors->any())<div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="pf">
        <div class="pf-main stack">
            <form method="post" action="{{ route('account.update') }}" class="card pf-section">
                @csrf @method('put')
                <h2><span class="pf-ic">{!! Icon::svg('user', 16) !!}</span>Profil</h2>
                <div class="pf-grid">
                    <label class="field pf-2">Anzeigename *<input name="name" value="{{ old('name', $user->name) }}" required maxlength="120"></label>
                    <label class="field pf-2">E-Mail @if ($user->email && ! $user->is_local && ! $user->oidc_sub)<small class="muted">{{ $user->email_verified_at ? '(bestätigt)' : '(nicht bestätigt)' }}</small>@endif<input type="email" name="email" value="{{ old('email', $user->email) }}" maxlength="190">@if (! $user->is_local && ! $user->oidc_sub)<span class="hint">Bei einer neuen Adresse schicken wir einen Bestätigungslink.</span>@endif</label>
                    <label class="field pf-2">Benutzername<input value="{{ $user->username }}" disabled></label>
                    <label class="field pf-2">Stufe<input value="{{ $user->tier === 'admin' ? __('tier.admin') : __('tier.level.'.($user->level ?? 'visitor')) }}" disabled></label>
                </div>
                @unless ($user->is_local)<p class="hint" style="margin-top:10px">Das Konto ist mit der Plattform verknüpft. Name und Gruppen kommen von dort und werden bei der nächsten Anmeldung abgeglichen.</p>@endunless
                @if (\App\Support\Nda::required($user))
                    <p class="hint" style="margin-top:10px">Datenschutzhinweis: @if ($user->nda_accepted_at) bestätigt am {{ $user->nda_accepted_at->timezone(config('app.timezone'))->format('d.m.Y') }}. <a href="#nda" data-nda-open>Nachlesen</a>@else noch nicht bestätigt. <a href="{{ route('people.index') }}">In der Personensuche bestätigen</a>@endif</p>
                @endif
                <div class="actions"><button class="btn btn-primary">Speichern</button></div>
            </form>

            <section class="card pf-section" id="avatar">
                <h2><span class="pf-ic">{!! Icon::svg('user', 16) !!}</span>Profilbild</h2>
                @php $ownAvatar = \App\Support\Avatar::hasOwn($user->id); @endphp
                <div class="av-edit">
                    {{ \App\Support\Avatar::html($user->id, $user->name, 96) }}
                    <div>
                        <p class="muted small">@if ($ownAvatar) Du verwendest ein eigenes Bild. Entfernst du es, kommt das Bild wieder von Gravatar. @else Wir nehmen automatisch dein Bild von <a href="https://gravatar.com" target="_blank" rel="noopener noreferrer">Gravatar</a>, falls es dort eines zu deiner E-Mail-Adresse gibt. Lädst du hier ein eigenes Bild hoch, gilt dieses. @endif</p>
                        <div class="actions">
                            <form method="post" action="{{ route('account.avatar') }}" enctype="multipart/form-data" id="avatar-form">
                                @csrf
                                <label class="btn btn-primary" for="avatar-file">{{ $ownAvatar ? 'Anderes Bild wählen' : 'Eigenes Bild hochladen' }}</label>
                                <input type="file" name="avatar" id="avatar-file" class="sr-only" accept="image/jpeg,image/png,image/webp,image/gif" required>
                                <noscript><button class="btn">Hochladen</button></noscript>
                            </form>
                            @if ($ownAvatar)
                                <form method="post" action="{{ route('account.avatar.destroy') }}">@csrf @method('delete')<button class="btn">Eigenes Bild entfernen</button></form>
                            @endif
                        </div>
                    </div>
                </div>
            </section>
            <script>
                // Bild schon im Browser quadratisch zuschneiden und verkleinern: grosse Handyfotos sind so schnell oben und bleiben unter der Grössengrenze des Servers
                document.getElementById('avatar-file').addEventListener('change', (e) => {
                    const input = e.target, file = input.files[0];
                    if (!file) return;
                    const send = () => input.form.requestSubmit();
                    const img = new Image();
                    img.onload = () => {
                        const side = Math.min(img.naturalWidth, img.naturalHeight), c = document.createElement('canvas');
                        c.width = c.height = 512;
                        const g = c.getContext('2d');
                        g.fillStyle = '#fff'; g.fillRect(0, 0, 512, 512);
                        g.drawImage(img, (img.naturalWidth - side) / 2, (img.naturalHeight - side) / 2, side, side, 0, 0, 512, 512);
                        URL.revokeObjectURL(img.src);
                        c.toBlob((b) => {
                            if (b) { const t = new DataTransfer(); t.items.add(new File([b], 'profilbild.jpg', { type: 'image/jpeg' })); input.files = t.files; }
                            send();
                        }, 'image/jpeg', .9);
                    };
                    img.onerror = send;   // der Server meldet, was nicht stimmt
                    img.src = URL.createObjectURL(file);
                });
            </script>

            @if (\App\Support\PrivateChat::ready())
                <form method="post" action="{{ route('account.notify') }}" class="card pf-section">
                    @csrf @method('put')
                    <h2><span class="pf-ic">{!! Icon::svg('bell', 16) !!}</span>Benachrichtigung per E-Mail <x-help topic="chat-private" /></h2>
                    <p class="muted small">Bekommst du eine Rückfrage oder eine neue private Nachricht, sammelt easychurch sie und schickt dir spätestens nach dieser Zeit eine E-Mail. Hast du die Nachrichten vorher gelesen, kommt keine E-Mail.</p>
                    <div class="pf-grid">
                        <label class="field pf-2">Spätestens nach
                            <select name="notify_minutes" id="notify-minutes">
                                @foreach (\App\Support\PrivateChat::NOTIFY_MINUTES as $min => $label)
                                    <option value="{{ $min }}" @selected((int) old('notify_minutes', $user->notify_minutes ?? 60) === $min)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <span class="hint" id="notify-warn" @if ((int) ($user->notify_minutes ?? 60) !== 5) hidden @endif>⚠ Mit 5 Minuten kannst du viele E-Mails bekommen, wenn eine Unterhaltung lebhaft ist.</span>
                        </label>
                    </div>
                    <div class="actions"><button class="btn btn-primary">Speichern</button></div>
                </form>
                <script>document.getElementById('notify-minutes').addEventListener('change', (e) => { document.getElementById('notify-warn').hidden = e.target.value !== '5'; });</script>
            @endif

            @if ($canPassword)
                <form method="post" action="{{ route('account.password') }}" class="card pf-section" autocomplete="off">
                    @csrf @method('put')
                    <h2><span class="pf-ic">{!! Icon::svg('lock', 16) !!}</span>Passwort ändern</h2>
                    <div class="pf-grid">
                        <label class="field pf-4">Aktuelles Passwort<input type="password" name="current_password" autocomplete="current-password" required></label>
                        <label class="field pf-2">Neues Passwort<input type="password" name="password" autocomplete="new-password" minlength="10" required><span class="hint">Mindestens 10 Zeichen, mit Buchstaben und Ziffern.</span></label>
                        <label class="field pf-2">Neues Passwort wiederholen<input type="password" name="password_confirmation" autocomplete="new-password" minlength="10" required></label>
                    </div>
                    <p class="hint">Danach bist du auf allen anderen Geräten abgemeldet.</p>
                    <div class="actions"><button class="btn btn-primary">Passwort ändern</button></div>
                </form>
                <section class="card pf-section" id="second-factor">
                    <h2><span class="pf-ic">{!! Icon::svg('key', 16) !!}</span>Zweiter Faktor</h2>
                    @if ($twoFactor['active'])
                        <p>Eingeschaltet: Nach dem Passwort braucht es einen Code aus deiner Authenticator-App. Du hast noch {{ $twoFactor['codes'] }} Notfallcodes.</p>
                        <form method="post" action="{{ route('account.second-factor.disable') }}" autocomplete="off" data-confirm="Zweiten Faktor ausschalten? Danach genügt für die Anmeldung wieder das Passwort.">
                            @csrf @method('delete')
                            <div class="pf-grid">
                                <label class="field pf-2">Aktuelles Passwort<input type="password" name="tf_password" autocomplete="current-password" required></label>
                                <label class="field pf-2">Code aus der App oder Notfallcode<input name="tf_code" autocomplete="one-time-code" maxlength="40" required></label>
                            </div>
                            <div class="actions"><a class="btn" href="{{ route('account.second-factor') }}">Neu einrichten</a><button class="btn btn-danger">Ausschalten</button></div>
                        </form>
                    @else
                        <p>Schütze dein Konto zusätzlich: Nach dem Passwort fragt easychurch nach einem Code aus einer App auf deinem Handy. Wer nur dein Passwort kennt, kommt damit nicht hinein.</p>
                        <div class="actions"><a class="btn btn-primary" href="{{ route('account.second-factor') }}">Einrichten</a></div>
                    @endif
                </section>
            @endif
        </div>
        <aside class="pf-side stack">
            @unless ($person)
                <div class="card pad"><p class="muted" style="margin:0">Mit deinem Konto ist keine Person verknüpft.</p></div>
            @endunless
            @if ($canBecomeMember)
                <div class="card pad">
                    <h3 style="margin-top:0">Mitglied werden</h3>
                    @if ($membershipPending)
                        <p class="muted" style="margin:0">Deine Anfrage wartet auf die Bestätigung durch das Sekretariat.</p>
                    @else
                        <p class="muted">Du bist noch nicht Mitglied. Mit einer Anfrage meldest du dich beim Sekretariat; es bestätigt deine Aufnahme.</p>
                        <form method="post" action="{{ route('account.membership') }}">@csrf <button class="btn btn-primary">Mitglied werden</button></form>
                    @endif
                </div>
            @endif
            @if ($contactRequests->isNotEmpty())
                <div class="card pad" id="contact-requests">
                    <h3 style="margin-top:0">Anfragen nach meinen Kontaktangaben</h3>
                    <p class="muted small">Diese Personen möchten deine E-Mail-Adresse und Handynummer sehen. Du entscheidest selbst und kannst eine Freigabe jederzeit zurückziehen.</p>
                    @foreach ($contactRequests as $cr)
                        <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between;padding:6px 0">
                            <span>{{ $cr->requester }} @if ($cr->status === 'approved')<small class="muted">(freigegeben)</small>@endif</span>
                            <span style="display:flex;gap:6px">
                                @if ($cr->status === 'pending')
                                    <form method="post" action="{{ route('account.contact-request', [$cr->id, 'approve']) }}">@csrf <button class="btn btn-primary btn-sm">Freigeben</button></form>
                                    <form method="post" action="{{ route('account.contact-request', [$cr->id, 'reject']) }}">@csrf <button class="btn btn-sm">Ablehnen</button></form>
                                @else
                                    <form method="post" action="{{ route('account.contact-request', [$cr->id, 'revoke']) }}">@csrf <button class="btn btn-sm">Zurückziehen</button></form>
                                @endif
                            </span>
                        </div>
                    @endforeach
                </div>
            @endif
            @if ($isStaff)
                <div class="card pad">
                    <h3 style="margin-top:0">Meine Termine</h3>
                    <div><a href="{{ route('rota.index', ['view' => 'mine']) }}">{!! Icon::svg('list', 14) !!} Meine Dienste <small class="muted">({{ $duties }} kommende)</small></a></div>
                    <div><a href="{{ route('rota.consensus') }}">{!! Icon::svg('check', 14) !!} Meine Verfügbarkeit</a></div>
                    <div><a href="{{ route('finder.index', ['view' => 'absences']) }}">{!! Icon::svg('cal', 14) !!} Meine Abwesenheiten</a></div>
                </div>
            @endif
        </aside>
    </div>

    @if ($personFull)
        <form method="post" action="{{ route('account.person') }}" class="card pf-section" style="margin-top:16px">
            @csrf @method('put')
            <h2><span class="pf-ic">{!! Icon::svg('person', 16) !!}</span>Meine Daten</h2>
            <p class="muted small">So sind deine Daten im Sekretariat erfasst. Du kannst Kontakt und Adresse selbst ändern; die Änderung wird erst übernommen, wenn das Sekretariat sie bestätigt hat. Name und Status ändert das Sekretariat.</p>
            @if ($pendingChange)
                <div class="alert" role="status" style="margin-bottom:12px">Deine Änderung wartet auf die Bestätigung durch das Sekretariat: <b>{{ collect(array_keys($pendingChange->changes))->map(fn ($f) => \App\Support\PersonChanges::FIELDS[$f] ?? $f)->implode(', ') }}</b>. Wenn du unten nochmals speicherst, ersetzt das den offenen Antrag.</div>
            @endif
            <div class="pf-grid">
                <label class="field pf-2">Name<input value="{{ trim(($personFull->salutation ? $personFull->salutation.' ' : '').$personFull->first_name.' '.$personFull->last_name) }}" disabled></label>
                <label class="field pf-2">Status<input value="{{ __('people.status.'.$personFull->status) }}" disabled></label>
                @php $val = fn ($f) => old($f, $pendingChange->changes[$f] ?? $current[$f] ?? ''); @endphp
                <label class="field pf-2">E-Mail<input type="email" name="email" value="{{ $val('email') }}" maxlength="190"></label>
                <label class="field pf-2">Mobiltelefon<input name="mobile" value="{{ $val('mobile') }}" maxlength="30"></label>
                <label class="field pf-2">Telefon<input name="phone" value="{{ $val('phone') }}" maxlength="30"></label>
                <span class="pf-2"></span>
                <label class="field pf-2">Strasse<input name="street" value="{{ $val('street') }}" maxlength="120"></label>
                <label class="field pf-2">Adresszusatz<input name="street2" value="{{ $val('street2') }}" maxlength="120"></label>
                <label class="field pf-1">PLZ<input name="postal_code" value="{{ $val('postal_code') }}" maxlength="10"></label>
                <label class="field pf-2">Ort<input name="city" value="{{ $val('city') }}" maxlength="80"></label>
                <label class="field pf-1">Land<input name="country" value="{{ $val('country') }}" maxlength="2"></label>
            </div>
            @if ($personFull->household_id)<p class="hint">Die Adresse gilt für deinen ganzen Haushalt.</p>@endif
            <div class="actions"><button class="btn btn-primary">Änderung einreichen</button></div>
        </form>
    @endif
    @if ($user->nda_accepted_at)
        @include('people.partials.nda-dialog', ['accept' => false])
    @endif
@endsection
