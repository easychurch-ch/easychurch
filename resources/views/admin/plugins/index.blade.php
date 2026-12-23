@extends('layouts.app')
@php use App\Support\Icon; use App\Support\Plugins\Plugins; @endphp

@section('title', 'Plugins')

@section('content')
    <div class="page-head"><h1>Plugins <small>Systemadministration</small></h1></div>
    <p class="muted" style="margin-bottom:16px">Plugins sind eigene kleine Apps mit eigenem Repository und eigener Datenbank. Sie erscheinen im Menü und als Kachel, sobald jemand das Recht dazu hat (Rollen &amp; Rechte, Block «Plugins»). An Daten von easychurch kommen sie nur über die Plugin-API und nur mit dem Datenzugriff, den du hier freigibst.</p>

    <x-todo-banner route="admin.plugins" :hint="$canEdit && $updates->isNotEmpty() ? 'Unten mit «Update» einspielen.' : 'Auf der Seite des Plugins aktualisieren.'" />
    @if ($notReady)
        <div class="todo-banner todo-red" role="alert"><span class="badge badge-red">!</span><span><b>Die Datenbank-Anpassung für Plugins fehlt.</b> Bitte das Update unter <a href="{{ route('admin.system') }}">System</a> erneut ausführen oder auf dem Server <code>php artisan migrate --force</code> aufrufen. Bis dahin lassen sich keine Plugins installieren.</span></div>
    @elseif ($pluginError)
        <p class="error-text" role="alert">Plugins konnten nicht gelesen werden: {{ $pluginError }}</p>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <h2 class="h2 plugin-heading">{!! Icon::svg('check-circle', 16) !!} Installierte Plugins</h2>

    @if ($canEdit && $updates->isNotEmpty())
        <section class="card pad todo-card todo-orange plugin-updates" style="margin-bottom:16px">
            <h2>{!! Icon::svg('download', 16) !!} Neue Versionen</h2>
            <ul class="plugin-rows">
                @foreach ($updates as $p)
                    <li>
                        <span><a href="{{ route('admin.plugins.show', $p->id) }}"><b>{{ $p->name }}</b></a> {{ $p->version }} → <b>{{ Plugins::updateAvailable($p) }}</b>
                            <span class="hint">aus {{ Plugins::updateRepo($p) }}@if ($p->source_type !== 'git') (offizielle Quelle; installiert war eine ZIP-Datei)@endif</span></span>
                        <form method="post" action="{{ route('admin.plugins.update', $p->id) }}">@csrf<button class="btn btn-dark btn-sm" type="submit">{!! Icon::svg('download', 14) !!}Update</button></form>
                    </li>
                @endforeach
            </ul>
            <p class="hint">Noch wird nichts ersetzt: Im nächsten Schritt siehst du die neue Version und den verlangten Datenzugriff und bestätigst sie. Daten und Einstellungen des Plugins bleiben.</p>
        </section>
    @endif

    <x-list-view :list="$list" :result="$result" :action="route('admin.plugins')" />

    @if ($canEdit)
        @php $tab = ['git' => 'github', 'zip' => 'zip'][old('source')] ?? 'official'; @endphp
        <nav class="tabs plugin-tabs mt" role="tablist" aria-label="Plugin hinzufügen">
            @foreach (['official' => ['puzzle', 'Offizielle Plugins'], 'github' => ['globe', 'Aus GitHub hinzufügen'], 'zip' => ['upload', 'Aus ZIP-Datei hinzufügen'], 'token' => ['key', 'GitHub-Token'], 'storage' => ['info', 'Ablage']] as $key => [$icon, $label])
                <a href="#plugin-{{ $key }}" role="tab" id="plugin-tab-{{ $key }}" aria-controls="plugin-{{ $key }}" aria-selected="{{ $tab === $key ? 'true' : 'false' }}" @class(['active' => $tab === $key])>{!! Icon::svg($icon, 15) !!} {{ $label }}</a>
            @endforeach
        </nav>
        <div class="plugin-panels">
            <section class="card pad plugin-catalog" id="plugin-official" role="tabpanel" aria-labelledby="plugin-tab-official" @if ($tab !== 'official') hidden @endif>
                @if (! $catalogUrl)
                    <p class="muted">Ausgeschaltet (<code>EASYCHURCH_PLUGIN_CATALOG</code> in der .env ist leer).</p>
                @else
                    @if ($catalog['error'])<p class="error-text" role="alert">{{ $catalog['error'] }}</p>@endif
                    @if ($catalog['token_error'])<p class="error-text" role="alert">{{ $catalog['token_error'] }} <a href="#plugin-token">Token ansehen und ersetzen</a></p>@endif
                    @if ($catalog['items'])
                        <ul class="plugin-rows">
                            @foreach ($catalog['items'] as $item)
                                @php $p = $item['id'] ? $installed->get($item['id']) : null; $newer = $p && $item['version'] && version_compare(ltrim($item['version'], 'vV'), ltrim($p->version, 'vV'), '>'); @endphp
                                <li>
                                    <span>
                                        <a href="{{ $item['url'] }}" target="_blank" rel="noopener"><b>{{ $item['name'] }}</b></a>
                                        @if ($item['version'])<span class="muted small">{{ $item['version'] }}</span>@endif
                                        @if ($item['private'] ?? false)<span class="tag">nicht veröffentlicht</span>@endif
                                        @if ($item['description'])<span class="hint">{{ \Illuminate\Support\Str::limit($item['description'], 140) }}</span>@endif
                                        @if ($item['error'])<span class="hint error-text">{{ $item['error'] }}</span>@endif
                                    </span>
                                    @if ($p && $newer && Plugins::updateRepo($p))
                                        <form method="post" action="{{ route('admin.plugins.update', $p->id) }}">@csrf<button class="btn btn-dark btn-sm" type="submit">{!! Icon::svg('download', 14) !!}Update</button></form>
                                    @elseif ($p)
                                        <a class="muted small" href="{{ route('admin.plugins.show', $p->id) }}">installiert {{ $p->version }}</a>
                                    @elseif ($item['id'] && $item['version'] && ! $item['error'])
                                        <form method="post" action="{{ route('admin.plugins.stage') }}">@csrf<input type="hidden" name="source" value="git"><input type="hidden" name="repo" value="{{ $item['repo'] }}"><button class="btn btn-light btn-sm" type="submit">{!! Icon::svg('download', 14) !!}Installieren</button></form>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @elseif (! $catalog['error'])
                        <p class="muted">Noch keine offiziellen Plugins gefunden.</p>
                    @endif
                    <form method="post" action="{{ route('admin.plugins.catalog') }}" class="inline" style="margin-top:12px">
                        @csrf
                        <button class="btn btn-light btn-sm" type="submit">Neu prüfen</button>
                        <span class="hint" style="margin:0">Stand {{ $catalog['checked_at'] ? dt($catalog['checked_at'])->format('d.m.Y H:i') : '–' }} · <a href="{{ $catalogUrl }}" target="_blank" rel="noopener">auf GitHub ansehen</a></span>
                    </form>
                    @if (! $tokenSource || ($tokenSource === 'update' && ! $catalog['private_repos']))<p class="hint" style="margin-top:12px">Noch nicht veröffentlichte Plugins erscheinen hier, sobald unter <a href="#plugin-token">GitHub-Token</a> ein Token eingetragen ist.</p>@endif
                @endif
            </section>
            <section class="card pad" id="plugin-github" role="tabpanel" aria-labelledby="plugin-tab-github" @if ($tab !== 'github') hidden @endif>
                <form method="post" action="{{ route('admin.plugins.stage') }}">
                    @csrf
                    <input type="hidden" name="source" value="git">
                    <label class="field">Repository
                        <input type="text" name="repo" value="{{ old('source') === 'git' ? old('repo') : '' }}" placeholder="easychurch-ch/easychurch-contactcards" maxlength="200" required>
                        <span class="hint">«besitzer/name» oder die Adresse auf GitHub. Private Repositories brauchen einen Token, siehe <a href="#plugin-token">GitHub-Token</a>.</span>
                    </label>
                    <label class="field">Tag oder Branch (optional)
                        <input type="text" name="ref" value="{{ old('source') === 'git' ? old('ref') : '' }}" placeholder="leer = neuestes Release" maxlength="120">
                        <span class="hint">Leer: neuestes Release (dessen ZIP-Datei, sonst der Quellcode des Tags). Ohne Release: der Standard-Branch.</span>
                    </label>
                    <button class="btn btn-dark" type="submit">{!! Icon::svg('download', 15) !!}Paket laden und prüfen</button>
                </form>
            </section>
            <section class="card pad" id="plugin-zip" role="tabpanel" aria-labelledby="plugin-tab-zip" @if ($tab !== 'zip') hidden @endif>
                <form method="post" action="{{ route('admin.plugins.stage') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="source" value="zip">
                    <label class="field">ZIP-Datei
                        <input type="file" name="file" accept=".zip,application/zip" required>
                        <span class="hint">Mit <code>plugin.json</code> im Wurzelordner (oder in einem einzigen Unterordner), höchstens 50 MB.</span>
                    </label>
                    <button class="btn btn-dark" type="submit">{!! Icon::svg('upload', 15) !!}Hochladen und prüfen</button>
                </form>
                <p class="hint" style="margin-top:12px">Noch wird nichts installiert: Im nächsten Schritt siehst du Name, Version, Rechte und den verlangten Datenzugriff und bestätigst ihn.</p>
            </section>
            <section class="card pad" id="plugin-token" role="tabpanel" aria-labelledby="plugin-tab-token" hidden>
                <p>Mit einem GitHub-Token, der nur lesen darf, erscheinen auch die noch nicht veröffentlichten Plugins (private Repositories) in der Liste «Offizielle Plugins» und lassen sich installieren und aktualisieren.</p>
                @if ($tokenSource && $catalog['token_error'])
                    <p class="error-text" role="alert">{{ $catalog['token_error'] }}</p>
                @elseif ($tokenSource && $catalog['private_repos'])
                    <p>Der Token sieht {{ $catalog['private_repos'] === 1 ? 'ein privates Repository' : $catalog['private_repos'].' private Repositories' }} von «{{ config('easychurch.plugin_catalog') }}».</p>
                @endif
                @if ($tokenSource === 'env')
                    <p><span class="tag tag-open">eingetragen</span> Der Token steht als <code>EASYCHURCH_PLUGIN_TOKEN</code> in der .env. Zum Ändern dort anpassen und danach «Neu prüfen» drücken.</p>
                @else
                    @if ($tokenSource === 'settings')
                        <p><span class="tag tag-open">eingetragen</span> Gespeichert am {{ dt($tokenSavedAt)->format('d.m.Y H:i') }}. Der Token wird nicht mehr angezeigt.</p>
                    @elseif ($tokenSource === 'update')
                        <p class="hint">Im Moment gilt der Token der Update-Prüfung aus der .env. Ein hier eingetragener geht vor.</p>
                    @endif
                    <form method="post" action="{{ route('admin.plugins.token') }}">
                        @csrf @method('put')
                        <label class="field">{{ $tokenSource === 'settings' ? 'Neuer GitHub-Token' : 'GitHub-Token' }}
                            <input type="password" name="github_token" value="" autocomplete="new-password" spellcheck="false" maxlength="255" placeholder="github_pat_…" required>
                            <span class="hint">Er wird bei GitHub geprüft und verschlüsselt gespeichert.</span>
                        </label>
                        <button class="btn btn-dark" type="submit">{!! Icon::svg('key', 15) !!}Prüfen und speichern</button>
                    </form>
                    @if ($tokenSource === 'settings')
                        <form method="post" action="{{ route('admin.plugins.token.delete') }}" style="margin-top:12px">@csrf @method('delete')<button class="btn btn-light btn-sm" type="submit">Token löschen</button></form>
                    @endif
                @endif
                    <h3 class="mt">So erstellst du den Token</h3>
                    <ol>
                        <li><a href="{{ $tokenUrl }}" target="_blank" rel="noopener">Seite auf GitHub öffnen</a>. Name, Ablauf und das Recht «Contents: Read-only» sind schon ausgefüllt.</li>
                        <li>Bei «Resource owner» muss <b>{{ config('easychurch.plugin_catalog') }}</b> stehen, nicht dein eigenes Konto.</li>
                        <li>Bei «Repository access» die privaten Plugins auswählen (oder «All repositories»).</li>
                        <li>Token erzeugen, kopieren und {{ $tokenSource === 'env' ? 'in der .env ersetzen' : 'hier einfügen' }}.</li>
                    </ol>
            </section>
            <section class="card pad" id="plugin-storage" role="tabpanel" aria-labelledby="plugin-tab-storage" @if ($tab !== 'storage') hidden @endif>
                <dl class="facts">
                    <dt>Ordner</dt><dd><code class="small">{{ $pluginDir }}</code></dd>
                    <dt>Schreibbar</dt><dd>{{ $dirWritable ? 'ja' : 'nein – bitte Schreibrechte für den Webserver geben' }}</dd>
                    <dt>Plugin-API</dt><dd><code class="small">{{ \App\Support\Plugins\Plugins::apiUrl() }}</code></dd>
                </dl>
                <p class="hint">Beschreibung für Entwickler: <code>docs/plugins.md</code>.</p>
            </section>
        </div>
        <script>
            (function () {
                var tabs = document.querySelectorAll('.plugin-tabs [role=tab]');
                function show(id, push) {
                    var found = false;
                    tabs.forEach(function (t) { if (t.getAttribute('aria-controls') === id) found = true; });
                    if (!found) return;
                    tabs.forEach(function (t) {
                        var on = t.getAttribute('aria-controls') === id;
                        t.classList.toggle('active', on);
                        t.setAttribute('aria-selected', on ? 'true' : 'false');
                        document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
                    });
                    if (push) history.replaceState(null, '', '#' + id);
                }
                tabs.forEach(function (t) { t.addEventListener('click', function (e) { e.preventDefault(); show(t.getAttribute('aria-controls'), true); }); });
                window.addEventListener('hashchange', function () { show(location.hash.slice(1), false); });
                if (location.hash) show(location.hash.slice(1), false);
            })();
        </script>
    @endif
@endsection
