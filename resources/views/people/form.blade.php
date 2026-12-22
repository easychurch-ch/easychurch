@extends('layouts.app')

@php
    use App\Support\Icon;
    /** @var \App\Modules\People\Models\Person|null $person */
    $p = $person;
    $fr = fn ($f) => \App\Support\FieldAccess::read('people.person', $f);
    $fw = fn ($f) => \App\Support\FieldAccess::write('people.person', $f);
    $v = fn (string $field, $default = '') => old($field, $p?->{$field} ?? $default);
    $birth = old('birth_date', $p?->birth_date?->format('Y-m-d'));
    $lock = '<span class="lock" title="'.e(__('people.sensitiveHint')).'" aria-label="'.e(__('people.sensitiveHint')).'">🔒</span>';
    $name = $p ? trim("{$p->first_name} {$p->last_name}") : '';
    $avatar = $p ? \App\Support\Avatar::url(\App\Support\Avatar::personUser($p->id)) : null;
    $hh = old('household', $p?->household_id ?? '');
    $statusJson = json_encode(collect(['prospect', 'friend', 'member', 'former', 'contact'])->mapWithKeys(fn ($s) => [$s => __("people.status.$s")])->all(), JSON_UNESCAPED_UNICODE);
    $newJson = json_encode(__('people.new'), JSON_UNESCAPED_UNICODE);
@endphp

@section('title', $p ? $name : __('people.new'))

