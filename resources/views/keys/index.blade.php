@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Schlüssel')

@section('content')
    <div class="page-head">
        <h1>Schlüssel <small>Wer welchen Schlüssel hat</small></h1>
        <div class="page-actions">
            @can('reservations.resources')<a class="btn btn-light" href="{{ route('admin.keys') }}">{!! Icon::svg('settings', 15) !!}Schlüssel verwalten</a>@endcan
            @can('keys.assign')<a class="btn btn-dark" href="{{ route('keys.create', ['from' => 'list']) }}">{!! Icon::svg('plus', 15) !!}Schlüssel ausgeben</a>@endcan
        </div>
    </div>
    <nav class="tabs" aria-label="Schlüssel">
        @foreach (['keys.index' => 'Personen', 'keys.issued' => 'Einzelne Schlüssel'] as $r => $label)
            <a class="tab @if (request()->routeIs($r)) active @endif" href="{{ route($r) }}" @if (request()->routeIs($r)) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <x-todo-banner route="keys.index" hint="Bitte zurückverlangen." />
    @if (\App\Support\Todos::forRoute(auth()->user(), 'keys.index'))<p><a href="{{ route('keys.index', ['f' => ['gone' => '1']]) }}">Nur diese anzeigen</a></p>@endif
    <x-list-view :list="$list" :result="$result" :action="url()->current()" />
@endsection
