@extends('layouts.app')

@section('title', $key ? $key->name : 'Neuer Schlüssel')

@section('content')
    <div class="page-head"><h1>{{ $key ? $key->name : 'Neuer Schlüssel' }} @if ($key)<small>Schlüssel bearbeiten</small>@endif</h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <form class="card form-card" method="post" action="{{ $key ? route('admin.keys.update', $key->id) : route('admin.keys.save') }}">
        @csrf @if ($key)@method('put')@endif
        <div class="form-grid">
            <div class="form-row"><label for="k-name">Bezeichnung *</label><input id="k-name" name="name" value="{{ old('name', $key?->name) }}" maxlength="190" required placeholder="z. B. A12"></div>
            <div class="form-row"><label for="k-desc">Wofür</label><input id="k-desc" name="description" value="{{ old('description', $key?->description) }}" maxlength="500" placeholder="z. B. Haupteingang und Büro"></div>
            <div class="form-row"><label for="k-count">Exemplare</label><input id="k-count" type="number" name="quantity" value="{{ old('quantity', $key?->quantity) }}" min="1" placeholder="leer = nicht bekannt"></div>
            @if ($key)<div class="form-row"><label class="check-inline"><input type="checkbox" name="is_active" value="1" @checked($errors->any() ? old('is_active') : $key->is_active)> wird ausgegeben</label></div>@endif
        </div>
        <div class="form-actions"><a class="btn btn-light" href="{{ $key ? route('keys.show', $key->id) : route('admin.keys') }}">Abbrechen</a><button class="btn btn-dark" type="submit">{{ $key ? 'Speichern' : 'Anlegen' }}</button></div>
    </form>
    @if ($key)
        <div class="card pad mt unit-more">
            @if ($others->isNotEmpty())
                <form class="btn-row" method="post" action="{{ route('admin.keys.merge', $key->id) }}">@csrf
                    <label for="k-into">Ist derselbe Schlüssel wie</label>
                    <select id="k-into" name="into" required style="width:auto"><option value="">Bitte wählen …</option>@foreach ($others as $o)<option value="{{ $o->id }}">{{ $o->name }}{{ $o->description ? ' – '.$o->description : '' }}</option>@endforeach</select>
                    <button class="btn btn-sm" data-confirm="«{{ $key->name }}» mit dem gewählten Schlüssel zusammenlegen? Wer ihn hat, wird dorthin übernommen. Das lässt sich nicht rückgängig machen.">Zusammenlegen</button>
                </form>
            @endif
            <form method="post" action="{{ route('admin.keys.destroy', $key->id) }}">@csrf @method('delete')<button class="btn-link" data-confirm="«{{ $key->name }}» löschen?{{ $key->issued ? ' '.$key->issued.' ausgegebene Einträge gehen verloren.' : '' }} Das lässt sich nicht rückgängig machen.">Schlüssel löschen</button></form>
        </div>
    @endif
@endsection
