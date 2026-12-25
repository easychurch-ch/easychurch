@extends('layouts.app')

@section('title', __('nav.schedule'))

@php
    use App\Support\ScheduledTasks;
    $time = fn ($at) => $at?->isToday() ? 'heute '.$at->format('H:i') : ($at?->isYesterday() ? 'gestern '.$at->format('H:i') : ($at?->isTomorrow() ? 'morgen '.$at->format('H:i') : $at?->format('d.m.Y H:i')));
    $every = fn (?int $m) => $m === null ? null : ($m === 1 ? 'jede Minute' : ($m < 90 ? "alle {$m} Minuten" : 'etwa alle '.(int) round($m / 60).' Stunden'));
    $states = ['ok' => ['ok', 'erledigt'], 'failed' => ['fail', 'fehlgeschlagen'], 'aborted' => ['fail', 'abgebrochen'], 'running' => ['info', 'läuft gerade'], 'waiting' => ['unknown', 'noch nie gelaufen']];
    [$mark, $label, $text] = match ($trigger['state']) {
        'ok' => ['ok', 'Der Anstoss kommt', 'zuletzt '.$time($trigger['last']).($trigger['minutes'] ? ', '.$every($trigger['minutes']) : '')],
        'rare' => ['warn', 'Der Anstoss kommt zu selten', 'zuletzt '.$time($trigger['last']).', '.$every($trigger['minutes']).'. E-Mails gehen dadurch verspätet raus. Empfohlen ist jede Minute.'],
        'lost' => ['fail', 'Der Anstoss bleibt aus', 'zuletzt '.$time($trigger['last']).'. Seither läuft keine Aufgabe mehr: keine E-Mails zu Nachrichten, kein Backup.'],
        default => ['fail', 'Der Anstoss kam noch nie', 'Ohne ihn läuft keine Aufgabe: keine E-Mails zu Nachrichten, kein Backup.'],
    };
@endphp

@section('content')
    <h1 style="margin-bottom:18px">{{ __('nav.schedule') }}</h1>

    <x-todo-banner route="admin.schedule" />

    @if (session('error'))<p class="error-text" role="alert">{{ session('error') }}</p>@endif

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
        @foreach ($tasks as $t)
            <section class="card pad task sec-{{ $states[$t['state']][0] }}">
                <div class="sec-head"><h3>{{ $t['title'] }}</h3><span class="sec-state">{{ $states[$t['state']][1] }}</span></div>
                <p class="small">{{ $t['text'] }}</p>
                <dl class="facts small">
                    <dt>Zeitplan</dt><dd>{{ $t['rhythm'] }}</dd>
                    <dt>Zuletzt</dt><dd>{{ $t['started'] ? $time($t['started']).($t['source'] === 'manual' ? ' (von Hand)' : '') : '–' }}</dd>
                    @if (in_array($t['state'], ['failed', 'aborted'], true))<dt>Zuletzt gelungen</dt><dd>{{ $time($t['last_ok']) ?? 'noch nie' }}</dd>@endif
                    <dt>Nächstes Mal</dt><dd>{{ in_array($trigger['state'], ['never', 'lost'], true) ? 'sobald der Anstoss kommt' : $time($t['next']) }}</dd>
                    @if ($edit && $t['message'])<dt>Meldung</dt><dd>{{ $t['message'] }}</dd>@endif
                </dl>
                @if ($edit)
                    <form method="post" action="{{ route('admin.schedule.run', $t['key']) }}" data-busy>
                        @csrf
                        <button class="btn" type="submit" @disabled($t['state'] === 'running')>Jetzt ausführen</button>
                        <span class="busy" role="status"><span class="spinner"></span> läuft …</span>
                    </form>
                @endif
            </section>
        @endforeach
    </div>
    <p class="hint">Kommt der Anstoss einmal zu spät, holt easychurch die verpassten Aufgaben beim nächsten Mal nach.</p>

    @if ($plugins)
        <h2 class="sec-title">Plugins mit eigener Aufgabe</h2>
        <section class="card pad">
            <p class="small">Diese Plugins haben einen eigenen Lauf, der im Aufgabenplaner einen eigenen Eintrag braucht. Ob er läuft, sieht easychurch nicht. Wie oft er laufen soll, steht in der Beschreibung des Plugins.</p>
            <dl class="facts small">
                @foreach ($plugins as $p)<dt>{{ $p['name'] }}</dt><dd><code>{{ $edit ? 'php '.$p['file'] : basename($p['file']) }}</code></dd>@endforeach
            </dl>
        </section>
    @endif

    @if ($edit)
        <h2 class="sec-title" id="einrichten">Anstoss einrichten</h2>
        <section class="card pad">
            <h3>Mit der Adresse (empfohlen)</h3>
            <div class="sec-line"><code>{{ $url }}</code><button class="btn" type="button" data-copy="{{ $url }}">Kopieren</button></div>
            <p><b>Synology:</b> Systemsteuerung → Aufgabenplaner → Erstellen → Geplante Aufgabe → Benutzerdefiniertes Skript. Zeitplan: täglich, jede Minute wiederholen. Als Skript:</p>
            <div class="sec-line"><code>curl -fsS -o /dev/null '{{ $url }}'</code><button class="btn" type="button" data-copy="curl -fsS -o /dev/null '{{ $url }}'">Kopieren</button></div>
            <p><b>Provider:</b> Bei den Cronjobs die Adresse eintragen, möglichst jede Minute.</p>
            <p class="small muted">Zum Testen die Adresse im Browser öffnen: Es erscheint «OK, der Anstoss ist angekommen». Halte sie geheim. Wer sie kennt, kann aber nur fällige Aufgaben auslösen und sieht keine Daten.</p>
            <form method="post" style="margin-top:10px" action="{{ route('admin.schedule.renew') }}" data-confirm="Neue Adresse erstellen? Die alte gilt dann sofort nicht mehr und muss im Aufgabenplaner ersetzt werden.">
                @csrf
                <button class="btn" type="submit">Neue Adresse erstellen</button>
            </form>
            <h3 style="margin-top:22px">Oder mit dem Befehl auf dem Server</h3>
            <div class="sec-line"><code>{{ $command }}</code><button class="btn" type="button" data-copy="{{ $command }}">Kopieren</button></div>
            <p class="small muted">Jede Minute, als Benutzer des Webservers (Synology: http), nie als root. Hast du diesen Eintrag schon, brauchst du die Adresse nicht. Beides zusammen schadet nicht.</p>
        </section>
        <script>
            document.querySelectorAll('form[data-busy]').forEach((f) => f.addEventListener('submit', () => { f.classList.add('is-busy'); f.querySelector('button').disabled = true; }));
        </script>
    @endif
@endsection
