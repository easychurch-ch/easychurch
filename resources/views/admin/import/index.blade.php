@extends('layouts.app')

@section('title', __('admin.import.title'))

@php
    $statusClass = fn ($s) => ['done' => 'ok', 'failed' => 'err', 'preview' => 'run', 'running' => 'run'][$s] ?? '';
    $sum = fn ($r, $k) => (int) ($r->stats[$k] ?? collect($r->stats['tables'] ?? [])->sum($k === 'errors' ? 'skipped' : $k));
@endphp

@section('content')
    <h1>{{ __('admin.import.title') }}</h1>
    <p class="muted" style="margin-bottom:18px">{{ __('admin.import.intro') }}</p>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="grid">
        <section class="card pad">
            <h2>{{ __('admin.import.wizard.withProfile') }}</h2>
            @if ($profiles->isEmpty())
                <p class="muted">{{ __('admin.import.noProfiles') }}</p>
            @else
                <form method="post" action="{{ route('admin.import.check') }}" enctype="multipart/form-data" class="js-busy">
                    @csrf
                    <label class="field">{{ __('admin.import.profile') }}
                        <select name="profile" required>
                            @foreach ($profiles as $p)
                                <option value="{{ $p->id }}" @selected(old('profile') === $p->id)>{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">{{ __('admin.import.files') }}
                        <input type="file" name="files[]" accept=".csv,.txt,text/csv" multiple required style="display:block;margin-top:6px">
                        <span class="hint">{{ __('admin.import.filesHint') }}</span>
                    </label>
                    <button class="btn btn-primary" type="submit">{{ __('admin.import.check') }}</button>
                    <div class="busy" role="status"><span class="spinner"></span> Wird geprüft …</div>
                </form>
            @endif
        </section>

        <section class="card pad">
            <h2>Export: leere Vorlagen</h2>
            <p class="small muted">Leere CSV-Dateien mit den Spaltennamen als Beispiel für das Satzformat, dazu ein Readme.txt, das die Spalten erklärt (Datum, Ja/Nein, Auswahl, Verweise).</p>
            <p><a class="btn btn-primary" href="{{ route('admin.import.templates') }}">Alle Vorlagen (ZIP)</a>
                <a class="btn" href="{{ route('admin.import.templates', 'readme') }}">Readme.txt</a></p>
            <ul class="list-plain">
                @foreach ($targets as $t)
                    <li><span class="grow">{{ __($t->label()) }}</span> <a class="btn-link" href="{{ route('admin.import.templates', \App\Support\Import\Templates::slug($t)) }}">{{ \App\Support\Import\Templates::slug($t) }}.csv</a></li>
                @endforeach
            </ul>
        </section>

        <section class="card pad">
            <h2>Neue Datei zuordnen (Assistent)</h2>
            <p class="small muted">CSV hochladen, Spalten den Feldern zuordnen, als Profil speichern und prüfen.</p>
            <form method="post" action="{{ route('admin.import.wizard') }}" enctype="multipart/form-data">
                @csrf
                <label class="field">{{ __('admin.import.wizard.target') }}
                    <select name="target" required>
                        @foreach ($targets as $t)
                            <option value="{{ $t->entity() }}">{{ __($t->label()) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">{{ __('admin.import.file') }}
                    <input type="file" name="file" accept=".csv,.txt,text/csv" required style="display:block;margin-top:6px">
                    <span class="hint">CSV mit Komma, Semikolon oder Tab, erste Zeile = Spaltennamen</span>
                </label>
                <button class="btn" type="submit">Weiter zur Zuordnung</button>
            </form>
        </section>

        <section class="card pad">
            <div class="page-head" style="margin-bottom:8px">
                <h2 style="margin:0">{{ __('admin.import.profiles') }}</h2>
                <a class="btn" href="{{ route('admin.import.profiles.create') }}">+ {{ __('admin.import.newProfile') }}</a>
            </div>
            @if ($profiles->isEmpty())
                <p class="muted">{{ __('admin.import.noProfiles') }}</p>
            @endif
            <ul class="list-plain">
                @foreach ($profiles as $p)
                    <li>
                        <span class="grow"><strong>{{ $p->name }}</strong>
                            <span class="small muted">· {{ $p->definition['source'] ?? '' }} · {{ trans_choice('admin.import.formats', count($p->definition['formats'] ?? []), ['n' => count($p->definition['formats'] ?? [])]) }}</span></span>
                        <a class="btn-link" href="{{ route('admin.import.profiles.edit', $p->id) }}">{{ __('admin.import.edit') }}</a>
                        <a class="btn-link" href="{{ route('admin.import.profiles.download', $p->id) }}" title="{{ __('admin.import.download') }}">JSON</a>
                        <form method="post" action="{{ route('admin.import.profiles.destroy', $p->id) }}" onsubmit="return confirm(@js(__('admin.import.deleteQuestion', ['name' => $p->name])))">
                            @csrf @method('delete')
                            <button class="x-btn" type="submit" aria-label="{{ __('admin.import.delete') }}">×</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    <section class="card pad" style="margin-top:18px">
        <h2>{{ __('admin.import.runs') }}</h2>
        @if ($runs->isEmpty())
            <p class="muted">Noch keine Läufe.</p>
        @else
            <div class="lv-table-wrap">
                <table class="data lv-table">
                    <thead><tr>
                        <th>{{ __('admin.import.columns.time') }}</th><th>{{ __('admin.import.columns.profile') }}</th><th>{{ __('admin.import.columns.user') }}</th>
                        <th>{{ __('admin.import.columns.status') }}</th><th class="num">{{ __('admin.import.columns.created') }}</th><th class="num">{{ __('admin.import.columns.updated') }}</th><th class="num">{{ __('admin.import.columns.errors') }}</th>
                    </tr></thead>
                    <tbody>
                    @foreach ($runs as $r)
                        <tr>
                            <td>@if ($r->profile_id)<a href="{{ route('admin.import.show', $r->id) }}">{{ \Illuminate\Support\Carbon::parse($r->started_at)->format('d.m.Y H:i') }}</a>@else{{ \Illuminate\Support\Carbon::parse($r->started_at)->format('d.m.Y H:i') }}@endif</td>
                            <td>{{ $r->profile_name ?? ($r->source === 'kool' ? 'kOOL-Migration (direkt)' : $r->source) }}@if ($r->dry_run && $r->status === 'done') <span class="tag">Probelauf</span>@endif</td>
                            <td>{{ $r->user_name ?? 'Konsole' }}</td>
                            <td><span class="status {{ $statusClass($r->status) }}">{{ __("admin.import.status.{$r->status}") }}</span></td>
                            <td class="num">{{ $sum($r, 'created') }}</td>
                            <td class="num">{{ $sum($r, 'updated') }}</td>
                            <td class="num">{{ (int) ($r->stats['errors'] ?? 0) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <details class="card pad" style="margin-top:18px">
        <summary style="cursor:pointer;font-weight:700">{{ __('admin.import.fields') }}</summary>
        <p class="small muted">{{ __('admin.import.fieldsIntro') }}</p>
        <div class="grid">
            @foreach ($targets as $t)
                <div>
                    <h3 style="margin:8px 0">{{ __($t->label()) }} <code class="small muted">{{ $t->entity() }}</code></h3>
                    <table class="data">
                        @foreach ($t->fields() as $f)
                            <tr>
                                <td><code>{{ $f['key'] }}</code></td>
                                <td>{{ __($f['label']) }}@if (! empty($f['required'])) <span class="tag">{{ __('admin.import.required') }}</span>@endif</td>
                                <td class="small muted">{{ $f['type'] === 'ref' ? '→ '.$f['ref'] : $f['type'] }}@if (! empty($f['options'])) ({{ implode(', ', $f['options']) }})@endif</td>
                            </tr>
                        @endforeach
                        @foreach ($custom[$t->entity()] as $cf)
                            <tr><td><code>cf.{{ $cf->key }}</code></td><td>{{ $cf->label }}</td><td class="small muted">{{ $cf->type }}</td></tr>
                        @endforeach
                    </table>
                </div>
            @endforeach
        </div>
    </details>

    <script>
        document.querySelectorAll('form.js-busy').forEach((f) => f.addEventListener('submit', () => { f.classList.add('is-busy'); setTimeout(() => f.querySelectorAll('button').forEach((b) => b.disabled = true), 0); }));
    </script>
@endsection
