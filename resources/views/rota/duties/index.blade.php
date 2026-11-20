@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Dienste')

@section('content')
    <div class="page-head">
        <div>
            <h1>Dienste</h1>
            <p class="muted">Ein Dienst ist eine Art der Mitarbeit an einem Anlass. Ihm werden Teams (Gruppen) zugeteilt – oder einzelne Personen direkt.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('rota.duties.create') }}">{!! Icon::svg('plus', 15) !!}Neuer Dienst</a>
    </div>

    <x-list-view :list="$list" :result="$result" :action="route('rota.duties')" />
@endsection
