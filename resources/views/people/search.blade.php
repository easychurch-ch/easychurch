@extends('layouts.app')

@section('title', 'Personensuche')

@section('content')
    <h1>Personensuche</h1>
    <p class="muted" style="margin-bottom:18px">
        Suche nach Vor- oder Nachname (mindestens zwei Buchstaben).
        @if ($detailed)
            Angezeigt werden Name, Adresse und Telefon. E-Mail-Adresse und Handynummer siehst du, wenn die Person sie dir auf Anfrage freigibt.
        @else
            Es werden nur Namen angezeigt; weitere Angaben erhältst du beim Sekretariat.
        @endif
    </p>

    <section class="card pad" style="max-width:760px">
        <form method="get" action="{{ route('persons.search') }}" role="search">
            <label class="field">Name
                <input type="search" name="q" value="{{ $q }}" minlength="2" maxlength="60" autofocus autocomplete="off" placeholder="z. B. Maria Muster">
            </label>
            <button class="btn btn-primary" type="submit">Suchen</button>
        </form>

        @if ($searched)
            <div style="margin-top:16px">
                @if ($results->isEmpty())
                    <p class="muted">Keine Person gefunden.</p>
                @elseif (! $detailed)
                    <ul class="list-plain">
                        @foreach ($results as $r)
                            <li>{{ $r->name }}</li>
                        @endforeach
                    </ul>
                @else
                    <ul class="list-plain">
                        @foreach ($results as $r)
                            <li style="padding:10px 0;border-bottom:1px solid var(--line, #e5e5e5)">
                                <strong>{{ $r->name }}</strong>
                                @if ($r->address)<div class="small">{{ $r->address }}</div>@endif
                                @foreach ($r->phones as $ph)<div class="small">Telefon: <a href="tel:{{ preg_replace('/[^0-9+]/', '', $ph) }}">{{ $ph }}</a></div>@endforeach
                                @foreach ($r->shared as $c)
                                    <div class="small">
                                        @if ($c->type === 'email')E-Mail: <a href="mailto:{{ $c->value }}">{{ $c->value }}</a>
                                        @else Handy: <a href="tel:{{ preg_replace('/[^0-9+]/', '', $c->value) }}">{{ $c->value }}</a>@endif
                                    </div>
                                @endforeach
                                @switch($r->request)
                                    @case('open')
                                        <form method="post" action="{{ route('persons.contact-request', $r->id) }}" style="margin-top:6px">
                                            @csrf <button class="btn btn-sm" type="submit">E-Mail und Handy anfragen</button>
                                        </form>
                                        @break
                                    @case('pending')<div class="small muted">Anfrage gesendet – wartet auf die Freigabe.</div>@break
                                    @case('rejected')<div class="small muted">Die Person hat deine Anfrage abgelehnt.</div>@break
                                    @case('approved')@if (! $r->shared)<div class="small muted">Freigegeben, aber keine E-Mail-Adresse oder Handynummer erfasst.</div>@endif @break
                                @endswitch
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($more)
                    <p class="small muted">Es gibt weitere Treffer. Grenze die Suche mit Vor- und Nachname ein.</p>
                @endif
            </div>
        @elseif ($q !== '')
            <p class="muted" style="margin-top:16px">Bitte mindestens zwei Buchstaben eingeben.</p>
        @endif
    </section>
@endsection
