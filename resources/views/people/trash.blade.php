@extends('layouts.app')

@section('title', __('people.trashTitle'))

@section('content')
    <a class="back" href="{{ route('people.index') }}">← {{ __('people.back') }}</a>
    <div class="page-head">
        <div>
            <h1>{{ __('people.trashTitle') }}</h1>
            <p class="muted">{{ __('people.trashIntro') }}</p>
        </div>
    </div>

    <x-list-view :list="$list" :result="$result" :action="route('people.trash')" />
@endsection
