@extends('layouts.app')

@section('title', __('admin.system.title'))

@section('content')
    <h1 style="margin-bottom:18px">{{ __('admin.system.title') }}</h1>

    <x-todo-banner route="admin.system" />

    @if (session('error'))<p class="error-text" role="alert">{{ session('error') }}</p>@endif

    <section class="card pad" aria-labelledby="update-title" style="margin-bottom:16px">
        <h2 id="update-title">Updates</h2>
        <dl class="facts">
            <dt>Installiert</dt><dd>{{ $version }}</dd>
            <dt>Neueste Version</dt><dd>{{ $update['version'] ?? '–' }}@if ($updateAvailable)
                <span class="badge badge-orange" style="margin-left:6px">neu</span>
            @endif</dd>
            <dt>Zuletzt geprüft</dt><dd>{{ $update['checked_at'] ? \Illuminate\Support\Carbon::parse($update['checked_at'])->timezone(config('app.timezone'))->format('d.m.Y H:i') : 'noch nie' }}</dd>
            <dt>Quelle</dt><dd>{{ $updateRepo ?: 'nicht eingetragen' }}</dd>
        </dl>
        @if ($update['error'])<p class="error-text">{{ $update['error'] }}</p>@endif
        <form method="post" action="{{ route('admin.system.update-check') }}" style="margin:10px 0">@csrf<button class="btn" type="submit">Jetzt prüfen</button></form>

        @if ($updateAvailable)
            <h3>Version {{ $updateAvailable['version'] }} einspielen</h3>
            @if ($updateAvailable['notes'])<pre class="small" style="white-space:pre-wrap;max-height:200px;overflow:auto">{{ $updateAvailable['notes'] }}</pre>@endif
            @if ($updateAvailable['updater'])
                <form method="post" action="{{ route('admin.system.update-install') }}" data-confirm="Version {{ $updateAvailable['version'] }} jetzt installieren? Die Seite ist während des Updates kurz im Wartungsmodus. Ein Datenbank-Backup wird vorher erstellt.">
                    @csrf
                    <button class="btn btn-primary" type="submit">Jetzt aktualisieren</button>
                    <span class="muted small">Lädt den Updater vom Release, sichert die Datenbank, tauscht die Dateien aus und migriert.</span>
                </form>
            @endif
            <details style="margin-top:10px"@if (! $updateAvailable['updater']) open @endif>
                <summary>Manuell aktualisieren (falls der Knopf nicht funktioniert)</summary>
            <ol>
                <li>
                    Die Datei <code>easychurch-updater.php</code> vom Release herunterladen
                    @if ($updateAvailable['url'])
                        (<a href="{{ $updateAvailable['url'] }}" target="_blank" rel="noopener">Release auf GitHub</a>)
                    @endif
                    und in den Ordner von easychurch legen (dorthin, wo <code>artisan</code> liegt).
                </li>
                <li>Die Datei im Browser aufrufen, z. B. <code>{{ rtrim(config('app.url'), '/') }}/easychurch-updater.php</code>. Der Schlüssel zum Anmelden steht in <code>easychurch-updater.key.php</code> im selben Ordner.</li>
                <li>«Aktualisieren» klicken. Der Updater schaltet den Wartungsmodus ein, erstellt ein Backup, tauscht die Dateien aus, aktualisiert die Datenbank und löscht sich am Ende selbst.</li>
            </ol>
            </details>
            <p class="hint">Die vorherige Version bleibt in <code>storage/app/update-backup/</code> gesichert. Ausführlich: <code>docs/installation.md</code>.</p>
        @endif
    </section>

    <div class="grid">
        <section class="card pad">
            <h2>{{ __('admin.system.version') }}</h2>
            <dl class="facts">
                <dt>{{ __('admin.system.version') }}</dt><dd>{{ $version }}</dd>
                <dt>{{ __('admin.system.schema') }}</dt><dd><code class="small">{{ $schema }}</code></dd>
                <dt>PHP</dt><dd>{{ $php }}</dd>
                <dt>Laravel</dt><dd>{{ $laravel }}</dd>
            </dl>
        </section>

        <section class="card pad">
            <h2>Verbindungen</h2>
            @foreach ($checks as $c)
                <div class="rows"><div><span class="status {{ $c['ok'] ? 'ok' : 'err' }}">{{ $c['label'] }}</span><span class="small">{{ $c['info'] }}</span></div></div>
            @endforeach
        </section>

        <section class="card pad">
            <h2>{{ __('admin.system.maintenance') }}</h2>
            @if ($maintenance['active'])<p class="error-text">{{ __('admin.system.maintenanceActive') }}</p>@endif
            <form method="post" action="{{ route('admin.system.maintenance') }}">
                @csrf @method('put')
                <input type="hidden" name="active" value="{{ $maintenance['active'] ? 0 : 1 }}">
                <label class="field">{{ __('admin.system.maintenanceText') }}
                    <textarea name="text" rows="2" maxlength="500">{{ $maintenance['text'] }}</textarea>
                </label>
                <button class="btn {{ $maintenance['active'] ? '' : 'btn-danger' }}" type="submit">
                    {{ $maintenance['active'] ? __('admin.system.maintenanceOff') : __('admin.system.maintenanceOn') }}
                </button>
            </form>
        </section>

        <section class="card pad">
            <h2>{{ __('admin.system.backups') }}</h2>
            <p class="small muted">Nachts um 2:30 automatisch (siehe <a href="{{ route('admin.schedule') }}">Geplante Aufgaben</a>), je Art die letzten 14.</p>
            @if (empty($backups))
                <p class="muted">Noch keine Backups.</p>
            @else
                <ul class="list-plain" style="max-height:220px;overflow:auto">
                    @foreach ($backups as $b)
                        <li>
                            <a class="grow small" href="{{ route('admin.system.backup.download', $b['name']) }}"><code>{{ $b['name'] }}</code></a>
                            <span class="small muted">{{ number_format($b['size'] / 1024, 0, '.', "'") }} KB</span>
                        </li>
                    @endforeach
                </ul>
            @endif
            <form method="post" action="{{ route('admin.system.backup') }}" style="margin-top:10px">
                @csrf
                <button class="btn" type="submit">{{ __('admin.system.backupNow') }}</button>
            </form>
        </section>
    </div>
@endsection
