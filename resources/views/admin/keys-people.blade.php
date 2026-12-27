@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Schlüsselverwaltung')

@section('content')
    <div class="page-head">
        <h1>Schlüsselverwaltung <small>Wer welchen Schlüssel hat</small></h1>
        <div class="page-actions">
            @can('keys.assign')<a class="btn btn-dark" href="{{ route('keys.create', ['from' => 'admin']) }}">{!! Icon::svg('plus', 15) !!}Schlüssel ausgeben</a>@endcan
        </div>
    </div>
    @include('admin.partials.key-tabs')
    <x-list-view :list="$list" :result="$result" :action="route('admin.keys.people')" />
@endsection
