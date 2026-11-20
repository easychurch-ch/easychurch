@extends('layouts.app')

@section('title', __('admin.fields.title'))

@php
    $f = $edit;
    $old = fn (string $k, $d = '') => old($k, $f ? (is_array($f->$k ?? null) ? implode("\n", $f->$k) : ($f->$k ?? $d)) : $d);
    $typeLabel = fn ($t) => __("admin.fields.types.$t");
@endphp

@section('content')
    <h1>{{ __('admin.fields.title') }}</h1>
    <p class="muted" style="margin-bottom:14px">{{ __('admin.fields.description') }}</p>

    <div class="inline" style="margin-bottom:16px" role="tablist" aria-label="{{ __('admin.fields.entity') }}">
        @foreach ($entities as $key => $e)
            <a class="btn {{ $key === $entity ? 'btn-primary' : '' }}" href="{{ route('admin.fields', ['entity' => $key]) }}" role="tab" aria-selected="{{ $key === $entity ? 'true' : 'false' }}">{{ __($e['label']) }}</a>
        @endforeach
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="detail-grid" style="grid-template-columns:repeat(auto-fill,minmax(420px,1fr))">
        <section class="card pad">
            <h2>{{ __($entities[$entity]['label']) }}</h2>
            @if ($active->isEmpty())
                <p class="muted">{{ __('admin.fields.none') }}</p>
            @else
                <table class="data">
                    <thead><tr><th>{{ __('admin.fields.label') }}</th><th>{{ __('admin.fields.type') }}</th><th>{{ __('admin.fields.sensitivity') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($active as $i => $x)
                        <tr>
                            <td>
                                <strong>{{ $x->label }}</strong>@if ($x->required) *@endif
                                <div class="small muted"><code>{{ $x->key }}</code>@if ($x->section) · {{ $x->section }}@endif · {{ trans_choice('admin.fields.values', $counts[$x->id] ?? 0, ['n' => $counts[$x->id] ?? 0]) }}</div>
                            </td>
                            <td>{{ $typeLabel($x->type) }}</td>
                            <td>{{ __("admin.fields.sensitivities.{$x->sensitivity}") }}</td>
                            <td style="white-space:nowrap;text-align:right">
                                <form method="post" action="{{ route('admin.fields.move', $x->id) }}" style="display:inline">@csrf
                                    <button class="x-btn" name="direction" value="up" aria-label="{{ __('admin.fields.up') }}" @disabled($i === 0)>↑</button>
                                    <button class="x-btn" name="direction" value="down" aria-label="{{ __('admin.fields.down') }}" @disabled($i === $active->count() - 1)>↓</button>
                                </form>
                                <a class="btn" style="height:30px;padding:0 10px" href="{{ route('admin.fields', ['entity' => $entity, 'edit' => $x->id]) }}">{{ __('admin.fields.edit') }}</a>
                                <form method="post" action="{{ route('admin.fields.archive', $x->id) }}" style="display:inline">@csrf @method('put')
                                    <input type="hidden" name="archive" value="1">
                                    <button class="btn-link" type="submit">{{ __('admin.fields.archive') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @endif

            @if ($archived->isNotEmpty())
                <details style="margin-top:14px">
                    <summary class="muted" style="cursor:pointer">{{ __('admin.fields.archivedFields') }} ({{ $archived->count() }})</summary>
                    <ul class="list-plain">
                        @foreach ($archived as $x)
                            <li>
                                <span class="grow">{{ $x->label }} <code class="small muted">{{ $x->key }}</code> · {{ trans_choice('admin.fields.values', $counts[$x->id] ?? 0, ['n' => $counts[$x->id] ?? 0]) }}</span>
                                <form method="post" action="{{ route('admin.fields.archive', $x->id) }}">@csrf @method('put')
                                    <input type="hidden" name="archive" value="0"><button class="btn-link" type="submit">{{ __('admin.fields.reactivate') }}</button>
                                </form>
                                @if (($counts[$x->id] ?? 0) === 0)
                                    <form method="post" action="{{ route('admin.fields.destroy', $x->id) }}" onsubmit="return confirm(@js(__('admin.fields.deleteQuestion', ['label' => $x->label])))">@csrf @method('delete')
                                        <button class="btn-link" type="submit" style="color:var(--danger)">{{ __('admin.fields.delete') }}</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>

        <section class="card pad" id="field-form">
            <h2>{{ $f ? __('admin.fields.edit').': '.$f->label : __('admin.fields.new') }}</h2>
            <form method="post" action="{{ route('admin.fields.save') }}">
                @csrf
                <input type="hidden" name="entity" value="{{ $entity }}">
                @if ($f)<input type="hidden" name="id" value="{{ $f->id }}">@endif
                <div class="form-grid">
                    <label class="field">{{ __('admin.fields.label') }}
                        <input type="text" name="label" value="{{ $old('label') }}" required maxlength="80">
                    </label>
                    <label class="field">{{ __('admin.fields.key') }}
                        <input type="text" name="key" value="{{ $old('key') }}" @if ($f) disabled @endif pattern="[a-z][a-z0-9_]{0,39}" maxlength="40">
                        <span class="hint">{{ __('admin.fields.keyHint') }}</span>
                    </label>
                    <label class="field">{{ __('admin.fields.type') }}
                        <select name="type" id="field-type">
                            @foreach (\App\Support\CustomFields\FieldValue::TYPES as $t)
                                @php $allowed = ! $f || $t === $f->type || in_array($t, \App\Support\CustomFields\FieldValue::TYPE_CHANGES[$f->type] ?? [], true); @endphp
                                @if ($allowed)<option value="{{ $t }}" @selected($old('type', 'text') === $t)>{{ $typeLabel($t) }}</option>@endif
                            @endforeach
                        </select>
                        @if ($f)<span class="hint">{{ __('admin.fields.typeChange') }}</span>@endif
                    </label>
                    <label class="field">{{ __('admin.fields.sensitivity') }}
                        <select name="sensitivity">
                            @foreach (\App\Support\CustomFields\FieldValue::SENSITIVITY as $s)
                                <option value="{{ $s }}" @selected($old('sensitivity', 'internal') === $s)>{{ __("admin.fields.sensitivities.$s") }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field wide" id="field-options">{{ __('admin.fields.options') }}
                        <textarea name="options" rows="4">{{ $old('options') }}</textarea>
                        <span class="hint">{{ __('admin.fields.optionsHint') }}</span>
                    </label>
                    <label class="field">{{ __('admin.fields.section') }}
                        <input type="text" name="section" value="{{ $old('section') }}" maxlength="60">
                        <span class="hint">{{ __('admin.fields.sectionHint') }}</span>
                    </label>
                    <label class="field">{{ __('admin.fields.helpText') }}
                        <input type="text" name="help_text" value="{{ $old('help_text') }}" maxlength="200">
                    </label>
                </div>
                <label class="check"><input type="checkbox" name="required" value="1" @checked($old('required', false))> <span>{{ __('admin.fields.required') }}</span></label>
                <label class="check"><input type="checkbox" name="filterable" value="1" @checked($old('filterable', true))> <span>{{ __('admin.fields.filterable') }}</span></label>
                <label class="check"><input type="checkbox" name="in_list" value="1" @checked($old('in_list', false))> <span>{{ __('admin.fields.inList') }}</span></label>
                <div class="actions">
                    <button class="btn btn-primary" type="submit">{{ __('admin.fields.save') }}</button>
                    @if ($f)<a class="btn" href="{{ route('admin.fields', ['entity' => $entity]) }}">{{ __('people.cancel') }}</a>@endif
                </div>
            </form>
        </section>
    </div>

    <script>
        // Auswahlwerte nur bei Auswahl/Mehrfachauswahl
        (() => {
            const t = document.getElementById('field-type'), o = document.getElementById('field-options');
            const sync = () => { o.hidden = !['select', 'multiselect'].includes(t.value); };
            t.addEventListener('change', sync); sync();
        })();
    </script>
@endsection
