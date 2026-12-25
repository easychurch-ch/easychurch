{{-- Schablone für den Namen des Schlüssels im Schliesssystem (App\Modules\Keys\KeyName) --}}
@extends('layouts.app')
@php use App\Modules\Keys\KeyName; @endphp

@section('title', 'Namenschablone')

@section('content')
    <div class="page-head"><h1>Schlüsselverwaltung <small>So heissen die Schlüssel im Schliesssystem</small></h1></div>
    @include('admin.partials.key-tabs')
    <section class="card pad" aria-labelledby="key-name-title">
        <h2 id="key-name-title">Namenschablone</h2>
        <p class="muted">So heissen Karten und Schlüssel einer Person im Schliesssystem. Zusammen mit der Nummer wird danach abgeglichen. Die Schablone gilt für alle Plugins zum Schliesssystem. <b>{Nachname}</b> und <b>{Vorname}</b> setzt easychurch bei jeder Person ein, alles andere bleibt so stehen.</p>
        <p class="mt">Beispiel: <strong>{{ KeyName::for('Anna', 'Muster') }}</strong></p>
        @if ($canEdit)
            <form class="mt" method="post" action="{{ route('admin.keys.name.save') }}">
                @csrf @method('PUT')
                <label class="field">Schablone
                    <input type="text" name="name_template" value="{{ old('name_template', KeyName::template()) }}" maxlength="100" required>
                </label>
                @error('name_template')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
                <div class="actions"><button class="btn btn-primary" type="submit">Speichern</button></div>
            </form>
        @else
            <p>Schablone: <code>{{ KeyName::template() }}</code></p>
        @endif
    </section>
@endsection
