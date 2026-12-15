@extends('layouts.app')


@section('rightbar')
    @include('people._groupbar', ['state' => $list->state, 'tree' => $tree, 'teams' => $teams, 'small' => $small])
@endsection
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


    @include('people.partials.nda-notice', ['locked' => false, 'ndaRequired' => \App\Support\Nda::required(auth()->user())])
    <x-list-view :list="$list" :result="$result" :action="route('people.index')" />
@endsection
