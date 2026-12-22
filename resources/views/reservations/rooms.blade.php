@extends('layouts.app')
@php
    use App\Modules\Reservations\House;
    use App\Support\ColorTone;
    use App\Support\Icon;
    $house = House::split($resourceGroups);
@endphp

@section('title', 'Räume')

@section('content')
    <div class="page-head">
        <h1>Räume <small>Klick auf einen Raum für Plan, Raumordnung und Verantwortliche</small></h1>
        <div class="page-actions">
            @can('reservations.resources')<a class="btn btn-light" href="{{ route('admin.resources') }}">{!! Icon::svg('settings', 15) !!}Räume verwalten</a>@endcan
            <a class="btn btn-light" href="{{ route('reservations.index') }}">{!! Icon::svg('cal', 15) !!}Kalender</a>
            <a class="btn btn-dark" href="{{ route('reservations.create') }}">{!! Icon::svg('plus', 15) !!}Reservation erfassen</a>
        </div>
    </div>
    @if ($house['floors']->isNotEmpty())
        <section class="card pad">@include('reservations._house', ['floors' => $house['floors']])</section>
    @endif
    @foreach ($house['others'] as $g)
        <section class="card pad mt">
            <h2 class="h2">{{ $g->name }}</h2>
            <div class="room-links">
                @foreach ($g->items as $r)<a class="btn btn-light btn-sm" href="{{ route('rooms.show', $r->id) }}"><i class="dot" style="{{ ColorTone::css($r->color) }}"></i>{{ $r->name }}</a>@endforeach
            </div>
        </section>
    @endforeach
    @if ($house['floors']->isEmpty() && $house['others']->isEmpty())<p class="card pad muted">Noch keine Räume oder Materialien erfasst.</p>@endif
@endsection
