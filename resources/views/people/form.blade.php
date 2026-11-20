@extends('layouts.app')

@php
    /** @var \App\Modules\People\Models\Person|null $person */
    $p = $person;
    $v = fn (string $field, $default = '') => old($field, $p?->{$field} ?? $default);
    $birth = old('birth_date', $p?->birth_date?->format('Y-m-d'));
    $lock = '<span class="lock" title="'.e(__('people.sensitiveHint')).'" aria-label="'.e(__('people.sensitiveHint')).'">🔒</span>';
@endphp

@section('title', $p ? "{$p->first_name} {$p->last_name}" : __('people.new'))

@section('content')
    <a class="back" href="{{ $p ? route('people.show', $p->id) : route('people.index') }}">← {{ $p ? "{$p->first_name} {$p->last_name}" : __('people.back') }}</a>
    <h1 style="margin-bottom:16px">{{ $p ? "{$p->first_name} {$p->last_name}" : __('people.new') }}</h1>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">
            @foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
    @endif

    <form method="post" action="{{ $p ? route('people.update', $p->id) : route('people.store') }}" class="stack">
        @csrf
        @if ($p) @method('put') @endif

        <section class="card pad">
            <h2>{{ __('people.basicData') }}</h2>
            <div class="form-grid">
                <label class="field">{{ __('people.fields.salutation') }}
                    <input type="text" name="salutation" value="{{ $v('salutation') }}" list="salutations" maxlength="30">
                    <datalist id="salutations"><option value="Frau"><option value="Herr"></datalist>
                </label>
                <label class="field">{{ __('people.fields.firstName') }}
                    <input type="text" name="first_name" value="{{ $v('first_name') }}" required maxlength="80">
                </label>
                <label class="field">{{ __('people.fields.lastName') }}
                    <input type="text" name="last_name" value="{{ $v('last_name') }}" required maxlength="80">
                </label>

                <label class="field">{{ __('people.fields.status') }}
                    <select name="status">
                        @foreach (['prospect', 'friend', 'member', 'former'] as $s)
                            <option value="{{ $s }}" @selected($v('status', 'prospect') === $s)>{{ __("people.status.$s") }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">{{ __('people.fields.gender') }}
                    <select name="gender">
                        <option value="">{{ __('people.unknown') }}</option>
                        @foreach (\App\Modules\People\PeopleLists::GENDERS as $g)
                            <option value="{{ $g }}" @selected($v('gender') === $g)>{{ __("people.gender.$g") }}</option>
                        @endforeach
                    </select>
                </label>
                @if ($sensitive)
                    <label class="field">{{ __('people.fields.birthDate') }} {!! $lock !!}
                        <input type="date" name="birth_date" value="{{ $birth }}" max="{{ now()->toDateString() }}">
                    </label>
                @endif

                <label class="field">{{ __('people.fields.maritalStatus') }}
                    <select name="marital_status">
                        <option value="">{{ __('people.unknown') }}</option>
                        @foreach (\App\Modules\People\PeopleLists::MARITAL as $m)
                            <option value="{{ $m }}" @selected($v('marital_status') === $m)>{{ __("people.maritalStatus.$m") }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">{{ __('people.fields.letterSalutation') }}
                    <input type="text" name="letter_salutation" value="{{ $v('letter_salutation') }}" list="letterSalutations" maxlength="60" title="{{ __('people.letterSalutationHint') }}">
                    <datalist id="letterSalutations">
                        @foreach (['Liebe', 'Lieber', 'Sehr geehrte Frau', 'Sehr geehrter Herr'] as $o)<option value="{{ $o }}">@endforeach
                    </datalist>
                </label>
                <label class="field">{{ __('people.fields.mailingPreference') }}
                    <select name="mailing_preference">
                        <option value="">–</option>
                        @foreach (\App\Modules\People\PeopleLists::MAILING as $m)
                            <option value="{{ $m }}" @selected($v('mailing_preference') === $m)>{{ __("people.mailingPreference.$m") }}</option>
                        @endforeach
                    </select>
                </label>

                <label class="field">{{ __('people.fields.household') }}
                    @php $hh = old('household', $p?->household_id ?? ''); @endphp
                    <select name="household" id="household">
                        <option value="">{{ __('people.householdNone') }}</option>
                        <option value="new" @selected($hh === 'new')>{{ __('people.householdNew') }}</option>
                        @foreach ($households as $h)
                            <option value="{{ $h->id }}" @selected($hh === $h->id)>{{ $h->name }} ({{ $h->members }})</option>
                        @endforeach
                    </select>
                    <span class="hint">{{ __('people.householdHint') }}</span>
                </label>
                <label class="field" id="household-name" @if ($hh !== 'new') hidden @endif>{{ __('people.fields.householdName') }}
                    <input type="text" name="household_name" value="{{ old('household_name') }}" maxlength="120" placeholder="Familie {{ $v('last_name') ?: '…' }}">
                </label>
                <label class="field">{{ __('people.fields.householdRole') }}
                    <select name="household_role">
                        <option value="">–</option>
                        @foreach (\App\Modules\People\PeopleLists::ROLES as $r)
                            <option value="{{ $r }}" @selected($v('household_role') === $r)>{{ __("people.householdRole.$r") }}</option>
                        @endforeach
                    </select>
                </label>

                @if ($sensitive)
                    <label class="field wide">{{ __('people.fields.notes') }} {!! $lock !!}
                        <textarea name="notes" rows="4" maxlength="5000">{{ $v('notes') }}</textarea>
                    </label>
                @endif
            </div>
        </section>

        <x-custom-field-inputs entity="people.person" :record="$p?->id" :sensitive="$sensitive" :default-title="__('people.moreDetails')" />

        <div class="actions">
            <button class="btn btn-primary" type="submit">{{ __('people.save') }}</button>
            <a class="btn" href="{{ $p ? route('people.show', $p->id) : route('people.index') }}">{{ __('people.cancel') }}</a>
        </div>
    </form>

    <script>
        // Feld „Name des neuen Haushalts“ nur bei „Neuer Haushalt …“
        document.getElementById('household').addEventListener('change', (e) => {
            document.getElementById('household-name').hidden = e.target.value !== 'new';
        });
    </script>
@endsection
