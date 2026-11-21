@extends('layouts.app')

@section('title', __('admin.users.title'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.users.title') }} <small>Verwaltung</small></h1>
    </div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <x-todo-banner route="admin.users" hint="Filter «E-Mail-Abweichung» = ja, dann das Konto öffnen und entscheiden." />
    <div class="admin-grid">
        <div>
            <x-list-view :list="$list" :result="$result" :action="route('admin.users')" />
        </div>
        <section class="card pad">
            <h2 class="h2">Neuer Benutzer</h2>
            <p class="muted small">Konten entstehen auch über Registrierung und (später) SSO. Hier legst du eines mit Passwort an.</p>
            <form method="post" action="{{ route('admin.users.store') }}">
                @csrf
                <label for="u-name">Benutzername *</label><input id="u-name" name="username" value="{{ old('username') }}" required autocomplete="off">
                <label for="u-disp">Name *</label><input id="u-disp" name="name" value="{{ old('name') }}" required>
                <label for="u-mail">E-Mail</label><input id="u-mail" type="email" name="email" value="{{ old('email') }}">
                <label for="u-pass">Passwort *</label><input id="u-pass" type="password" name="password" autocomplete="new-password" required>
                <label for="u-tier">Stufe</label>
                <select id="u-tier" name="tier"><option value="staff">{{ __('tier.staff') }}</option><option value="community">{{ __('tier.community') }}</option></select>
                <div class="form-actions"><button class="btn btn-dark">Anlegen</button></div>
            </form>
        </section>
    </div>
@endsection