@section('content')
    <a class="back" href="{{ $p ? route('people.show', $p->id) : route('people.index') }}">← {{ $p ? $name : __('people.back') }}</a>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">
            @foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
    @endif

    <form method="post" action="{{ $p ? route('people.update', $p->id) : route('people.store') }}" class="pf" id="person-form" novalidate>
        @csrf
        @if ($p) @method('put') @endif

        <div class="pf-main stack">
            <header class="pf-hero">
                <span class="pf-avatar" aria-hidden="true"><span id="pf-avatar">{{ $p ? mb_strtoupper(mb_substr($p->first_name, 0, 1).mb_substr($p->last_name, 0, 1)) : '＋' }}</span>@if ($avatar)<img src="{{ $avatar }}" alt="" onerror="this.remove()">@endif</span>
                <div>
                    <h1 id="pf-title">{{ $p ? $name : __('people.new') }}</h1>
                    <p class="muted">{{ $p ? 'Angaben ändern – gespeichert wird erst mit «'.__('people.save').'».' : 'Nur Vor- und Nachname sind nötig. Den Rest kannst du jederzeit ergänzen.' }}</p>
                </div>
            </header>

            <section class="card pf-section">
                <h2><span class="pf-ic">{!! Icon::svg('user', 16) !!}</span>{{ __('people.basicData') }}</h2>
                <div class="pf-grid">
                    <label class="field pf-2">{{ __('people.fields.firstName') }} *
                        <input type="text" name="first_name" id="first_name" value="{{ $v('first_name') }}" required maxlength="80" autocomplete="off" @if (! $p) autofocus @endif>
                    </label>
                    <label class="field pf-2">{{ __('people.fields.lastName') }} *
                        <input type="text" name="last_name" id="last_name" value="{{ $v('last_name') }}" required maxlength="80" autocomplete="off">
                    </label>
                    @if ($fr('salutation'))
                    <label class="field pf-1">{{ __('people.fields.salutation') }}
                        <input type="text" name="salutation" @disabled(! $fw('salutation')) value="{{ $v('salutation') }}" list="salutations" maxlength="30" placeholder="Frau / Herr">
                        <datalist id="salutations"><option value="Frau"><option value="Herr"></datalist>
                    </label>
                    @endif
                    @if ($fr('gender'))
                    <label class="field pf-1">{{ __('people.fields.gender') }}
                        <select name="gender" @disabled(! $fw('gender'))>
                            <option value="">{{ __('people.unknown') }}</option>
                            @foreach (\App\Modules\People\PeopleLists::GENDERS as $g)
                                <option value="{{ $g }}" @selected($v('gender') === $g)>{{ __("people.gender.$g") }}</option>
                            @endforeach
                        </select>
                    </label>
                    @endif
                    @if ($fr('birth_date'))
                        <label class="field pf-2">{{ __('people.fields.birthDate') }} {!! $lock !!}
                            <input type="date" name="birth_date" @disabled(! $fw('birth_date')) value="{{ $birth }}" max="{{ now()->toDateString() }}">
                        </label>
                    @endif
                    <div class="field pf-4">
                        <span class="pf-label">{{ __('people.fields.status') }}</span>
                        <div class="pf-chips" role="radiogroup">
                            @foreach (['prospect', 'friend', 'member', 'former', 'contact'] as $s)
                                <label class="pf-chip"><input type="radio" name="status" value="{{ $s }}" @checked($v('status', 'prospect') === $s)><span>{{ __("people.status.$s") }}</span></label>
                            @endforeach
                        </div>
                    </div>
                </div>
            </section>

            <section class="card pf-section">
                <h2><span class="pf-ic">{!! Icon::svg('mail', 16) !!}</span>Anrede & Post</h2>
                <div class="pf-grid">
                    @if ($fr('letter_salutation'))
                    <label class="field pf-2">{{ __('people.fields.letterSalutation') }}
                        <input type="text" name="letter_salutation" @disabled(! $fw('letter_salutation')) value="{{ $v('letter_salutation') }}" list="letterSalutations" maxlength="60">
                        <span class="hint">{{ __('people.letterSalutationHint') }}</span>
                        <datalist id="letterSalutations">
                            @foreach (['Liebe', 'Lieber', 'Sehr geehrte Frau', 'Sehr geehrter Herr'] as $o)<option value="{{ $o }}">@endforeach
                        </datalist>
                    </label>
                    @endif
                    @if ($fr('mailing_preference'))
                    <label class="field pf-2">{{ __('people.fields.mailingPreference') }}
                        <select name="mailing_preference" @disabled(! $fw('mailing_preference'))>
                            <option value="">–</option>
                            @foreach (\App\Modules\People\PeopleLists::MAILING as $m)
                                <option value="{{ $m }}" @selected($v('mailing_preference') === $m)>{{ __("people.mailingPreference.$m") }}</option>
                            @endforeach
                        </select>
                    </label>
                    @endif
                    @if ($fr('marital_status'))
                    <label class="field pf-2">{{ __('people.fields.maritalStatus') }}
                        <select name="marital_status" @disabled(! $fw('marital_status'))>
                            <option value="">{{ __('people.unknown') }}</option>
                            @foreach (\App\Modules\People\PeopleLists::MARITAL as $m)
                                <option value="{{ $m }}" @selected($v('marital_status') === $m)>{{ __("people.maritalStatus.$m") }}</option>
                            @endforeach
                        </select>
                    </label>
                    @endif
                </div>
            </section>

            <section class="card pf-section">
                <h2><span class="pf-ic">{!! Icon::svg('user', 16) !!}</span>Mitgliedschaft & Lebensdaten</h2>
                <div class="pf-grid">
                    @if ($fr('joined_on'))
                    <label class="field pf-2">{{ __('people.fields.joinedOn') }}
                        <input type="date" name="joined_on" @disabled(! $fw('joined_on')) value="{{ old('joined_on', $p?->joined_on?->format('Y-m-d')) }}">
                    </label>
                    @endif
                    @if ($fr('left_on'))
                    <label class="field pf-2">{{ __('people.fields.leftOn') }}
                        <input type="date" name="left_on" @disabled(! $fw('left_on')) value="{{ old('left_on', $p?->left_on?->format('Y-m-d')) }}">
                    </label>
                    @endif
                    @if ($fr('baptized_on'))
                    <label class="field pf-2">{{ __('people.fields.baptizedOn') }}
                        <input type="date" name="baptized_on" @disabled(! $fw('baptized_on')) value="{{ old('baptized_on', $p?->baptized_on?->format('Y-m-d')) }}">
                    </label>
                    @endif
                    @if ($fr('died_on'))
                    <label class="field pf-2">{{ __('people.fields.diedOn') }}
                        <input type="date" name="died_on" @disabled(! $fw('died_on')) value="{{ old('died_on', $p?->died_on?->format('Y-m-d')) }}">
                    </label>
                    @endif
                    @if ($fr('company'))
                    <label class="field pf-2">{{ __('people.fields.company') }}
                        <input type="text" name="company" @disabled(! $fw('company')) value="{{ $v('company') }}" maxlength="120">
                    </label>
                    @endif
                    @if ($fr('department'))
                    <label class="field pf-2">{{ __('people.fields.department') }}
                        <input type="text" name="department" @disabled(! $fw('department')) value="{{ $v('department') }}" maxlength="120">
                    </label>
                    @endif
                    @if ($fr('key_codes'))
                        <label class="field pf-4">{{ __('people.fields.keyCodes') }} {!! $lock !!}
                            <input type="text" name="key_codes" @disabled(! $fw('key_codes')) value="{{ $v('key_codes') }}" maxlength="255" autocomplete="off">
                        </label>
                    @endif
                </div>
            </section>

            <section class="card pf-section">
                <h2><span class="pf-ic">{!! Icon::svg('mail', 16) !!}</span>Versand</h2>
                <div class="pf-grid">
                    @if ($fr('monthly_mailing'))
                    <div class="field pf-2">
                        <label class="pf-chip"><input type="checkbox" name="monthly_mailing" value="1" @disabled(! $fw('monthly_mailing')) @checked(old('monthly_mailing', $p?->monthly_mailing))><span>{{ __('people.fields.monthlyMailing') }}</span></label>
                    </div>
                    @endif
                    @if ($fr('mailing_items'))
                    <label class="field pf-2">{{ __('people.fields.mailingItems') }}
                        <input type="text" name="mailing_items" @disabled(! $fw('mailing_items')) value="{{ $v('mailing_items') }}" maxlength="255" placeholder="z. B. Dienstplan">
                    </label>
                    @endif
                    @if ($fr('export_address'))
                    <label class="field pf-2">{{ __('people.fields.exportAddress') }}
                        <select name="export_address" @disabled(! $fw('export_address'))>
                            <option value="">–</option>
                            @foreach (\App\Modules\People\PeopleLists::EXPORT_ADDRESS as $m)
                                <option value="{{ $m }}" @selected($v('export_address') === $m)>{{ __("people.exportAddress.$m") }}</option>
                            @endforeach
                        </select>
                    </label>
                    @endif
                </div>
            </section>

            <section class="card pf-section">
                <h2><span class="pf-ic">{!! Icon::svg('home', 16) !!}</span>{{ __('people.fields.household') }}</h2>
                <div class="pf-grid">
                    <label class="field pf-2">{{ __('people.fields.household') }}
                        <select name="household" id="household">
                            <option value="">{{ __('people.householdNone') }}</option>
                            <option value="new" @selected($hh === 'new')>{{ __('people.householdNew') }}</option>
                            @foreach ($households as $h)
                                <option value="{{ $h->id }}" @selected($hh === $h->id)>{{ $h->name }} ({{ $h->members }})</option>
                            @endforeach
                        </select>
                        <span class="hint">{{ __('people.householdHint') }}</span>
                    </label>
                    @if ($fr('household_role'))
                    <label class="field pf-2">{{ __('people.fields.householdRole') }}
                        <select name="household_role" @disabled(! $fw('household_role'))>
                            <option value="">–</option>
                            @foreach (\App\Modules\People\PeopleLists::ROLES as $r)
                                <option value="{{ $r }}" @selected($v('household_role') === $r)>{{ __("people.householdRole.$r") }}</option>
                            @endforeach
                        </select>
                    </label>
                    @endif
                    <label class="field pf-4" id="household-name" @if ($hh !== 'new') hidden @endif>{{ __('people.fields.householdName') }}
                        <input type="text" name="household_name" value="{{ old('household_name') }}" maxlength="120" placeholder="Familie {{ $v('last_name') ?: '…' }}">
                    </label>
                </div>
            </section>

            @if ($fr('notes'))
                <section class="card pf-section">
                    <h2><span class="pf-ic">{!! Icon::svg('lock', 16) !!}</span>{{ __('people.fields.notes') }} {!! $lock !!}</h2>
                    <label class="field">
                        <textarea name="notes" @disabled(! $fw('notes')) rows="4" maxlength="5000" placeholder="Nur für Berechtigte sichtbar">{{ $v('notes') }}</textarea>
                    </label>
                </section>
            @endif

            <x-custom-field-inputs entity="people.person" :record="$p?->id" :sensitive="$sensitive" :default-title="__('people.moreDetails')" />
        </div>

        <aside class="pf-side">
            <div class="card pad pf-summary">
                <span class="pf-avatar pf-avatar-lg" aria-hidden="true"><span id="pf-avatar2">{{ $p ? mb_strtoupper(mb_substr($p->first_name, 0, 1).mb_substr($p->last_name, 0, 1)) : '＋' }}</span>@if ($avatar)<img src="{{ $avatar }}" alt="" onerror="this.remove()">@endif</span>
                <strong id="pf-name">{{ $p ? $name : 'Neue Person' }}</strong>
                <span class="muted" id="pf-status">{{ __('people.status.'.$v('status', 'prospect')) }}</span>
                <div class="pf-actions">
                    <button class="btn btn-primary" type="submit">{{ __('people.save') }}</button>
                    <a class="btn" href="{{ $p ? route('people.show', $p->id) : route('people.index') }}">{{ __('people.cancel') }}</a>
                </div>
                <small class="muted">Tipp: <kbd>Ctrl</kbd> + <kbd>Enter</kbd> speichert.</small>
            </div>
        </aside>
    </form>

    <script>
        (() => {
            const form = document.getElementById('person-form');
            const f = form.elements.first_name, l = form.elements.last_name;
            const statuses = {!! $statusJson !!};
            const upd = () => {
                const name = (f.value + ' ' + l.value).trim();
                const ini = ((f.value[0] || '') + (l.value[0] || '')).toUpperCase() || '＋';
                for (const id of ['pf-avatar', 'pf-avatar2']) document.getElementById(id).textContent = ini;
                document.getElementById('pf-name').textContent = name || 'Neue Person';
                document.getElementById('pf-title').textContent = name || {!! $newJson !!};
                const s = form.querySelector('[name=status]:checked'); if (s) document.getElementById('pf-status').textContent = statuses[s.value];
            };
            form.addEventListener('input', upd); form.addEventListener('change', upd);
            // Feld «Name des neuen Haushalts» nur bei «Neuer Haushalt …»; Vorschlag aus dem Nachnamen
            const hh = document.getElementById('household'), hn = document.getElementById('household-name');
            hh.addEventListener('change', () => { hn.hidden = hh.value !== 'new'; });
            l.addEventListener('input', () => { const i = hn.querySelector('input'); if (!i.value) i.placeholder = 'Familie ' + (l.value || '…'); });
            form.addEventListener('keydown', (e) => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) form.requestSubmit(); });
            // Beim Absenden fehlende Pflichtfelder freundlich markieren
            form.addEventListener('submit', (e) => {
                const bad = [f, l].filter((i) => !i.value.trim());
                bad.forEach((i) => i.classList.add('invalid'));
                if (bad.length) { e.preventDefault(); bad[0].focus(); }
            });
        })();
    </script>
@endsection
