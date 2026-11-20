{{--
    Eingabefelder der Zusatzfelder einer Entität (wie CustomFieldInputs). Felder heissen cf[<key>];
    cf[__fields][] sagt der Aktion, welche Felder im Formular standen (nur diese werden geändert).
    Props: entity, record (ID oder null), sensitive (darf sensible sehen)
--}}
@props(['entity', 'record' => null, 'sensitive' => false, 'defaultTitle' => null])

@php
    use App\Support\CustomFields\CustomFields;
    $fields = CustomFields::visible($entity, $sensitive);
    $raw = $record ? CustomFields::raw($record, $fields->pluck('id')->all()) : [];
    $sections = $fields->groupBy(fn ($f) => $f->section ?: ($defaultTitle ?? __('customFields.more')));
    $val = fn ($f) => old("cf.{$f->key}", $raw[$f->id] ?? null);
@endphp

@foreach ($sections as $title => $items)
    <section class="card pad">
        <h2>{{ $title }}</h2>
        <div class="form-grid">
            @foreach ($items as $f)
                @php $v = $val($f); $name = "cf[{$f->key}]"; $id = "cf-{$f->key}"; @endphp
                <input type="hidden" name="cf[__fields][]" value="{{ $f->key }}">
                <div class="field {{ in_array($f->type, ['longtext', 'multiselect'], true) ? 'wide' : '' }}">
                    <label for="{{ $id }}" style="font-weight:600">{{ $f->label }}@if ($f->required) *@endif
                        @if ($f->sensitivity === 'sensitive')<span class="lock" title="{{ __('customFields.sensitive') }}">🔒</span>@endif
                    </label>
                    @switch($f->type)
                        @case('longtext')
                            <textarea id="{{ $id }}" name="{{ $name }}" rows="3" class="input" maxlength="5000">{{ $v }}</textarea>
                            @break
                        @case('select')
                            <select id="{{ $id }}" name="{{ $name }}" class="input">
                                <option value="">{{ __('customFields.noSelection') }}</option>
                                @foreach (array_unique(array_merge($f->options, $v && ! in_array($v, $f->options, true) ? [$v] : [])) as $o)
                                    <option value="{{ $o }}" @selected($v === $o)>{{ $o }}</option>
                                @endforeach
                            </select>
                            @break
                        @case('multiselect')
                            @php $chosen = is_array($v) ? $v : (array) (json_decode((string) $v, true) ?? []); @endphp
                            <div class="lv-options" style="flex-direction:row;flex-wrap:wrap;gap:4px 14px;margin-top:4px">
                                @foreach (array_unique(array_merge($f->options, $chosen)) as $o)
                                    <label><input type="checkbox" name="{{ $name }}[]" value="{{ $o }}" @checked(in_array($o, $chosen, true))> {{ $o }}</label>
                                @endforeach
                            </div>
                            @break
                        @case('boolean')
                            <label style="display:block;margin-top:8px"><input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @checked($v === '1' || $v === 'on')> {{ __('customFields.yes') }}</label>
                            @break
                        @default
                            <input id="{{ $id }}" name="{{ $name }}" value="{{ $v }}" class="input" style="width:100%;margin-top:4px"
                                   type="{{ ['number' => 'text', 'date' => 'date', 'email' => 'email', 'phone' => 'tel', 'url' => 'url'][$f->type] ?? 'text' }}"
                                   @if ($f->type === 'number') inputmode="decimal" @endif @if ($f->required) required @endif>
                    @endswitch
                    @if ($f->help_text)<div class="hint">{{ $f->help_text }}</div>@endif
                    @error("cf.{$f->key}")<div class="error-text">{{ $message }}</div>@enderror
                </div>
            @endforeach
        </div>
    </section>
@endforeach
