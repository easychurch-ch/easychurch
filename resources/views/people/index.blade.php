@extends('layouts.app')

@section('title', __('people.title'))

@section('content')
    <div class="page-head">
        <h1>{{ __('people.title') }}</h1>
        <div class="inline">
            @can('people.restore')
                <a class="btn" href="{{ route('people.trash') }}">{{ __('people.trash') }}</a>
            @endcan
            @can('people.write')
                <a class="btn btn-primary" href="{{ route('people.create') }}">+ {{ __('people.new') }}</a>
            @endcan
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert-success" role="status" style="margin-bottom:16px">{{ session('status') }}</div>
    @endif

    <x-list-view :list="$list" :result="$result" :action="route('people.index')" />
@endsection
