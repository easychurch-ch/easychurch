@extends('layouts.app')

@section('title', __('admin.users.title'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.users.title') }} <small>Verwaltung</small></h1>
    </div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <x-todo-banner route="admin.users" hint="Filter «E-Mail-Abweichung» = ja, dann das Konto öffnen und entscheiden." />
    {{-- Konten entstehen bei der ersten Anmeldung (SSO); hier wird nur verwaltet, nicht angelegt --}}
    <x-list-view :list="$list" :result="$result" :action="route('admin.users')" />
@endsection
