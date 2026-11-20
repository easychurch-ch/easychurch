@extends('layouts.app')

@section('title', __('admin.import.title'))

@php
    $options = collect($target->fields())->map(fn ($f) => ['value' => $f['key'], 'label' => __($f['label']).(! empty($f['required']) ? ' *' : '')])
        ->merge($custom->map(fn ($f) => ['value' => 'cf.'.$f->key, 'label' => $f->label.' (Zusatzfeld)']));
@endphp

@section('content')
    <a class="back" href="{{ route('admin.import') }}">← {{ __('admin.import.back') }}</a>
    <h1>{{ __('admin.import.wizard.fieldsOf', ['target' => __($target->label())]) }}</h1>
    <p class="muted" style="margin-bottom:16px">{{ $w['file'] }} · {{ __('admin.import.wizard.recordCount', ['n' => $count]) }}</p>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="get" class="inline card" style="margin-bottom:16px">
        <label>{{ __('admin.import.wizard.delimiter') }}
            <select name="delimiter" class="input" style="display:inline-block;width:auto" onchange="this.form.submit()">
                @foreach (['auto' => 'automatisch', ';' => __('admin.import.wizard.semicolon'), ',' => __('admin.import.wizard.comma'), "\t" => 'Tab'] as $k => $l)
                    <option value="{{ $k }}" @selected($delimiter === $k)>{{ $l }}</option>
                @endforeach
            </select>
        </label>
        <label>{{ __('admin.import.wizard.encoding') }}
            <select name="encoding" class="input" style="display:inline-block;width:auto" onchange="this.form.submit()">
                <option value="utf8" @selected($encoding === 'utf8')>UTF-8</option>
                <option value="latin1" @selected($encoding === 'latin1')>Windows/Latin-1</option>
            </select>
        </label>
    </form>

    <form method="post" action="{{ route('admin.import.wizard.save', $token) }}" class="js-busy">
        @csrf
        <input type="hidden" name="delimiter" value="{{ $delimiter }}">
        <input type="hidden" name="encoding" value="{{ $encoding }}">

        <div class="lv-table-wrap card" style="padding:0;margin-bottom:16px">
            <table class="data lv-table">
                <thead><tr><th>{{ __('admin.import.wizard.column') }}</th><th>{{ __('admin.import.wizard.value') }} (erste Datensätze)</th><th>{{ __('admin.import.wizard.loadInto') }}</th></tr></thead>
                <tbody>
                @foreach ($header as $h)
                    @php $chosen = old("map.$h", $guess[$h] ?? ''); @endphp
                    <tr>
                        <td><strong>{{ $h }}</strong></td>
                        <td class="small muted" style="white-space:normal">{{ collect($records)->pluck($h)->filter()->take(3)->implode(' · ') }}</td>
                        <td>
                            <select name="map[{{ $h }}]" class="input" style="min-width:220px">
                                <option value="">– nicht übernehmen –</option>
                                @foreach ($options as $o)
                                    <option value="{{ $o['value'] }}" @selected($chosen === $o['value'])>{{ $o['label'] }}</option>
                                @endforeach
                            </select>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <section class="card pad">
            <div class="form-grid">
                <label class="field">{{ __('admin.import.wizard.idColumn') }}
                    <select name="external_id">
                        <option value="">– keine –</option>
                        @foreach ($header as $h)<option value="{{ $h }}" @selected(old('external_id', in_array(mb_strtolower($h), ['id', 'nr', 'nummer'], true) ? $h : '') === $h)>{{ $h }}</option>@endforeach
                    </select>
                    <span class="hint">{{ __('admin.import.wizard.idHint') }}</span>
                </label>
                <label class="field">{{ __('admin.import.wizard.dateFormat') }}
                    <select name="date_format">
                        <option value="dmy" @selected(old('date_format') === 'dmy')>14.03.2026</option>
                        <option value="iso" @selected(old('date_format') === 'iso')>2026-03-14</option>
                    </select>
                </label>
                <label class="field">Modus
                    <select name="mode">
                        <option value="upsert">anlegen oder ändern</option>
                        <option value="create">nur neue anlegen</option>
                        <option value="update">nur bestehende ändern</option>
                    </select>
                </label>
                <label class="field">{{ __('admin.import.wizard.profileName') }}
                    <input type="text" name="name" value="{{ old('name', __($target->label()).' – '.pathinfo($w['file'], PATHINFO_FILENAME)) }}" required maxlength="120">
                </label>
                <label class="field">{{ __('admin.import.wizard.source') }}
                    <input type="text" name="source" value="{{ old('source', 'excel') }}" required pattern="[a-z][a-z0-9_\-]*">
                    <span class="hint">{{ __('admin.import.wizard.sourceHint') }}</span>
                </label>
            </div>
            <div class="actions">
                <button class="btn btn-primary" type="submit">{{ __('admin.import.wizard.saveAndCheck') }}</button>
            </div>
            <div class="busy" role="status"><span class="spinner"></span> Wird geprüft …</div>
        </section>
    </form>

    <script>
        document.querySelectorAll('form.js-busy').forEach((f) => f.addEventListener('submit', () => { f.classList.add('is-busy'); }));
    </script>
@endsection
