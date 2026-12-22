@extends('layouts.app')
@php $date = fn ($v, $f = 'd.m.Y') => \Illuminate\Support\Carbon::parse($v)->format($f); @endphp

@section('title', __('admin.synologyUsers.title'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.users.title') }} <small>{{ __('admin.synologyUsers.subtitle') }}</small></h1>
        @if ($configured)
            <form method="post" action="{{ route('admin.users.synology.sync') }}">@csrf<button class="btn">Jetzt einlesen</button></form>
        @endif
    </div>
    @include('admin.users._tabs')
    @if (! $configured)
        <section class="card pad">
            <h2>Zugang zur Synology fehlt</h2>
            <p>Damit easychurch die Benutzer der Synology lesen kann, braucht es ein DSM-Konto. Die Systemadministration trägt es unter
                @can('admin.auth')<a href="{{ route('admin.auth') }}#a-synuser">Anmeldung &amp; SSO</a>@else Anmeldung &amp; SSO @endcan ein.</p>
        </section>
    @endif
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    @if ($configured && $state['error'])<div class="flash flash-err" role="alert">Einlesen fehlgeschlagen: {{ $state['error'] }}</div>@endif
    @if ($configured && $state['log_error'])<div class="flash flash-err" role="alert">Letztes Login unvollständig: {{ $state['log_error'] }} Angezeigt werden nur Anmeldungen in easychurch.</div>@endif
    @if ($configured && $state['home_error'])<div class="flash flash-err" role="alert">Persönliche Ordner nicht ausgewertet: {{ $state['home_error'] }}</div>@endif
    @if ($state['synced_at'])
        <p class="muted" style="margin-bottom:16px">
            Stand {{ $date($state['synced_at'], 'd.m.Y H:i') }}.
            @if ($state['log_since']) Das Protokoll der Synology reicht bis zum {{ $date($state['log_since']) }} zurück. @endif
            @if ($state['home_at']) Fehlt dort ein Login, zählt das jüngste Datum der Dateien im Home-Ordner. «Nie erfasst» heisst: weder Login noch Dateien. @endif
            @if ($state['home_open']) <b>Noch {{ $state['home_open'] === 1 ? '1 Home-Ordner' : $state['home_open'].' Home-Ordner' }} zu durchsuchen</b>; das geschieht in der Nacht oder mit «Jetzt einlesen». @endif
            <a href="{{ route('admin.users.synology', ['f' => ['advice' => 'delete']]) }}">Nur empfohlene zum Löschen zeigen</a>
        </p>
        <x-list-view :list="$list" :result="$result" :action="route('admin.users.synology')" />
    @elseif ($configured)
        <p class="muted">Noch nichts eingelesen. Starte mit «Jetzt einlesen»; danach geschieht es jede Nacht automatisch.</p>
    @endif
@endsection
