@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Plugins')

@section('content')
    <div class="page-head"><h1>Plugins <small>Systemadministration</small></h1></div>
    <p class="muted" style="margin-bottom:16px">Plugins sind eigene kleine Apps mit eigenem Repository und eigener Datenbank. Sie erscheinen im Menü und als Kachel, sobald jemand das Recht dazu hat (Rollen &amp; Rechte, Block «Plugins»). An Daten von easychurch kommen sie nur über die Plugin-API und nur mit dem Datenzugriff, den du hier freigibst.</p>

    <x-todo-banner route="admin.plugins" hint="Auf der Seite des Plugins aktualisieren." />
    @if ($notReady)
        <div class="todo-banner todo-red" role="alert"><span class="badge badge-red">!</span><span><b>Die Datenbank-Anpassung für Plugins fehlt.</b> Bitte das Update unter <a href="{{ route('admin.system') }}">System</a> erneut ausführen oder auf dem Server <code>php artisan migrate --force</code> aufrufen. Bis dahin lassen sich keine Plugins installieren.</span></div>
    @elseif ($pluginError)
        <p class="error-text" role="alert">Plugins konnten nicht gelesen werden: {{ $pluginError }}</p>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <x-list-view :list="$list" :result="$result" :action="route('admin.plugins')" />

    @if ($canEdit)
        <div class="grid mt">
            <section class="card pad">
                <h2>{!! Icon::svg('globe', 16) !!} Aus GitHub hinzufügen</h2>
                <form method="post" action="{{ route('admin.plugins.stage') }}">
                    @csrf
                    <input type="hidden" name="source" value="git">
                    <label class="field">Repository
                        <input type="text" name="repo" value="{{ old('source') === 'git' ? old('repo') : '' }}" placeholder="easychurch-ch/easychurch-contactcards" maxlength="200" required>
                        <span class="hint">«besitzer/name» oder die Adresse auf GitHub. Bei privaten Repositories braucht es <code>EASYCHURCH_PLUGIN_TOKEN</code> in der .env (Leserecht «Contents»).</span>
                    </label>
                    <label class="field">Tag oder Branch (optional)
                        <input type="text" name="ref" value="{{ old('source') === 'git' ? old('ref') : '' }}" placeholder="leer = neuestes Release" maxlength="120">
                        <span class="hint">Leer: neuestes Release (dessen ZIP-Datei, sonst der Quellcode des Tags). Ohne Release: der Standard-Branch.</span>
                    </label>
                    <button class="btn btn-dark" type="submit">{!! Icon::svg('download', 15) !!}Paket laden und prüfen</button>
                </form>
            </section>
            <section class="card pad">
                <h2>{!! Icon::svg('upload', 16) !!} Aus ZIP-Datei hinzufügen</h2>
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
            <section class="card pad">
                <h2>{!! Icon::svg('info', 16) !!} Ablage</h2>
                <dl class="facts">
                    <dt>Ordner</dt><dd><code class="small">{{ $pluginDir }}</code></dd>
                    <dt>Schreibbar</dt><dd>{{ $dirWritable ? 'ja' : 'nein – bitte Schreibrechte für den Webserver geben' }}</dd>
                    <dt>Plugin-API</dt><dd><code class="small">{{ \App\Support\Plugins\Plugins::apiUrl() }}</code></dd>
                </dl>
                <p class="hint">Beschreibung für Entwickler: <code>docs/plugins.md</code>.</p>
            </section>
        </div>
    @endif
@endsection
