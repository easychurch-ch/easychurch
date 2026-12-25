@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Schlüsselverwaltung')

@section('content')
    <div class="page-head">
        <h1>Schlüsselverwaltung <small>Welche Schlüssel es gibt</small></h1>
        <div class="page-actions">
            @can('keys.view')<a class="btn btn-light" href="{{ route('keys.index') }}">{!! Icon::svg('key', 15) !!}Wer hat welchen?</a>@endcan
            @if ($canEdit)<a class="btn btn-dark" href="{{ route('admin.keys.create') }}">{!! Icon::svg('plus', 15) !!}Neuer Schlüssel</a>@endif
        </div>
    </div>
    <x-list-view :list="$list" :result="$result" :action="route('admin.keys')" />
    @include('admin.partials.key-name')
@endsection
