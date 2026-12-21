@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Gruppen')

@section('content')
    <div class="page-head">
        <div>
            <h1>Gruppen <small>{{ $current ? $current->name : 'Alle' }}</small></h1>
            <p class="muted">Klick auf eine Zeile klappt die Untergruppen auf, «Öffnen» zeigt die Gruppe mit ihren Mitgliedern.</p>
        </div>
        @can('people.groups')<a class="btn btn-primary" href="{{ route('people.groups.create') }}">{!! Icon::svg('plus', 15) !!}Neue Gruppe</a>@endcan
    </div>

    <nav class="crumbs" aria-label="Pfad">
        <a href="{{ route('people.groups') }}" class="{{ $current ? '' : 'on' }}">Alle</a>
        @foreach ($path as $i => [$pid, $pname])
            <span aria-hidden="true">›</span>
            @if ($i === count($path) - 1)<b>{{ $pname }}</b>@else<a href="{{ route('people.groups', ['parent' => $pid]) }}">{{ $pname }}</a>@endif
        @endforeach
        @if ($current)
            <span class="muted" style="margin-left:12px">{{ $memberTotal }} Personen insgesamt</span>
            <a class="btn-link" style="margin-left:12px" href="{{ route('people.groups.show', $current->id) }}">Gruppe bearbeiten</a>
            <a class="btn-link" href="{{ route('people.index', ['f' => ['groups' => $current->id]]) }}">Personen anzeigen</a>
        @endif
    </nav>

    <section class="card pad page-tree">
        @if ($tree)
            <ul class="gtree gtree-root">
                @foreach ($tree as $node)
                    @include('people.groups._node', ['node' => $node])
                @endforeach
            </ul>
        @else
            <p class="muted">{{ $current ? 'Diese Gruppe hat keine Untergruppen.' : 'Noch keine Gruppen.' }}</p>
        @endif
    </section>
@endsection
