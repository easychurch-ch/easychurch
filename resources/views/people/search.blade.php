@extends('layouts.app')

@section('title', 'Personensuche')

@section('content')
    <h1>Personensuche</h1>
    <p class="muted" style="margin-bottom:18px">Suche nach Vor- oder Nachname (mindestens zwei Buchstaben). Es werden nur Namen angezeigt; weitere Angaben erhältst du beim Sekretariat.</p>

    <section class="card pad" style="max-width:640px">
        <form method="get" action="{{ route('persons.search') }}" role="search">
            <label class="field">Name
                <input type="search" name="q" value="{{ $q }}" minlength="2" maxlength="60" autofocus autocomplete="off" placeholder="z. B. Maria Muster">
            </label>
            <button class="btn btn-primary" type="submit">Suchen</button>
        </form>

        @if ($searched)
            <div style="margin-top:16px">
                @if ($names->isEmpty())
                    <p class="muted">Keine Person gefunden.</p>
                @else
                    <ul class="list-plain">
                        @foreach ($names as $name)
                            <li>{{ $name }}</li>
                        @endforeach
                    </ul>
                    @if ($more)
                        <p class="small muted">Es gibt weitere Treffer. Grenze die Suche mit Vor- und Nachname ein.</p>
                    @endif
                @endif
            </div>
        @elseif ($q !== '')
            <p class="muted" style="margin-top:16px">Bitte mindestens zwei Buchstaben eingeben.</p>
        @endif
    </section>
@endsection