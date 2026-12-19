@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', $p->manifest['menu']['label'] ?: $p->name)

@section('content')
    <x-todo-banner :route="'apps.'.$p->id" />
    <div class="plugin-frame-wrap">
        <iframe class="plugin-frame" src="{{ $src }}" title="{{ $p->name }}" allow="clipboard-write; fullscreen" referrerpolicy="same-origin"></iframe>
        <a class="plugin-window-link small muted" href="{{ route('apps.show', ['id' => $p->id, 'path' => $path, 'window' => 1]) }}" target="_blank" rel="noopener">{!! Icon::svg('external', 12) !!}In eigenem Fenster öffnen</a>
    </div>
@endsection
