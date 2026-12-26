@extends('layouts.app')

@section('title', __('nav.schedule'))

@php
    use App\Support\ScheduledTasks;
    $time = fn ($at) => $at?->isToday() ? 'heute '.$at->format('H:i') : ($at?->isYesterday() ? 'gestern '.$at->format('H:i') : ($at?->isTomorrow() ? 'morgen '.$at->format('H:i') : $at?->format('d.m.Y H:i')));
    $every = fn (?int $m) => $m === null ? null : ($m === 1 ? 'jede Minute' : ($m < 90 ? "alle {$m} Minuten" : 'etwa alle '.(int) round($m / 60).' Stunden'));
    $lights = ['ok' => ['ok', 'läuft'], 'failed' => ['fail', 'fehlgeschlagen'], 'aborted' => ['fail', 'abgebrochen'], 'stopped' => ['fail', 'läuft nicht'], 'overdue' => ['fail', 'überfällig'],
        'rare' => ['warn', 'läuft zu selten'], 'running' => ['info', 'läuft gerade'], 'waiting' => ['unknown', 'wartet auf den ersten Lauf']];
    [$mark, $label, $text] = match ($trigger['state']) {
        'ok' => ['ok', 'Der Anstoss kommt', 'zuletzt '.$time($trigger['last']).($trigger['minutes'] ? ', '.$every($trigger['minutes']) : '')],
        'rare' => ['warn', 'Der Anstoss kommt zu selten', 'zuletzt '.$time($trigger['last']).', '.$every($trigger['minutes']).'. E-Mails gehen dadurch verspätet raus. Empfohlen ist jede Minute.'],
        'lost' => ['fail', 'Der Anstoss bleibt aus', 'zuletzt '.$time($trigger['last']).'. Seither läuft keine Aufgabe mehr: keine E-Mails zu Nachrichten, kein Backup.'],
        default => ['fail', 'Der Anstoss kam noch nie', 'Ohne ihn läuft keine Aufgabe: keine E-Mails zu Nachrichten, kein Backup.'],
    };
@endphp

