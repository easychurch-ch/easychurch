@extends('layouts.app')
@php
    use App\Support\Icon;
    $title = 'Teams';
@endphp

@section('title', $title)

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $title }}</h1>
            <p class="muted">Gruppen, die im Dienstplan einem Dienst zugeteilt werden können. Das Team legst du in der Gruppe fest.</p>
        </div>
        @can('people.groups')<a class="btn btn-primary" href="{{ route('people.groups.create') }}">{!! Icon::svg('plus', 15) !!}Neue Gruppe</a>@endcan
    </div>

    <x-list-view :list="$list" :result="$result" :action="route('people.groups.'.$kind)" />
@endsection
