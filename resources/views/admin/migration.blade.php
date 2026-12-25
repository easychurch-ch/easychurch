@extends('layouts.app')

@section('title', 'Migration')

@php
    $fmt = fn ($n) => number_format((int) $n, 0, '.', "'");
    $label = fn ($t) => $tables[$t] ?? $t;
    // Reihenfolge wie im Menü der Bereiche (MySQL sortiert JSON-Schlüssel um)
    $ordered = fn (array $stats) => array_filter(array_replace(array_fill_keys(array_keys($tables), null), \Illuminate\Support\Arr::except($stats, ['log_warnings', 'role_rights', 'user_links', 'chat', 'access_groups'])));
@endphp

@section('content')
<div class="stack">
    <div>
        <h1>Migration aus kOOL</h1>
        <p class="muted">Haushalte, Personen, Adressen, Kontakte, Beziehungen und Schlüssel direkt aus der kOOL-Datenbank übernehmen.
            Wiederholbar: Ein weiterer Lauf aktualisiert die übernommenen Einträge, statt sie doppelt anzulegen.</p>
    </div>

    @if ($r = session('result'))
        @if ($r['ok'])
            <div class="alert alert-success" role="status">
                <h2>{{ $r['dry_run'] ? 'Probelauf erfolgreich – nichts gespeichert' : 'Migration abgeschlossen' }}</h2>
                @if ($r['reset'])
                    <p>Vorher geleert: {{ $fmt($r['deleted']) }} Zeilen Fachdaten.</p>
                @endif
                <table class="data">
                    <thead><tr><th>Bereich</th><th class="num">neu</th><th class="num">aktualisiert</th></tr></thead>
                    <tbody>
                    @foreach ($ordered($r['stats']) as $t => $s)
                        <tr><td>{{ $label($t) }}</td><td class="num">{{ $fmt($s['created']) }}</td><td class="num">{{ $fmt($s['updated']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                @if (isset($r['stats']['role_rights']))
                    @php $rr = $r['stats']['role_rights']; @endphp
                    <p>Spezialrechte: {{ $fmt($rr['restored']) }} erhalten.
                        @if ($rr['kept'])<b>{{ $fmt($rr['kept']) }} ohne passende Gruppe</b> – bitte unter <a href="{{ route('admin.roles', ['tab' => 'special']) }}">Rollen &amp; Rechte → Spezialrechte</a> von Hand zuweisen.@endif</p>
                @endif
                @if (isset($r['stats']['user_links']))
                    @php $ul = $r['stats']['user_links']; @endphp
                    <p>Benutzer: {{ $fmt($ul['restored']) }} wieder mit ihrer Person verknüpft.
                        @if ($ul['kept'])<b>{{ $fmt($ul['kept']) }} ohne passende Person</b> – bitte unter <a href="{{ route('admin.users') }}">Benutzer</a> prüfen.@endif</p>
                @endif
                @if (array_filter($r['stats']['access_groups'] ?? []))
                    @php $ag = $r['stats']['access_groups']; @endphp
                    <p>Schliesssystem: {{ $fmt($ag['linked']) }} Berechtigungen neu verbunden.
                        @if ($ag['open'])<b>{{ $fmt($ag['open']) }} ohne passende Gruppe</b> – bitte unter <a href="{{ route('admin.access-groups', ['f' => ['open' => '1']]) }}">Schliessgruppen</a> zuweisen oder entfernen.@endif</p>
                @endif
                @if (isset($r['stats']['chat']))
                    <p>Austausch: {{ $fmt($r['stats']['chat']['kept']) }} Beiträge und Nachrichten behalten.</p>
                @endif
                @if ($w = ($r['stats']['log_warnings']['created'] ?? 0))
                    <p>{{ $fmt($w) }} Angaben konnten nicht übernommen werden (z. B. Datumsfelder mit Freitext). Sie stehen in <code>storage/logs/kool-migration.log</code> und können vom Sekretariat nachgetragen werden.</p>
                @endif
            </div>
        @else
            <div class="alert alert-danger" role="alert">
                <h2>Migration fehlgeschlagen – es wurde nichts geändert</h2>
                <p>{{ $r['error'] }}</p>
            </div>
        @endif
    @endif

    <div class="grid">
        <section class="card pad" aria-labelledby="source-title">
            <h2 id="source-title">Quelle: kOOL-Datenbank</h2>
            @if ($source['ok'])
                <p><span class="status ok">Verbunden</span></p>
                <dl class="facts">
                    <dt>Server</dt><dd>{{ $source['host'] }}</dd>
                    <dt>Datenbank</dt><dd>{{ $source['database'] }}</dd>
                    <dt>Version</dt><dd>{{ $source['version'] }}</dd>
                    <dt>Familien</dt><dd>{{ $fmt($source['households']) }}</dd>
                    <dt>Personen</dt><dd>{{ $fmt($source['people']) }} <span class="muted">(davon {{ $fmt($source['peopleActive']) }} nicht gelöscht)</span></dd>
                </dl>
            @else
                <p><span class="status err">Nicht erreichbar</span></p>
                <p class="error-text">{{ $source['error'] }}</p>
                <p class="muted small">Zugang in <code>.kooldb.cnf</code> im Projektordner prüfen (Abschnitt <code>[client]</code>).</p>
            @endif
        </section>

        <section class="card pad" aria-labelledby="target-title">
            <h2 id="target-title">Ziel: {{ site_name() }}</h2>
            <table class="data">
                <thead><tr><th>Bereich</th><th class="num">Einträge</th><th class="num">aktiv</th></tr></thead>
                <tbody>
                @foreach ($local as $row)
                    <tr><td>{{ $row['label'] }}</td><td class="num">{{ $fmt($row['total']) }}</td><td class="num">{{ $row['active'] === null ? '–' : $fmt($row['active']) }}</td></tr>
                @endforeach
                </tbody>
            </table>
        </section>
    </div>

    @if (\App\Modules\Access\AccessGroups::ready() && Gate::allows('reservations.resources'))@include('admin.access._file')@endif

    <section class="card pad" aria-labelledby="run-title">
        <h2 id="run-title">Migration starten</h2>
        <form method="post" action="{{ route('admin.migration.run') }}" id="migration-form">
            @csrf
            <label class="check">
                <input type="checkbox" name="reset" value="1" id="reset" @checked(old('reset'))>
                <span>Vorher alle Fachdaten leeren
                    <small>Löscht Personen, Haushalte, Gruppen, Termine, Reservationen, Dienstplan und frühere Importläufe und liest sie neu ein. Benutzerkonten, Einstellungen und Protokoll bleiben.
                        Benutzer werden danach wieder mit ihrer Person verknüpft. Die Raumverwaltung (Räume, Buchungseinheiten, Material) und die Schlüsselverwaltung bleiben: Aus kOOL kommen nur fehlende Einträge dazu, bestehende werden aktualisiert.
                        @if ($resetOnDeploy) In dieser Instanz ist <code>reset_on_deploy</code> eingeschaltet. @endif</small>
                </span>
            </label>
            <div id="confirm-box" @if (! old('reset')) hidden @endif>
                <fieldset style="margin-bottom:16px">
                    <legend>Bleibt erhalten – nur ankreuzen, was auch geleert werden soll</legend>
                    @foreach ([
                        'rights' => ['Spezialrechte und Änderungen an Gruppen und Teams', 'Zusatzrechte, von Hand angelegte Rollen-Gruppen und Teams, von Hand geänderte Mitglieder und Leiter.'],
                        'chat' => ['Beiträge im Austausch', 'Feedback, Ideen, Tickets, Kommentare und private Unterhaltungen.'],
                        'channels' => ['Kanäle und Kategorien im Austausch', 'Zurück auf Feedback, Ideen und Support. Löscht auch alle Beiträge.'],
                    ] as $key => [$title, $hint])
                        <label class="check">
                            <input type="checkbox" name="clear[]" value="{{ $key }}" @checked(in_array($key, (array) old('clear', []), true))>
                            <span>{{ $title }} <small>{{ $hint }}</small></span>
                        </label>
                    @endforeach
                </fieldset>
                <label class="field" style="max-width:320px">Zur Bestätigung „{{ $confirmWord }}“ eintippen
                    <input type="text" name="confirm" value="" autocomplete="off" spellcheck="false">
                </label>
                @error('confirm')<p class="error-text" role="alert">{{ $message }}</p>@enderror
            </div>
            <div class="actions">
                <button class="btn" type="submit" name="mode" value="dry" @disabled(! $source['ok'])>Probelauf (nichts speichern)</button>
                <button class="btn btn-primary" type="submit" name="mode" value="run" id="run-btn" @disabled(! $source['ok'])>Migration starten</button>
            </div>
            <div class="busy" role="status"><span class="spinner"></span> Migration läuft – das dauert einige Sekunden …</div>
        </form>
    </section>

    <section class="card pad" aria-labelledby="runs-title">
        <h2 id="runs-title">Letzte Läufe</h2>
        @if ($runs->isEmpty())
            <p class="muted">Noch keine Läufe.</p>
        @else
            <table class="data">
                <thead>
                <tr><th>Zeit</th><th>Benutzer</th><th>Art</th><th>Status</th><th>Ergebnis</th></tr>
                </thead>
                <tbody>
                @foreach ($runs as $run)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($run->started_at)->format('d.m.Y H:i') }}</td>
                        <td>{{ $run->user_name ?? 'Konsole' }}</td>
                        <td>{{ $run->dry_run ? 'Probelauf' : ($run->deleted ? 'Migration mit Leeren' : 'Migration') }}</td>
                        <td>
                            @switch($run->status)
                                @case('done')<span class="status ok">ok</span>@break
                                @case('failed')<span class="status err">Fehler</span>@break
                                @default<span class="status run">läuft</span>
                            @endswitch
                        </td>
                        <td class="small">
                            @if ($run->status === 'failed')
                                <span class="error-text">{{ \Illuminate\Support\Str::limit($run->error, 160) }}</span>
                            @else
                                @foreach ($ordered($run->tables) as $t => $s)
                                    <span class="tag">{{ $label($t) }}: {{ $fmt($s['created'] ?? 0) }} neu, {{ $fmt($s['updated'] ?? 0) }} akt.</span>
                                @endforeach
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </section>
</div>

<script>
    // Bestätigungsfeld nur bei „vorher leeren“, Startknopf dann rot; während des Laufs Knöpfe sperren.
    (() => {
        const form = document.getElementById('migration-form');
        const reset = document.getElementById('reset');
        const box = document.getElementById('confirm-box');
        const run = document.getElementById('run-btn');
        const sync = () => {
            box.hidden = !reset.checked;
            run.classList.toggle('btn-danger', reset.checked);
            run.classList.toggle('btn-primary', !reset.checked);
            run.textContent = reset.checked ? 'Leeren und neu migrieren' : 'Migration starten';
        };
        // Ohne Kanäle keine Beiträge: Kanäle leeren kreuzt die Beiträge mit an
        const chat = form.querySelector('[value=chat]');
        const channels = form.querySelector('[value=channels]');
        const syncChat = () => { if (channels.checked) chat.checked = true; };
        channels.addEventListener('change', syncChat);
        chat.addEventListener('change', () => { if (!chat.checked) channels.checked = false; });
        syncChat();
        reset.addEventListener('change', sync);
        sync();
        form.addEventListener('submit', (e) => {
            const mode = e.submitter?.value;
            if (form.classList.contains('is-busy')) { e.preventDefault(); return; }
            // Gewählten Knopf mitsenden, auch wenn die Knöpfe gleich gesperrt werden
            const hidden = document.createElement('input');
            hidden.type = 'hidden'; hidden.name = 'mode'; hidden.value = mode ?? 'dry';
            form.appendChild(hidden);
            form.classList.add('is-busy');
            setTimeout(() => form.querySelectorAll('button').forEach((b) => b.disabled = true), 0);
        });
    })();
</script>
@endsection
