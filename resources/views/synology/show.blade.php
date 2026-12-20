@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', $label)

@section('content')
    <div class="plugin-frame-wrap is-loading">
        <div class="frame-loading" aria-live="polite"><span class="frame-spinner"></span>{{ $label }} wird geladen …</div>
        <iframe class="plugin-frame" src="{{ $src }}" title="{{ $label }}" allow="clipboard-write; fullscreen; autoplay" onload="this.parentElement.classList.remove('is-loading')"></iframe>
        <a class="plugin-window-link small muted" href="{{ $src }}" target="_blank" rel="noopener">{!! Icon::svg('external', 12) !!}In eigenem Fenster öffnen</a>
        <span class="small muted"> · {{ $label }} läuft auf der Synology, nicht in easychurch. Bleibt die Fläche leer, erlaubt die Synology das Einbetten nicht.</span>
    </div>
@endsection
