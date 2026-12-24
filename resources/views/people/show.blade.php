@extends('layouts.app')

@php
    /** @var \App\Modules\People\Models\Person $person */
    $p = $person;
    $fr = fn ($f) => \App\Support\FieldAccess::read('people.person', $f);
    $lock = '<span class="lock" title="'.e(__('people.sensitiveHint')).'" aria-label="'.e(__('people.sensitiveHint')).'">🔒</span>';
    $icons = ['email' => '✉', 'mobile' => '📱', 'phone' => '☎', 'fax' => '📠', 'web' => '🌐', 'other' => '•'];
    $href = function ($k) {
        return match ($k->type) {
            'email' => 'mailto:'.$k->value,
            'mobile', 'phone' => 'tel:'.preg_replace('/[^+0-9]/', '', $k->value),
            'web' => preg_match('#^https?://#', $k->value) ? $k->value : 'https://'.$k->value,
            default => null,
        };
    };
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d.m.Y') : '';
    $addr = fn ($a) => trim(implode(', ', array_filter([$a->street, trim(($a->postal_code ?? '').' '.($a->city ?? ''))])));
@endphp

@section('title', "{$p->first_name} {$p->last_name}")

@section('content')
    <a class="back" href="{{ route('people.index') }}">← {{ __('people.back') }}</a>

    <div class="page-head">
        <div class="av-line">{{ \App\Support\Avatar::forPerson($p->id, $p->first_name.' '.$p->last_name, 64) }}<div>
            <h1>@if ($p->salutation)<span class="muted">{{ $p->salutation }}</span> @endif{{ $p->first_name }} {{ $p->last_name }}</h1>
            <span class="sbadge {{ $p->status }}">{{ __("people.status.{$p->status}") }}</span>
        </div></div>
        @if ($editable)
            <div class="inline">
                <a class="btn" href="{{ route('people.edit', $p->id) }}">✎ {{ __('people.edit') }}</a>
                <form method="post" action="{{ route('people.destroy', $p->id) }}" data-confirm="{{ __('people.deleteQuestion') }}">
                    @csrf @method('delete')
                    <button class="btn" type="submit" style="color:var(--danger)">🗑 {{ __('people.delete') }}</button>
                </form>
            </div>
        @endif
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="detail-grid">
        {{-- Stammdaten --}}
        <section class="card pad">
            <h2>{{ __('people.basicData') }}</h2>
            <div class="rows">
                @if ($fr('gender'))<div><span>{{ __('people.fields.gender') }}</span><span>{{ $p->gender ? __("people.gender.{$p->gender}") : __('people.unknown') }}</span></div>@endif
                @if ($fr('birth_date'))<div><span>{{ __('people.fields.birthDate') }} {!! $lock !!}</span>
                    <span>
                        @if ($p->birth_date){{ $p->birth_date->format('d.m.Y') }} · {{ __('people.age', ['n' => $p->birth_date->age]) }}
                        @else{{ __('people.unknown') }}@endif
                    </span>
                </div>@endif
                @if ($fr('marital_status') && $p->marital_status)<div><span>{{ __('people.fields.maritalStatus') }}</span><span>{{ __("people.maritalStatus.{$p->marital_status}") }}</span></div>@endif
                @if ($fr('letter_salutation') && $p->letter_salutation)<div><span>{{ __('people.fields.letterSalutation') }}</span><span>{{ $p->letter_salutation }}</span></div>@endif
                @if ($fr('mailing_preference') && $p->mailing_preference)<div><span>{{ __('people.fields.mailingPreference') }}</span><span>{{ __("people.mailingPreference.{$p->mailing_preference}") }}</span></div>@endif
                @if ($fr('joined_on') && $p->joined_on)<div><span>{{ __('people.fields.joinedOn') }}</span><span>{{ $p->joined_on->format('d.m.Y') }}</span></div>@endif
                @if ($fr('left_on') && $p->left_on)<div><span>{{ __('people.fields.leftOn') }}</span><span>{{ $p->left_on->format('d.m.Y') }}</span></div>@endif
                @if ($fr('baptized_on') && $p->baptized_on)<div><span>{{ __('people.fields.baptizedOn') }}</span><span>{{ $p->baptized_on->format('d.m.Y') }}</span></div>@endif
                @if ($fr('died_on') && $p->died_on)<div><span>{{ __('people.fields.diedOn') }}</span><span>{{ $p->died_on->format('d.m.Y') }}</span></div>@endif
                @if ($fr('company') && $p->company)<div><span>{{ __('people.fields.company') }}</span><span>{{ $p->company }}</span></div>@endif
                @if ($fr('department') && $p->department)<div><span>{{ __('people.fields.department') }}</span><span>{{ $p->department }}</span></div>@endif
                @if ($fr('monthly_mailing') && $p->monthly_mailing)<div><span>{{ __('people.fields.monthlyMailing') }}</span><span>Ja</span></div>@endif
                @if ($fr('mailing_items') && $p->mailing_items)<div><span>{{ __('people.fields.mailingItems') }}</span><span>{{ $p->mailing_items }}</span></div>@endif
                @if ($fr('export_address') && $p->export_address)<div><span>{{ __('people.fields.exportAddress') }}</span><span>{{ __("people.exportAddress.{$p->export_address}") }}</span></div>@endif
                @if ($household && $p->household_role)<div><span>{{ __('people.fields.householdRole') }}</span><span>{{ __("people.householdRole.{$p->household_role}") }}</span></div>@endif
            </div>
            <x-custom-field-values entity="people.person" :record="$p->id" :sensitive="$sensitive" />
            <div class="rows">
                <div><span>{{ __('people.fields.recorded') }}</span><span>{{ $p->created_at?->format('d.m.Y') }}</span></div>
                <div><span>{{ __('people.fields.updated') }}</span><span>{{ $p->updated_at?->format('d.m.Y') }}</span></div>
            </div>
            @if ($fr('notes') && $p->notes)
                <div style="border-top:1px solid var(--border);margin-top:8px;padding-top:8px">
                    <div class="muted">{{ __('people.fields.notes') }} {!! $lock !!}</div>
                    <p style="white-space:pre-wrap;margin:4px 0 0">{{ $p->notes }}</p>
                </div>
            @endif
        </section>

        {{-- Kontakte --}}
        <section class="card pad">
            <h2>{{ __('people.contacts') }}</h2>
            @if ($contacts->isEmpty())<p class="muted">{{ __('people.noContacts') }}</p>@endif
            <ul class="list-plain">
                @foreach ($contacts as $k)
                    <li>
                        <span aria-label="{{ __("people.contactType.{$k->type}") }}" title="{{ __("people.contactType.{$k->type}") }}">{{ $icons[$k->type] ?? '•' }}</span>
                        <span class="grow">
                            @if ($h = $href($k))<a href="{{ $h }}">{{ $k->value }}</a>@else{{ $k->value }}@endif
                            @if ($k->label)<span class="muted"> · {{ $k->label }}</span>@endif
                        </span>
                        @if ($k->preferred)<span class="text-warning" title="{{ __('people.preferred') }}" aria-label="{{ __('people.preferred') }}">★</span>@endif
                        @if ($k->sensitivity === 'sensitive'){!! $lock !!}@endif
                        @if (in_array($k->type, ['email', 'mobile', 'phone'], true))
                            <x-row-menu :items="[['label' => ['email' => 'E-Mail-Adresse kopieren', 'mobile' => 'Handynummer kopieren', 'phone' => 'Telefonnummer kopieren'][$k->type], 'value' => $k->value]]" />
                        @endif
                        @if ($contactEditable ?? $editable)
                            <form method="post" action="{{ route('people.contacts.destroy', [$p->id, $k->id]) }}">
                                @csrf @method('delete')
                                <button class="x-btn" type="submit" aria-label="{{ __('people.deleteContact') }}" title="{{ __('people.deleteContact') }}">×</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($hiddenContacts > 0)<p class="small muted">{{ trans_choice('people.hiddenContacts', $hiddenContacts, ['n' => $hiddenContacts]) }}</p>@endif
            @if ($contactEditable ?? $editable)
                <details class="box" @if ($errors->has('value')) open @endif>
                    <summary>+ {{ __('people.newContact') }}</summary>
                    <form method="post" action="{{ route('people.contacts.store', $p->id) }}">
                        @csrf
                        <div style="display:grid;grid-template-columns:8rem 1fr;gap:8px">
                            <select name="type" aria-label="{{ __('people.contactKind') }}">
                                @foreach (\App\Http\Controllers\People\PersonPartsController::CONTACT_TYPES as $t)
                                    <option value="{{ $t }}" @selected(old('type', 'email') === $t)>{{ __("people.contactType.$t") }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="value" value="{{ old('value') }}" required placeholder="{{ __('people.contactValue') }}" aria-label="{{ __('people.contactValue') }}">
                        </div>
                        <input type="text" name="label" value="{{ old('label') }}" placeholder="{{ __('people.contactLabel') }}" aria-label="{{ __('people.contactLabel') }}">
                        <div class="inline">
                            <label><input type="checkbox" name="preferred" value="1"> {{ __('people.preferred') }}</label>
                            <select name="sensitivity" aria-label="{{ __('people.sensitivity') }}" style="width:auto">
                                @foreach ($sensitive ? ['internal', 'sensitive', 'public'] : ['internal', 'public'] as $s)
                                    <option value="{{ $s }}">{{ __("people.sensitivityValues.$s") }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-primary" type="submit" style="margin-left:auto">{{ __('people.save') }}</button>
                        </div>
                    </form>
                </details>
            @endif
        </section>

        {{-- Haushalt & Adresse --}}
        <section class="card pad">
            <h2>{{ __('people.address') }}</h2>
            @if ($household)
                <div class="small muted">{{ __('people.addressee') }}</div>
                <div style="font-weight:600;margin-bottom:8px">{{ $addressee }}</div>
            @else
                <p class="muted">{{ __('people.noHousehold') }}</p>
            @endif
            @if ($mainContact)
                <div class="small muted">{{ __('people.mainContact') }}</div>
                <div style="margin-bottom:8px">{{ $mainContact->first_name }} {{ $mainContact->last_name }}</div>
            @endif
            @if ($household)<x-custom-field-values entity="people.household" :record="$household->id" :sensitive="$sensitive" />@endif
            @if ($currentAddress)
                <address style="font-style:normal">
                    @if ($currentAddress->street)<div>{{ $currentAddress->street }}</div>@endif
                    @if ($currentAddress->street2)<div>{{ $currentAddress->street2 }}</div>@endif
                    <div>{{ trim($currentAddress->postal_code.' '.$currentAddress->city) }}@if ($currentAddress->country !== 'CH') ({{ $currentAddress->country }})@endif</div>
                </address>
            @else
                <p class="muted">{{ __('people.noAddress') }}</p>
            @endif
            @if ($addressDiffers && $household)<p class="small text-warning">{{ __('people.differs') }}</p>@endif

            @if ($members->count() > 1)
                <div class="small muted" style="margin-top:10px">{{ __('people.members') }}</div>
                <ul class="list-plain">
                    @foreach ($members as $m)
                        <li class="av-line av-s">{{ \App\Support\Avatar::forPerson($m->id, $m->first_name.' '.$m->last_name, 24) }}@if ($m->id === $p->id)<strong>{{ $m->first_name }} {{ $m->last_name }}</strong>@else<a href="{{ route('people.show', $m->id) }}">{{ $m->first_name }} {{ $m->last_name }}</a>@endif</li>
                    @endforeach
                </ul>
            @endif

            @if ($history->isNotEmpty())
                <details style="margin-top:8px">
                    <summary class="small muted" style="cursor:pointer">{{ __('people.history') }} ({{ $history->count() }})</summary>
                    <ul class="list-plain">
                        @foreach ($history as $a)
                            <li class="muted">
                                <span class="grow">{{ $addr($a) }}<br><span class="small">{{ __('people.until', ['date' => $date($a->valid_to)]) }}</span></span>
                                @if ($contactEditable ?? $editable)
                                    <form method="post" action="{{ route('people.addresses.destroy', [$p->id, $a->id]) }}">
                                        @csrf @method('delete')
                                        <button class="x-btn" type="submit" aria-label="{{ __('people.deleteAddress') }}">×</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif

            @if ($contactEditable ?? $editable)
                <details class="box" @if ($errors->has('city')) open @endif>
                    <summary>{{ __('people.editAddress') }}</summary>
                    <form method="post" action="{{ route('people.addresses.store', $p->id) }}">
                        @csrf
                        @if ($household)
                            <label class="small">{{ __('people.addressTarget') }}
                                <select name="target">
                                    <option value="household">{{ __('people.targetHousehold') }}</option>
                                    <option value="person">{{ __('people.targetPerson') }}</option>
                                </select>
                            </label>
                        @else
                            <input type="hidden" name="target" value="person">
                        @endif
                        <input type="text" name="street" value="{{ $currentAddress->street ?? '' }}" placeholder="{{ __('people.street') }}" aria-label="{{ __('people.street') }}">
                        <input type="text" name="street2" value="{{ $currentAddress->street2 ?? '' }}" placeholder="{{ __('people.street2') }}" aria-label="{{ __('people.street2') }}">
                        <div style="display:grid;grid-template-columns:5rem 1fr 4rem;gap:8px">
                            <input type="text" name="postal_code" value="{{ $currentAddress->postal_code ?? '' }}" placeholder="{{ __('people.postalCode') }}" aria-label="{{ __('people.postalCode') }}">
                            <input type="text" name="city" value="{{ $currentAddress->city ?? '' }}" placeholder="{{ __('people.city') }}" aria-label="{{ __('people.city') }}">
                            <input type="text" name="country" value="{{ $currentAddress->country ?? 'CH' }}" maxlength="2" aria-label="{{ __('people.country') }}">
                        </div>
                        @if ($currentAddress)
                            <label><input type="checkbox" name="move" value="1"> {{ __('people.moved') }}</label>
                        @endif
                        <div class="inline">
                            <label class="small">{{ __('people.validFrom') }} <input type="date" name="valid_from"></label>
                            <button class="btn btn-primary" type="submit" style="margin-left:auto">{{ __('people.save') }}</button>
                        </div>
                    </form>
                </details>

                @if ($household)
                    <details class="box">
                        <summary>{{ __('people.editHousehold') }}</summary>
                        <form method="post" action="{{ route('people.household.update', $p->id) }}">
                            @csrf @method('put')
                            <input type="text" name="name" value="{{ $household->name }}" required aria-label="{{ __('people.columns.household') }}">
                            <input type="text" name="addressee_override" value="{{ $household->addressee_override }}" placeholder="{{ __('people.addresseeOverride') }}" aria-label="{{ __('people.addresseeOverride') }}">
                            <label class="small">{{ __('people.mainContact') }}
                                <select name="main_contact_id">
                                    <option value="">–</option>
                                    @foreach ($members as $m)
                                        <option value="{{ $m->id }}" @selected($household->main_contact_id === $m->id)>{{ $m->first_name }} {{ $m->last_name }}</option>
                                    @endforeach
                                </select>
                                <span class="hint">{{ __('people.mainContactHint') }}</span>
                            </label>
                            @if (\App\Support\CustomFields\CustomFields::visible('people.household', $sensitive)->isNotEmpty())
                                <div class="cf-inline"><x-custom-field-inputs entity="people.household" :record="$household->id" :sensitive="$sensitive" /></div>
                            @endif
                            <div><button class="btn btn-primary" type="submit">{{ __('people.save') }}</button></div>
                        </form>
                    </details>
                @endif
            @endif
        </section>

        {{-- Beziehungen --}}
        <section class="card pad">
            <h2>{{ __('people.relationships') }}</h2>
            @if ($relationships->isEmpty())<p class="muted">{{ __('people.relationshipNone') }}</p>@endif
            <ul class="list-plain">
                @foreach ($relationships as $b)
                    <li>
                        <span class="muted" style="width:7rem;flex:0 0 auto">{{ __("people.relationshipKind.{$b->kind}") }}</span>
                        <span class="grow">
                            @if ($b->deleted)<span class="strike">{{ $b->person->first_name }} {{ $b->person->last_name }}</span> <span class="small muted">({{ __('people.deletedPerson') }})</span>
                            @else<a href="{{ route('people.show', $b->person->id) }}">{{ $b->person->first_name }} {{ $b->person->last_name }}</a>@endif
                        </span>
                        @if ($editable)
                            <form method="post" action="{{ route('people.relationships.destroy', [$p->id, $b->id]) }}">
                                @csrf @method('delete')
                                <button class="x-btn" type="submit" aria-label="{{ __('people.relationshipRemove') }}: {{ $b->person->first_name }} {{ $b->person->last_name }}">×</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($editable)
                <details class="box" @if ($search !== '') open @endif>
                    <summary>+ {{ __('people.relationshipAdd') }}</summary>
                    <form method="get" action="{{ route('people.show', $p->id) }}" class="inline" style="display:flex">
                        <input type="search" name="rel" value="{{ $search }}" minlength="2" placeholder="{{ __('people.relationshipSearch') }}" aria-label="{{ __('people.relationshipSearch') }}" style="flex:1">
                        <button class="btn" type="submit">{{ __('people.relationshipFind') }}</button>
                    </form>
                    @if ($search !== '' && $candidates->isEmpty())<p class="muted">{{ __('people.relationshipNoMatch') }}</p>@endif
                    @foreach ($candidates as $c)
                        <div style="background:var(--soft);border-radius:8px;padding:8px;margin-top:8px">
                            <div style="font-weight:600">{{ $c->first_name }} {{ $c->last_name }}@if ($c->household_name)<span class="muted" style="font-weight:400"> · {{ $c->household_name }}</span>@endif</div>
                            <form method="post" action="{{ route('people.relationships.store', $p->id) }}" class="inline" style="margin-top:4px">
                                @csrf
                                <input type="hidden" name="related_id" value="{{ $c->id }}">
                                <span class="small muted">{{ __('people.relationshipAs') }}:</span>
                                @foreach (['spouse', 'parent', 'child'] as $k)
                                    <button class="btn" type="submit" name="type" value="{{ $k }}" style="height:28px;padding:0 10px;font-size:12px"
                                            aria-label="{{ $c->first_name }} {{ $c->last_name }}: {{ __("people.relationshipKind.$k") }}">{{ __("people.relationshipKind.$k") }}</button>
                                @endforeach
                            </form>
                        </div>
                    @endforeach
                </details>
            @endif
        </section>

        @if ($keys !== null)@include('keys.person-card')@endif

        @if ($accessAdmin)
            <section class="card pad">
                <h2>Benutzer</h2>
                <p class="muted small">Die Rolle ergibt sich automatisch aus den Regeln (Gruppen, Leitung, Felder). Die Freischaltstufe hier ist ein Zusatz. Ohne verknüpftes Konto kann sich die Person nicht anmelden; ein Konto ohne Rolle ist «Registriert» (nur öffentlicher Kalender und Raumreservierung).</p>
                @if ($account)<p><a class="btn" href="{{ route('admin.users.show', $account->id) }}">Zum Benutzer «{{ $account->username }}» →</a></p>@endif
                @if ($accessBlock !== null)<p class="hint">{{ $accessBlock }}</p>@endif
                <form method="post" action="{{ route('people.access', $p->id) }}" @if ($accessBlock !== null) hidden @endif class="add-row" style="flex-wrap:wrap;margin-bottom:0">
                    @csrf @method('put')
                    <label class="field" style="flex:1;min-width:180px">Freischaltstufe
                        <select name="level">
                            @foreach (\App\Models\User::LEVELS as $l)
                                <option value="{{ $l }}" @selected(($p->level ?? 'visitor') === $l)>{{ __("tier.level.$l") }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field" style="flex:2;min-width:220px">Benutzerkonto
                        <select name="user_id">
                            <option value="">– kein Konto verknüpft –</option>
                            @if ($account)<option value="{{ $account->id }}" selected>{{ $account->username }} (verknüpft)</option>@endif
                            @foreach ($linkable as $u)
                                @continue($account && $u->id === $account->id)
                                <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->username }})</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="btn btn-dark" type="submit">Speichern</button>
                </form>
            </section>
        @elseif ($account)
            <section class="card pad">
                <h2>{{ __('people.account') }}</h2>
                <p>{{ __('people.accountText', ['username' => $account->username]) }}</p>
            </section>
        @endif
    </div>
@endsection
