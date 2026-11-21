@extends('layouts.app')
@php
    use App\Support\Icon;
    $title = $kind === 'teams' ? 'Teams' : 'Kleingruppen';
@endphp

@section('title', $title)

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $title }}</h1>
            <p class="muted">{{ $kind === 'teams' ? 'Gruppen, die im Dienstplan einem Dienst zugeteilt werden können.' : 'Kleine Gruppen wie Hauskreise oder Jugendgruppen.' }} Die Art legst du in der Gruppe fest.</p>
        </div>
        @can('people.groups')<a class="btn btn-primary" href="{{ route('people.groups.create') }}">{!! Icon::svg('plus', 15) !!}Neue Gruppe</a>@endcan
    </div>

    <x-list-view :list="$list" :result="$result" :action="route('people.groups.'.$kind)" />
@endsection
