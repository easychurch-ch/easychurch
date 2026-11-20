@extends('layouts.app')

@section('content')
    <section class="hero">
        <div class="kicker">{{ now()->locale('de_CH')->isoFormat('dddd, D. MMMM YYYY') }}</div>
        <h1>Willkommen, {{ auth()->user()->name }}</h1>
        <p>Alle Apps von {{ config('easychurch.site_name') }} auf einen Blick.</p>
    </section>
    <div class="tiles">
        <a class="tile tone-1" href="{{ route('people.index') }}">
            <b>{{ number_format($people, 0, '.', "'") }}</b> aktive Personen
            <h2>Personen</h2>
            <p>Personen, Haushalte, Adressen und Kontakte</p>
        </a>
        <div class="tile tone-2">
            <b>{{ $households }}</b> Haushalte
            <h2>Haushalte</h2>
            <p>Familien mit gemeinsamer Adresse</p>
        </div>
        @if (auth()->user()->hasTier('admin'))
            <a class="tile tone-6" href="{{ route('admin.migration') }}">
                <h2>Migration</h2>
                <p>Personen und Haushalte direkt aus kOOL übernehmen</p>
            </a>
        @endif
    </div>
@endsection
