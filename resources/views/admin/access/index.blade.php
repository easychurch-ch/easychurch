@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Schliessgruppen')

@section('content')
    <div class="page-head">
        <h1>Schliessgruppen <small>Welche Gruppen und Teams welche Türen öffnen dürfen</small></h1>
        @if ($canEdit)<div class="page-actions"><a class="btn btn-dark" href="{{ route('admin.access-groups.create') }}">{!! Icon::svg('plus', 15) !!}Neue Schliessgruppe</a></div>@endif
    </div>
    <x-todo-banner route="admin.access-groups" hint="Schliessgruppe öffnen und die richtige Gruppe wählen oder den Eintrag entfernen." />
    <x-list-view :list="$list" :result="$result" :action="route('admin.access-groups')" />
    @if ($canEdit)<div class="mt">@include('admin.access._file')</div>@endif
@endsection
