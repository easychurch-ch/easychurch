@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', $tab['label'].' – '.$item['label'])

@section('content')
    <div class="plugin-frame-wrap is-loading">
        <div class="frame-loading" aria-live="polite"><span class="frame-spinner"></span>{{ $tab['label'] }} wird geladen …</div>
        <iframe class="plugin-frame" src="{{ $tab['url'] }}" title="{{ $tab['label'] }}" allow="clipboard-write; fullscreen; autoplay" onload="this.parentElement.classList.remove('is-loading')"></iframe>
        <a class="plugin-window-link small muted" href="{{ $tab['url'] }}" target="_blank" rel="noopener">{!! Icon::svg('external', 12) !!}In eigenem Fenster öffnen</a>
        <span class="small muted"> · Diese Seite stammt nicht von easychurch. Bleibt die Fläche leer, erlaubt sie das Einbetten nicht.</span>
    </div>
@endsection
