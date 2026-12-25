@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', $p->name.' – Plugins')

@section('content')
    <div class="page-head">
        <h1>{{ $p->name }} <small>Plugin {{ $p->version }}</small> @unless ($p->active)<span class="badge">ausgeschaltet</span>@endunless</h1>
        <div class="page-actions">
            <a class="btn btn-light" href="{{ route('admin.plugins') }}">{!! Icon::svg('arrow-left', 15) !!}Alle Plugins</a>
            @if ($p->active && \App\Support\Plugins\Plugins::canView($p, auth()->user()))<a class="btn btn-dark" href="{{ route('apps.show', $p->id) }}">{!! Icon::svg('external', 15) !!}Öffnen</a>@endif
        </div>
    </div>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif
    @if ($update)<div class="todo-banner todo-orange" role="status"><span class="badge badge-orange">1</span><span><b>Version {{ $update }} ist verfügbar.</b> Unten unter «Aktualisieren» einspielen.</span></div>@endif
    @unless ($dirExists)<p class="error-text">Der Ordner des Plugins fehlt ({{ \App\Support\Plugins\Plugins::dir($p->id) }}).</p>@endunless
    @if ($dirExists && ! $keyFile)<p class="error-text">Die Zugangsdaten fehlen im Ordner des Plugins. Unten «Schlüssel erneuern» legt sie neu ab.</p>@endif

    <div class="grid">
        <section class="card pad">
            <h2>Übersicht</h2>
            <dl class="facts">
                <dt>ID</dt><dd><code>{{ $p->id }}</code></dd>
                <dt>Beschreibung</dt><dd>{{ $p->description ?: '–' }}</dd>
                <dt>Quelle</dt><dd>{{ \App\Support\Plugins\Plugins::sourceLabel($p) }}</dd>
                <dt>Adresse</dt><dd><code class="small">{{ $entryUrl }}</code></dd>
                <dt>Im Portal</dt><dd><code class="small">{{ route('apps.show', $p->id) }}</code></dd>
                <dt>Installiert</dt><dd>{{ dt($p->created_at)->format('d.m.Y H:i') }}</dd>
                <dt>Geändert</dt><dd>{{ dt($p->updated_at)->format('d.m.Y H:i') }}</dd>
            </dl>
            <form method="post" action="{{ route('admin.plugins.active', $p->id) }}" style="margin-top:12px">
                @csrf @method('put')
                <input type="hidden" name="active" value="{{ $p->active ? 0 : 1 }}">
                @if ($p->active)
                    <button class="btn btn-light" data-confirm="«{{ $p->name }}» ausschalten? Menüpunkt, Kachel und Plugin-API sind sofort gesperrt. Die Daten bleiben.">Ausschalten</button>
                @else
                    <button class="btn btn-dark">Einschalten</button>
                @endif
            </form>
        </section>

        <section class="card pad">
            <h2>{!! Icon::svg('list', 16) !!} Platz im Menü</h2>
            @php
                $key = 'plugin-'.$p->id;
                $here = '';
                foreach ($menu as $s) {
                    foreach ($s['items'] as $i) {
                        $here = $i['key'] === $key ? 'section:'.$s['id'] : (in_array($key, array_column($i['nested'], 'key'), true) ? '>'.$i['key'] : $here);
                    }
                }
            @endphp
            <form method="post" action="{{ route('admin.plugins.menu', $p->id) }}">
                @csrf @method('put')
                <label for="p-place">Wo steht «{{ $p->manifest['menu']['label'] ?? '' ?: $p->name }}»?</label>
                <select id="p-place" name="place" @disabled(! $canMenu)>
                    @foreach ($menu as $s)
                        <optgroup label="{{ $s['label'] ?: 'Oberster Teil (ohne Überschrift)' }}">
                            <option value="section:{{ $s['id'] }}" @selected($here === 'section:'.$s['id'])>{{ $s['label'] ? 'Im Abschnitt «'.$s['label'].'»' : 'Im obersten Teil' }}</option>
                            @foreach ($s['items'] as $i)
                                @unless (in_array($i['key'], [$key, \App\Support\CustomMenu::PINNED], true))<option value=">{{ $i['key'] }}" @selected($here === '>'.$i['key'])>Eingerückt unter «{{ $i['label'] }}»</option>@endunless
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                @if ($canMenu)<button class="btn btn-light" type="submit" style="margin-top:10px">Speichern</button>@endif
            </form>
            <p class="muted small" style="margin-top:10px">Die genaue Reihenfolge legst du durch Ziehen fest: <a href="{{ route('admin.menu') }}">Darstellung → Menü</a>.</p>
        </section>

        <section class="card pad">
            <h2>Rechte im Plugin</h2>
            <p class="muted small">Vergeben unter <a href="{{ route('admin.roles') }}#theme-plugins">Rollen &amp; Rechte</a> (Block «Plugins»). Menüpunkt und Kachel sieht, wer «{{ $p->manifest['permissions'][$p->manifest['menu']['permission'] ?? 'view'] ?? 'view' }}» hat.</p>
            <ul>
                @foreach ($permissions as $perm)<li>{{ $perm['label'] }} <code class="small muted">{{ $perm['key'] }}</code></li>@endforeach
            </ul>
        </section>

        <section class="card pad">
            <h2>{!! Icon::svg('shield', 16) !!} Datenzugriff</h2>
            @if ($p->manifest['scopes'])
                <form method="post" action="{{ route('admin.plugins.scopes', $p->id) }}">
                    @csrf @method('put')
                    @foreach ($p->manifest['scopes'] as $s)
                        <label class="check-block"><input type="checkbox" name="scopes[]" value="{{ $s }}" @checked(in_array($s, $p->scopes, true))> <span><code>{{ $s }}</code> – {{ $scopeLabels[$s] }}</span></label>
                    @endforeach
                    <button class="btn btn-light" type="submit" style="margin-top:10px">Datenzugriff speichern</button>
                </form>
            @else
                <p class="muted">Das Plugin verlangt keinen Zugriff auf Daten von easychurch.</p>
            @endif
        </section>
    </div>

    <section class="card pad mt">
        <h2>{!! Icon::svg('settings', 16) !!} Einstellungen</h2>
        <form method="post" action="{{ route('admin.plugins.config', $p->id) }}">
            @csrf @method('put')
            <div class="grid">
                @foreach ($p->manifest['config'] ?? [] as $f)
                    @php $k = $f['key']; $v = old("config.$k", $config[$k]); @endphp
                    <div>
                        @if ($f['type'] === 'bool')
                            <label class="check-inline"><input type="hidden" name="config[{{ $k }}]" value="0"><input type="checkbox" name="config[{{ $k }}]" value="1" @checked($v)> {{ $f['label'] }}</label>
                        @else
                            <label class="field">{{ $f['label'] }}@if ($f['required']) *@endif
                                @switch($f['type'])
                                    @case('textarea')<textarea name="config[{{ $k }}]" rows="4">{{ $v }}</textarea>@break
                                    @case('select')<select name="config[{{ $k }}]"><option value=""></option>@foreach ($f['options'] as $o)<option value="{{ $o }}" @selected((string) $v === $o)>{{ $o }}</option>@endforeach</select>@break
                                    @case('secret')<input type="password" name="config[{{ $k }}]" value="" autocomplete="new-password" placeholder="{{ $v ? '•••••• (gesetzt – leer lassen = unverändert)' : 'nicht gesetzt' }}">@break
                                    @default<input type="{{ ['url' => 'url', 'email' => 'email', 'number' => 'number'][$f['type']] ?? 'text' }}" name="config[{{ $k }}]" value="{{ $v }}" @if ($f['type'] === 'number') step="any" @endif>
                                @endswitch
                                @if ($f['help'])<span class="hint">{{ $f['help'] }}</span>@endif
                            </label>
                            @if ($f['type'] === 'secret' && $v)<label class="check-inline small"><input type="checkbox" name="config[{{ $k }}__clear]" value="1"> Wert löschen</label>@endif
                        @endif
                        @error("config.$k")<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div>
                    <label class="field">Abweichende Adresse des Plugins (optional)
                        <input type="url" name="url" value="{{ old('url', $p->url) }}" placeholder="{{ rtrim((string) (config('easychurch.plugin_url') ?: url('/plugins')), '/').'/'.$p->id }}">
                        <span class="hint">Nur nötig, wenn der Ordner unter einer anderen Adresse erreichbar ist (z. B. eigener Alias im Webserver). Leer = Standard.</span>
                    </label>
                    @error('url')<p class="error-text">{{ $message }}</p>@enderror
                </div>
            </div>
            @unless ($p->manifest['config'] ?? [])<p class="muted">Das Plugin hat keine Einstellungen hier. Weitere Einstellungen macht es selbst (Recht «admin» im Plugin).</p>@endunless
            <button class="btn btn-dark" type="submit">Einstellungen speichern</button>
        </form>
    </section>

    <div class="grid mt">
        <section class="card pad">
            <h2>{!! Icon::svg('download', 16) !!} Aktualisieren</h2>
            @if ($updateRepo)
                @if ($p->source_type !== 'git')<p class="muted small">Installiert aus einer ZIP-Datei. Es gibt eine offizielle Quelle mit derselben Plugin-ID: Ein Update kommt von dort, danach gilt sie als Quelle.</p>@endif
                <dl class="facts">
                    <dt>Installiert</dt><dd>{{ $p->version }}</dd>
                    <dt>Neueste Version</dt><dd>{{ $p->latest_version ?? '–' }}</dd>
                    <dt>Zuletzt geprüft</dt><dd>{{ $p->latest_checked_at ? dt($p->latest_checked_at)->format('d.m.Y H:i') : 'noch nie' }}</dd>
                </dl>
                <form method="post" action="{{ route('admin.plugins.check', $p->id) }}" class="inline">@csrf<button class="btn btn-light">Jetzt prüfen</button></form>
                <form method="post" action="{{ route('admin.plugins.update', $p->id) }}" style="margin-top:10px">
                    @csrf
                    <label class="field">Tag oder Branch (optional)<input type="text" name="ref" maxlength="120" placeholder="leer = neuestes Release"></label>
                    <button class="btn btn-dark">Aus {{ $updateRepo }} laden</button>
                </form>
            @endif
            <form method="post" action="{{ route('admin.plugins.stage') }}" enctype="multipart/form-data" style="margin-top:12px">
                @csrf
                <input type="hidden" name="source" value="zip"><input type="hidden" name="update" value="{{ $p->id }}">
                <label class="field">Neue Version als ZIP-Datei<input type="file" name="file" accept=".zip,application/zip" required></label>
                <button class="btn btn-light">Hochladen und prüfen</button>
            </form>
        </section>

        <section class="card pad">
            <h2>{!! Icon::svg('key', 16) !!} Schlüssel</h2>
            <p class="muted small">easychurch legt API-Schlüssel und Geheimnis in <code>plugins/{{ $p->id }}/{{ \App\Support\Plugins\Plugins::KEY_FILE }}</code> ab; gespeichert sind hier nur der Hash und das verschlüsselte Geheimnis. Angezeigt wird beides nie.</p>
            <p>Zugangsdaten im Ordner: <b>{{ $keyFile ? 'vorhanden' : 'fehlen' }}</b></p>
            <form method="post" action="{{ route('admin.plugins.keys', $p->id) }}">@csrf<button class="btn btn-light" data-confirm="Neuen Schlüssel erzeugen? Der alte gilt sofort nicht mehr.">Schlüssel erneuern</button></form>
        </section>

        <section class="card pad">
            <h2 style="color:var(--danger)">{!! Icon::svg('trash', 16) !!} Entfernen</h2>
            <p class="muted small">Ruft den Hook «uninstall» auf und löscht danach Rechte in Rollen und Matrix, Einstellungen, gemeldete Aufgaben und Schlüssel. Tipp: Zum Pausieren reicht «Ausschalten».</p>
            <form method="post" action="{{ route('admin.plugins.destroy', $p->id) }}">
                @csrf @method('delete')
                <label class="check-block"><input type="checkbox" name="keep_data" value="1" checked><span>Daten des Plugins behalten (Ordner wird nach storage/app/plugin-backup verschoben)</span></label>
                <label class="check-block"><input type="checkbox" name="force" value="1"><span>Auch entfernen, wenn das Plugin einen Fehler meldet</span></label>
                <label class="field">Zum Bestätigen die ID <code>{{ $p->id }}</code> eintippen<input type="text" name="confirm" autocomplete="off" required></label>
                @error('confirm')<p class="error-text">{{ $message }}</p>@enderror
                <button class="btn btn-light" style="color:var(--danger)">Plugin entfernen</button>
            </form>
        </section>
    </div>
@endsection
