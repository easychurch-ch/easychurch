@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Gruppen')

@section('content')
    <div class="page-head">
        <div>
            <h1>Gruppen</h1>
            <p class="muted">Gruppen fassen Personen zusammen. Als «Team» gekennzeichnet können sie im Dienstplan einem Dienst zugeteilt werden.</p>
        </div>
        @can('people.groups')
            <a class="btn btn-primary" href="{{ route('people.groups.create') }}">{!! Icon::svg('plus', 15) !!}Neue Gruppe</a>
        @endcan
    </div>

    <x-list-view :list="$list" :result="$result" :action="route('people.groups')" />
@endsection
