<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Abgemeldet · {{ site_name() }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <script>try{var t=localStorage.getItem('ec-theme')||"light";if(t==='system')t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';if(t==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script>
</head>
<body>
<div class="login">
    <div class="card pad" id="logged-out" data-url="{{ $url }}" data-embed="{{ $embed ? '1' : '0' }}">
        @php $logo = logo_info(); @endphp
        <img class="login-logo {{ $logo['custom'] ? 'wide' : 'square' }}" src="{{ $logo['url'] }}" alt="">
        <h1>Du bist von easychurch abgemeldet</h1>
        <div data-step="ask">
            <p>Bei der Synology bist du noch angemeldet. Benutzen auch andere Personen dieses Gerät? Dann melde dich dort ebenfalls ab, sonst kommt man mit «Anmelden» ohne Passwort wieder in dein Konto. Offene Dienste der Synology, zum Beispiel die Dateiablage, werden dabei auch beendet.</p>
            <button class="btn btn-primary btn-block" type="button" style="margin-top:14px" data-synology-logout>Auch bei Synology abmelden</button>
        </div>
        <p data-step="done" role="status" hidden>Du bist jetzt auch bei der Synology abgemeldet.</p>
        <p data-step="sent" role="status" hidden>Die Abmeldung wurde an die Synology geschickt. Zur Kontrolle: Beim nächsten «Anmelden» musst du dein Passwort eingeben.</p>
        <p class="error-text" data-step="failed" role="alert" hidden>Die Synology hat nicht geantwortet. Du bist dort vielleicht noch angemeldet. Versuch es nochmals oder schliess alle Fenster des Browsers.</p>
        <a class="btn btn-light btn-block" href="{{ route('login') }}" style="margin-top:10px">Wieder anmelden</a>
    </div>
</div>
<script>
    (() => {
        const box = document.getElementById('logged-out');
        const url = box.dataset.url;
        const button = box.querySelector('[data-synology-logout]');
        const show = (...steps) => box.querySelectorAll('[data-step]').forEach((el) => { el.hidden = !steps.includes(el.dataset.step); });

        button.addEventListener('click', () => {
            button.disabled = true;
            if (box.dataset.embed !== '1') {   // andere Adresse als easychurch: kurzes eigenes Fenster, seine Antwort ist hier nicht lesbar
                const win = window.open(url, 'synology-logout', 'width=420,height=320');
                button.disabled = false;
                if (!win) { show('ask', 'failed'); return; }
                setTimeout(() => { win.close(); show('sent'); }, 3000);
                return;
            }
            const frame = document.createElement('iframe');
            const finish = (ok) => {
                clearTimeout(timer);
                window.removeEventListener('message', answer);
                frame.remove();
                button.disabled = false;
                show(...(ok ? ['done'] : ['ask', 'failed']));
            };
            const answer = (e) => { if (e.source === frame.contentWindow && e.origin === new URL(url).origin) finish(true); };
            const timer = setTimeout(() => finish(false), 10000);
            window.addEventListener('message', answer);
            frame.hidden = true;
            frame.src = url;
            document.body.appendChild(frame);
        });
    })();
</script>
</body>
</html>
