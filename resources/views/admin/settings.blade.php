@extends('layouts.app')

@section('title', __('nav.settings'))

@section('content')
    <h1 style="margin-bottom:18px">{{ __('nav.settings') }}</h1>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="grid">
        <section class="card pad">
            <h2>Gemeinde</h2>
            <form method="post" action="{{ route('admin.settings.save') }}">
                @csrf @method('put')
                <label class="field">{{ __('setup.congregationName') }}
                    <input type="text" name="congregation_name" value="{{ $name }}" required maxlength="100">
                    <span class="hint">Erscheint in Kopfzeile, Anmeldung, Browser-Titel und E-Mails. Standard aus easychurch.cnf: „{{ $cnfName }}“.</span>
                </label>
                <label class="field">Adresse der Gemeinde
                    <input type="text" name="congregation_address" value="{{ $address }}" maxlength="200" placeholder="Strasse Nr, PLZ Ort">
                    <span class="hint">Wird für die Karte bei Terminen verwendet, wenn ein Ort allein nicht gefunden wird.</span>
                </label>
                <button class="btn btn-primary" type="submit">{{ __('general.save') }}</button>
            </form>
        </section>

        <section class="card pad">
            <h2>Betrieb</h2>
            <dl class="facts">
                <dt>Datenbank</dt><dd>{{ $db }}</dd>
                <dt>kOOL-Datenbank</dt><dd>{{ $kool ?: '–' }}</dd>
                <dt>Zurücksetzen beim Deployment</dt><dd>{{ $resetOnDeploy ? 'ja' : 'nein' }}</dd>
                <dt>Zeitzone</dt><dd>{{ config('app.timezone') }}</dd>
            </dl>
            <p class="hint">Diese Werte stehen in <code>easychurch.cnf</code> bzw. <code>.kooldb.cnf</code> im Projektordner.</p>
        </section>
    </div>
@endsection
