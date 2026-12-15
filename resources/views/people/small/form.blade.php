@extends('layouts.app')
@php
    use App\Support\Icon;
    $g = $group;
    $full = Gate::allows('people.groups');
    $edit = $full || ($manage ?? false);   // Leitung darf ihre Kleingruppe bearbeiten, Anlegen/Löschen nur mit «Gruppen verwalten»
    $val = fn ($f, $d = '') => old($f, $g->{$f} ?? $d);
@endphp

@section('title', $g ? $g->name : 'Neue Kleingruppe')

@section('content')
    <a class="back" href="{{ route('people.groups.small') }}">← Kleingruppen</a>
    <div class="page-head">
        <h1>{{ $g ? $g->name : 'Neue Kleingruppe' }} @if ($g && ! $g->is_active)<small>inaktiv</small>@endif</h1>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="pf">
        <div class="pf-main stack">
            <form method="post" action="{{ $g ? route('people.small.update', $g->id) : route('people.small.store') }}" class="card pf-section">
                @csrf
                @if ($g) @method('put') @endif
                <h2><span class="pf-ic">{!! Icon::svg('home', 16) !!}</span>Kleingruppe</h2>
                <fieldset class="pf-grid" style="border:0;padding:0;margin:0" @disabled(! $edit)>
                    <label class="field pf-2">Name *
                        <input type="text" name="name" value="{{ $val('name') }}" required maxlength="120" @if (! $g) autofocus @endif>
                    </label>
                    <label class="field pf-2">Art
                        <input type="text" name="type" value="{{ $val('type') }}" maxlength="100" placeholder="z. B. Klassische Kleingruppe" list="small-types">
                        <datalist id="small-types">@foreach ($types as $t)<option value="{{ $t }}">@endforeach</datalist>
                    </label>
                    <label class="field">Wochentag
                        <select name="weekday">
                            <option value="">–</option>
                            @foreach (\App\Modules\People\PeopleLists::WEEKDAYS as $d)<option value="{{ $d }}" @selected($val('weekday') === $d)>{{ __("people.small.weekday.$d") }}</option>@endforeach
                        </select>
                    </label>
                    <label class="field">Zeit
                        <input type="text" name="meeting_time" value="{{ $val('meeting_time') }}" maxlength="50" placeholder="19.30 - 21.30">
                    </label>
                    <label class="field">Rhythmus
                        <select name="rhythm">
                            <option value="">–</option>
                            @foreach (\App\Modules\People\PeopleLists::RHYTHMS as $r)<option value="{{ $r }}" @selected($val('rhythm') === $r)>{{ __("people.small.rhythm.$r") }}</option>@endforeach
                        </select>
                    </label>
                    <label class="field">Freie Plätze
                        <input type="number" name="free_places" value="{{ $val('free_places') }}" min="0" max="999">
                    </label>
                    <label class="field pf-2">Ort
                        <input type="text" name="location" value="{{ $val('location') }}" maxlength="255">
                    </label>
                    <label class="field">Region
                        <input type="text" name="region" value="{{ $val('region') }}" maxlength="100">
                    </label>
                    <label class="field">Alter
                        <input type="text" name="age_range" value="{{ $val('age_range') }}" maxlength="20" placeholder="20-30">
                    </label>
                    <label class="field">Geschlecht
                        <select name="gender">
                            <option value="">–</option>
                            @foreach (\App\Modules\People\PeopleLists::SMALL_GENDERS as $x)<option value="{{ $x }}" @selected($val('gender') === $x)>{{ __("people.small.gender.$x") }}</option>@endforeach
                        </select>
                    </label>
                    <label class="field pf-3">Webseite
                        <input type="url" name="url" value="{{ $val('url') }}" maxlength="255" placeholder="https://">
                    </label>
                    <label class="field pf-4">Beschreibung
                        <textarea name="description" rows="3" maxlength="2000">{{ $val('description') }}</textarea>
                    </label>
                    <label class="chk pf-2"><input type="checkbox" name="is_active" value="1" @checked((bool) $val('is_active', true))> <span><b>Aktiv</b></span></label>
                </fieldset>
                @if ($edit)
                    <div class="actions"><button class="btn btn-primary" type="submit">Speichern</button>
                        @if ($g && $full)<button class="btn-link" style="color:var(--danger)" form="small-delete" data-confirm="Kleingruppe «{{ $g->name }}» wirklich löschen? Die Mitglieder bleiben als Personen erhalten.">Kleingruppe löschen</button>@endif
                    </div>
                @endif
            </form>
            @if ($g && $full)
                <form id="small-delete" method="post" action="{{ route('people.small.destroy', $g->id) }}">@csrf @method('delete')</form>
            @endif

            @if ($g)
                @include('people.groups._members', ['g' => $g, 'members' => $members, 'edit' => $manage, 'full' => $full, 'pending' => $pending, 'r' => ['add' => 'people.small.members.add', 'role' => 'people.small.members.role', 'remove' => 'people.small.members.remove', 'emails' => 'people.small.emails']])
            @endif
        </div>
    </div>
@endsection
