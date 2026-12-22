@extends('layouts.app')
@php
    use App\Support\Icon;
    $time = fn ($d) => dt($d)->format('H:i');
@endphp

@section('title', 'Dienstbörse')

@section('content')
    <div class="page-head">
        <h1>Dienstbörse <small>Ersatz finden und einander aushelfen</small></h1>
        <div class="page-actions"><a class="btn btn-light" href="{{ route('rota.index', ['view' => 'mine']) }}">{!! Icon::svg('list', 15) !!}Meine Dienste</a></div>
    </div>
    <x-todo-banner route="rota.swaps" />
    @if ($errors->any())<div class="flash flash-err" role="alert">{{ $errors->first() }}</div>@endif

    @if ($requests->isNotEmpty())
        <h2 class="swap-h">Kannst du aushelfen?</h2>
        <div class="swap-grid">
            @foreach ($requests as $r)
                <article class="card swap-card{{ $r->answer === null ? ' todo-card todo-orange' : '' }}" data-swap="{{ $r->id }}">
                    <div class="swap-date"><b>{{ date_short($r->starts_at) }}</b> <span class="muted">{{ $time($r->starts_at) }} · {{ $r->title }}</span></div>
                    <p class="swap-what">{{ \App\Support\Avatar::forPerson($r->person_id, $r->person, 28, 'av-cell') }}<b>{{ $r->person }}</b> sucht Ersatz für <b>{{ $r->duty }}</b>.</p>
                    @if ($r->note)<p class="swap-note">«{{ $r->note }}»</p>@endif
                    <form method="post" action="{{ route('rota.swaps.take', $r->id) }}" class="swap-form" id="take-{{ $r->id }}">
                        @csrf
                        @if ($r->offers->isNotEmpty())
                            <label class="chk"><input type="checkbox" name="swap" value="1" data-swap-toggle> <span>Abtauschen: {{ $r->person }} übernimmt dafür einen Dienst von mir</span></label>
                            <label class="field" hidden data-swap-offer>Diesen Dienst gebe ich ab
                                <select name="offer">
                                    @foreach ($r->offers as $o)<option value="{{ $o->id }}">{{ date_short($o->starts_at) }}, {{ $time($o->starts_at) }} · {{ $o->title }}</option>@endforeach
                                </select>
                            </label>
                        @endif
                    </form>
                    <div class="swap-actions">
                        <button class="btn btn-dark" form="take-{{ $r->id }}">{!! Icon::svg('check', 15) !!}{{ $r->answer === 'no' ? 'Doch übernehmen' : 'Übernehmen' }}</button>
                        @if ($r->answer === 'no')
                            <span class="muted small">Du hast «Kann nicht» geantwortet.</span>
                        @else
                            <form method="post" action="{{ route('rota.swaps.decline', $r->id) }}">@csrf<button class="btn btn-light">Kann nicht</button></form>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @endif

    @foreach ([['Deine Anfragen', $mine, true], ['Weitere offene Anfragen', $others, false]] as [$title, $rows, $own])
        @if ($rows->isNotEmpty())
            <h2 class="swap-h">{{ $title }}</h2>
            <div class="swap-grid">
                @foreach ($rows as $r)
                    @php $dead = $r->declined >= $r->asked; @endphp
                    <article class="card swap-card{{ $own && $dead ? ' todo-card todo-orange' : '' }}">
                        <div class="swap-date"><b>{{ date_short($r->starts_at) }}</b> <span class="muted">{{ $time($r->starts_at) }} · {{ $r->title }}</span></div>
                        <p class="swap-what">@if ($own)Du suchst @else{{ \App\Support\Avatar::forPerson($r->person_id, $r->person, 28, 'av-cell') }}<b>{{ $r->person }}</b> sucht @endif Ersatz für <b>{{ $r->duty }}</b>.</p>
                        @if ($r->note)<p class="swap-note">«{{ $r->note }}»</p>@endif
                        <p class="muted small" style="margin:0">
                            {{ $r->asked === 1 ? '1 Person angefragt' : $r->asked.' Personen angefragt' }}{{ $r->declined ? ', '.$r->declined.($r->declined === 1 ? ' kann nicht' : ' können nicht') : '' }}.
                            @if ($own){{ $dead ? 'Bitte melde dich bei der Person, die den Dienstplan macht.' : 'Bis jemand übernimmt, bleibst du eingeteilt.' }}@endif
                        </p>
                        <div class="swap-actions">
                            <form method="post" action="{{ route('rota.swaps.cancel', $r->id) }}" onsubmit="return confirm('Anfrage zurückziehen? Die Einteilung bleibt bestehen.')">@csrf @method('delete')<button class="btn btn-light">Anfrage zurückziehen</button></form>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    @endforeach

    @if ($requests->isEmpty() && $mine->isEmpty() && $others->isEmpty())
        <div class="card pad empty">Im Moment sucht niemand Ersatz. Kannst du selbst an einem Dienst nicht? Tipp unter <a href="{{ route('rota.index', ['view' => 'mine']) }}">Meine Dienste</a> auf «Ersatz suchen».</div>
    @endif

    @if ($done->isNotEmpty())
        <h2 class="swap-h">Erledigt <small class="muted">letzte 30 Tage</small></h2>
        <ul class="card swap-done">
            @foreach ($done as $r)
                <li><span class="tag tag-open">{{ $r->status === 'swapped' ? 'abgetauscht' : 'übernommen' }}</span>
                    <span><b>{{ $r->taker ?: 'Jemand' }}</b> übernimmt {{ $r->duty }} von {{ $r->person }} am {{ date_short($r->starts_at) }}, {{ $time($r->starts_at) }}@if ($r->swapped_starts_at), dafür übernimmt {{ $r->person }} am {{ date_short($r->swapped_starts_at) }}, {{ $time($r->swapped_starts_at) }}@endif.</span></li>
            @endforeach
        </ul>
    @endif

    <script>
        document.querySelectorAll('[data-swap-toggle]').forEach((c) => {
            const box = c.closest('form').querySelector('[data-swap-offer]');
            const sync = () => { box.hidden = !c.checked; };
            c.addEventListener('change', sync); sync();
        });
    </script>
@endsection
