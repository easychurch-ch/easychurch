@extends('layouts.app')

@section('title', $page->title)

@section('content')
    <a class="back" href="{{ route('home') }}">← Portal</a>
    <article class="card pad prose info-page">
        <h1>{{ $page->title }}</h1>
        {!! $html !!}
    </article>
@endsection
