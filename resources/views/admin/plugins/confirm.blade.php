@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', ($existing ? 'Plugin aktualisieren' : 'Plugin installieren').' – '.$m['name'])

@section('content')
    <div class="page-head">
        <h1>{{ $m['name'] }} <small>{{ $existing ? 'aktualisieren' : 'installieren' }}</small></h1>
        <div class="page-actions"><a class="btn btn-light" href="{{ $existing ? route('admin.plugins.show', $existing->id) : route('admin.plugins') }}">{!! Icon::svg('arrow-left', 15) !!}Zurück</a></div>
    </div>

    <div class="grid">
        <section class="card pad">
            <h2>Paket</h2>
            <dl class="facts">
                <dt>ID</dt><dd><code>{{ $m['id'] }}</code></dd>
                <dt>Version</dt><dd>@if ($existing){{ $existing->version }} → @endif<b>{{ $m['version'] }}</b>
                    @if ($existing && version_compare($m['version'], $existing->version, '<'))<span class="badge badge-red" style="margin-left:6px">ältere Version</span>@endif</dd>
                <dt>Beschreibung</dt><dd>{{ $m['description'] ?: '–' }}</dd>
                <dt>Quelle</dt><dd>{{ $staged['source']['type'] === 'git' ? 'GitHub '.$staged['source']['repo'].($staged['source']['ref'] ? ' @ '.$staged['source']['ref'] : ' (Standard-Branch)') : 'ZIP-Datei '.$staged['source']['file'] }}</dd>
                <dt>Plugin-API</dt><dd>v{{ $m['api'] }}</dd>
                <dt>Einstieg</dt><dd><code class="small">{{ $m['entry'] }}</code></dd>
                <dt>Hooks</dt><dd>{{ $m['hooks'] ? implode(', ', array_keys($m['hooks'])) : 'keine' }}</dd>
            </dl>
        </section>
        <section class="card pad">
            <h2>Rechte im Plugin</h2>
            <p class="muted small">Erscheinen unter Rollen &amp; Rechte im Block «Plugins». Niemand hat sie, bis du sie vergibst.</p>
            <ul>
                @foreach ($m['permissions'] as $s => $label)
                    <li><b>{{ $label }}</b> <code class="small muted">plugin.{{ $m['id'] }}.{{ $s }}</code></li>
                @endforeach
            </ul>
        </section>
    </div>

    <form method="post" action="{{ route('admin.plugins.install', $staged['token']) }}" class="card pad mt">
        @csrf
        <h2>{!! Icon::svg('shield', 16) !!} Datenzugriff bestätigen</h2>
        @if ($m['scopes'])
            <p class="muted">Das Plugin verlangt diesen Zugriff auf Daten von easychurch. Bestätige jeden Punkt einzeln. Was du nicht ankreuzt, verweigert die Plugin-API (das Plugin funktioniert dann vielleicht nur eingeschränkt).</p>
            @foreach ($m['scopes'] as $s)
                @php $new = $existing && ! in_array($s, $existing->manifest['scopes'] ?? [], true); @endphp
                <label class="check-block"><input type="checkbox" name="scopes[]" value="{{ $s }}" @checked($existing ? in_array($s, $existing->scopes, true) : false)>
                    <span><code>{{ $s }}</code> – {{ $scopeLabels[$s] }} @if ($new)<span class="badge badge-orange">neu</span>@endif</span></label>
            @endforeach
        @else
            <p class="muted">Das Plugin verlangt keinen Zugriff auf Daten von easychurch.</p>
        @endif
        <div class="actions" style="margin-top:14px">
            <button class="btn btn-dark" type="submit">{!! Icon::svg('check', 15) !!}{{ $existing ? 'Version '.$m['version'].' einspielen' : 'Installieren' }}</button>
        </div>
        <p class="hint">{{ $existing ? 'Die bisherige Version wird gesichert (storage/app/plugin-backup) und kommt zurück, falls das Plugin beim Update einen Fehler meldet.' : 'easychurch legt das Plugin in plugins/'.$m['id'].'/ ab, erzeugt Schlüssel und Geheimnis und übergibt sie dem Plugin direkt.' }}</p>
    </form>
    <form method="post" action="{{ route('admin.plugins.discard', $staged['token']) }}" style="margin-top:10px">@csrf @method('delete')<button class="btn-link">Abbrechen und Paket verwerfen</button></form>
@endsection
