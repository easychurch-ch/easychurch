@extends('layouts.app')

@section('title', __('admin.users.title'))

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('admin.users.title') }}</h1>
            <p class="muted">Konten entstehen über die Anmeldung (SSO) oder die Registrierung. Hier werden sie freigeschaltet, gesperrt und Rollen zugewiesen.</p>
        </div>
    </div>
    <x-list-view :list="$list" :result="$result" :action="route('admin.users')" />
@endsection
