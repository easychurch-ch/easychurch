@extends('layouts.app')

@section('title', __('people.title'))

@section('content')
    <div class="page-head"><h1>{{ __('people.title') }}</h1></div>
    @include('people.partials.nda-notice', ['locked' => true, 'ndaRequired' => true])
@endsection
