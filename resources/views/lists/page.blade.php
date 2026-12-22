@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', $title)

@section('content')
    <div class="page-head">
        <h1>{{ $title }} <small>Liste</small></h1>
        <div class="page-actions">
            @if ($key === 'events')
                <a class="btn btn-light" href="{{ route('events.index', ['view' => 'month']) }}">{!! Icon::svg('cal', 15) !!}Monatsansicht</a>
                @can('events.write')<a class="btn btn-dark" href="{{ route('events.create') }}">{!! Icon::svg('plus', 15) !!}Termin erfassen</a>@endcan
            @elseif ($key === 'reservations')
                <a class="btn btn-light" href="{{ route('reservations.index', array_filter(['who' => $list->state->filter['mine'] ?? null])) }}">{!! Icon::svg('cal', 15) !!}Kalender</a>
                <a class="btn btn-dark" href="{{ route('reservations.create') }}">{!! Icon::svg('plus', 15) !!}Reservieren</a>
            @else
                <a class="btn btn-light" href="{{ route('rota.index') }}">{!! Icon::svg('cal', 15) !!}Plan</a>
            @endif
        </div>
    </div>

    @if ($key === 'reservations')
        @php
            $state = $list->state;
            $who = $state->filter['mine'] ?? null ?: null;
            // Leerer Wert statt weglassen: sonst käme der gemerkte Filter zurück
            $whoUrl = fn (?string $w) => $action.'?'.http_build_query($state->toQuery(['f' => array_merge($state->filter, ['mine' => (string) $w]), 'page' => null]));
        @endphp
        <div class="toolbar">@include('reservations._who', ['url' => $whoUrl, 'hasOwnGroups' => \App\Modules\Reservations\ReservationGroups::hasOwn(auth()->user())])</div>
    @endif
    <x-list-view :list="$list" :result="$result" :action="$action" />
@endsection
