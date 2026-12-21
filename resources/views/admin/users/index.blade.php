@extends('layouts.app')

@section('title', __('admin.users.title'))

@section('content')
    <div class="page-head">
        <h1>{{ __('admin.users.title') }} <small>{{ __('admin.users.subtitle') }}</small></h1>
    </div>
    @include('admin.users._tabs')
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <x-todo-banner route="admin.users" hint="Filter «E-Mail-Abweichung» = ja, dann das Konto öffnen und entscheiden." />
    @if (($kept = \App\Support\UserLinkKeeper::kept())->isNotEmpty())
        <section class="card pad todo-card todo-orange">
            <h2>Konten ohne passende Person</h2>
            <p class="muted">Diese Konten waren vor der Migration mit einer Person verknüpft, die danach nicht mehr eindeutig zu finden war. Öffne die richtige Person und wähle unter «Benutzer» das Konto. Die nächste Migration mit Leeren versucht es erneut.</p>
            <ul>
                @foreach ($kept as $k)<li><a href="{{ route('admin.users.show', $k->user_id) }}">{{ $k->username }}</a> – frühere Person: {{ $k->person_name }}</li>@endforeach
            </ul>
        </section>
    @endif
    {{-- Konten entstehen bei der ersten Anmeldung (SSO); hier wird nur verwaltet, nicht angelegt --}}
    <x-list-view :list="$list" :result="$result" :action="route('admin.users')" />
@endsection
