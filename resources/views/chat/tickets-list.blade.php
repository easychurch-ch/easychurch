@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', $channel->name.' – Liste')

@section('content')
    <a class="back" href="{{ route('chat.show', $channel->slug) }}">← {{ $channel->name }}</a>
    <div class="page-head">
        <h1>{{ $channel->name }} <small>Liste</small></h1>
        <div class="page-actions">
            <a class="btn btn-light" href="{{ route('chat.show', $channel->slug) }}">Board</a>
        </div>
    </div>
    <x-list-view :list="$list" :result="$result" :action="$action" />
@endsection