@section('content')
    <h1 style="margin-bottom:18px">{{ __('nav.schedule') }}</h1>

    @if (session('error'))<p class="error-text" role="alert">{{ session('error') }}</p>@endif

    <div id="schedule-live">{{-- erneuert sich von selbst, siehe Skript unten --}}
    <x-todo-banner route="admin.schedule" />

    <section class="card pad">
        <h2>Anstoss von aussen</h2>
        <p class="small muted">easychurch startet nicht von selbst. Der Server, zum Beispiel der Aufgabenplaner der Synology, muss es jede Minute anstossen.</p>
        <ul class="sec-list">
            <li class="sec-item sec-{{ $mark }}">
                <span class="sec-mark" aria-hidden="true"></span>
                <div>
                    <b>{{ $label }}</b>
                    <div class="small">{{ $text }}</div>
                    @foreach ($trigger['sources'] as $s)
                        <div class="hint">{{ ScheduledTasks::SOURCES[$s['source']] ?? $s['source'] }}: zuletzt {{ $time($s['last']) }}</div>
                    @endforeach
                    @if ($edit && $trigger['state'] !== 'ok')<div class="hint"><a href="#einrichten">So richtest du den Anstoss ein</a></div>@endif
                </div>
            </li>
        </ul>
    </section>

    <h2 class="sec-title">Was läuft im Hintergrund?</h2>
    <div class="task-grid">
        @foreach (array_filter($tasks, fn ($t) => ! $t['plugin']) as $t)
            @include('admin.partials.schedule-task')
        @endforeach
    </div>
    <p class="hint">Kommt der Anstoss einmal zu spät, holt easychurch die verpassten Aufgaben beim nächsten Mal nach.</p>

    @if ($unmanaged || array_filter($tasks, fn ($t) => $t['plugin']))
        <h2 class="sec-title">Aufgaben der Plugins</h2>
        <div class="task-grid">
            @foreach (array_filter($tasks, fn ($t) => $t['plugin']) as $t)
                @include('admin.partials.schedule-task')
            @endforeach
            @foreach ($unmanaged as $p)
                <section class="card pad task sec-unknown">
                    <div class="sec-head"><h3>{{ basename($p['file']) }}<small>{{ $p['name'] }}</small></h3><span class="sec-state">nicht überwacht</span></div>
                    <p class="small">Diese Version des Plugins meldet ihren Lauf noch nicht bei easychurch an. Er braucht einen eigenen Eintrag im Aufgabenplaner. Wie oft, steht in der Beschreibung des Plugins.</p>
                    @if ($edit)<code class="small">{{ $php }} {{ $p['file'] }}</code><span class="small muted">Synology: Benutzer «root» wählen, «sudo -u http» wechselt zum Benutzer des Webservers.</span>@endif
                </section>
            @endforeach
        </div>
    @endif
    </div>

    @if ($edit)
        <h2 class="sec-title" id="einrichten">Anstoss einrichten</h2>
        <section class="card pad">
            <h3>Mit der Adresse (empfohlen)</h3>
            <div class="sec-line"><code>{{ $url }}</code><button class="btn" type="button" data-copy="{{ $url }}">Kopieren</button></div>
            <p><b>Synology:</b> Systemsteuerung → Aufgabenplaner → Erstellen → Geplante Aufgabe → Benutzerdefiniertes Skript. Benutzer: dein eigenes Konto, «root» braucht es hier nicht. Zeitplan: täglich, jede Minute wiederholen. Als Skript:</p>
            <div class="sec-line"><code>curl -fsS -o /dev/null '{{ $url }}'</code><button class="btn" type="button" data-copy="curl -fsS -o /dev/null '{{ $url }}'">Kopieren</button></div>
            <p><b>Provider:</b> Bei den Cronjobs die Adresse eintragen, möglichst jede Minute.</p>
            <p class="small muted">Zum Testen die Adresse im Browser öffnen: Es erscheint «OK, der Anstoss ist angekommen». Halte sie geheim. Wer sie kennt, kann aber nur fällige Aufgaben auslösen und sieht keine Daten.</p>
            <form method="post" style="margin-top:10px" action="{{ route('admin.schedule.renew') }}" data-confirm="Neue Adresse erstellen? Die alte gilt dann sofort nicht mehr und muss im Aufgabenplaner ersetzt werden.">
                @csrf
                <button class="btn" type="submit">Neue Adresse erstellen</button>
            </form>
            <h3 style="margin-top:22px">Oder mit dem Befehl auf dem Server</h3>
            <div class="sec-line"><code>{{ $command }}</code><button class="btn" type="button" data-copy="{{ $command }}">Kopieren</button></div>
            <p><b>Synology:</b> Als Benutzer «root» wählen, denn «http» fehlt in der Auswahl. Der Teil <code>sudo -u http</code> sorgt dafür, dass easychurch trotzdem als Benutzer des Webservers läuft. Lass ihn nie weg, sonst gehören neue Dateien «root» und easychurch kann sie nicht mehr ändern.</p>
            <p><b>Andere Server:</b> Den Eintrag direkt beim Benutzer des Webservers anlegen, zum Beispiel www-data, und <code>sudo -u http</code> weglassen.</p>
            <p class="small muted">Auch hier jede Minute. Hast du diesen Eintrag schon, brauchst du die Adresse nicht. Beides zusammen schadet nicht.</p>
        </section>
    @endif
    <script>
        document.addEventListener('submit', (e) => { const f = e.target.closest('form[data-busy]'); if (f) { f.classList.add('is-busy'); f.querySelector('button').disabled = true; } });
        // Ampel nachführen, solange man zuschaut. Höchstens 10 Minuten, damit eine vergessene Seite die Anmeldung nicht ewig verlängert.
        let rounds = 20;
        const timer = setInterval(async () => {
            const live = document.getElementById('schedule-live');
            if (--rounds <= 0) clearInterval(timer);
            if (document.hidden || live.querySelector('.is-busy') || live.contains(document.activeElement)) return;
            try {
                const r = await fetch(location.pathname, { credentials: 'same-origin' });
                const fresh = r.ok && new DOMParser().parseFromString(await r.text(), 'text/html').getElementById('schedule-live');
                if (!fresh || live.querySelector('.is-busy')) return;
                const todo = (el) => el.querySelector('.todo-banner')?.textContent;
                if (todo(fresh) !== todo(live)) location.reload();   // dann ändern auch die Zahlen im Menü
                else live.replaceWith(document.importNode(fresh, true));
            } catch { /* kurz ohne Netz: beim nächsten Mal wieder */ }
        }, 30000);
    </script>
@endsection
