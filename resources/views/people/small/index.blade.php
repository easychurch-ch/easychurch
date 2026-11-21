@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Kleingruppen')

@section('content')
    <div class="page-head">
        <div>
            <h1>Kleingruppen</h1>
            <p class="muted">Hauskreise, Jugendgruppen und andere Kleingruppen mit Treffen und Ort. Sie sind unabhängig vom Gruppenbaum.</p>
        </div>
        @can('people.groups')<a class="btn btn-primary" href="{{ route('people.small.create') }}">{!! Icon::svg('plus', 15) !!}Neue Kleingruppe</a>@endcan
    </div>

    <x-list-view :list="$list" :result="$result" :action="route('people.groups.small')" />
@endsection
