@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Terminfinder')

@section('content')
    <div class="page-head">
        <h1>Termin finden <small>Gemeinsam den passenden Termin finden</small></h1>
        <div class="page-actions"><a class="btn btn-dark" href="{{ route('finder.index', ['new' => 1]) }}">{!! Icon::svg('plus', 15) !!}Neue Umfrage</a></div>
    </div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    @if ($isNew)
        <form class="card form-card mb" method="post" action="{{ route('finder.store') }}">
            @csrf
            <h2 class="h2">Neue Umfrage</h2>
            <div class="form-grid">
                <div class="form-row wide"><label for="pf-title">Titel *</label><input id="pf-title" name="title" value="{{ old('title') }}" required placeholder="z. B. Leitungssitzung"></div>
                <div class="form-row"><label for="pf-loc">Ort</label><input id="pf-loc" name="location" value="{{ old('location') }}"></div>
                <div class="form-row"><label for="pf-dead">Antworten bis</label><input id="pf-dead" type="date" name="deadline" value="{{ old('deadline') }}"></div>
                <div class="form-row wide"><label for="pf-desc">Beschreibung</label><textarea id="pf-desc" name="description" rows="2">{{ old('description') }}</textarea></div>
            </div>
            <fieldset><legend>Terminvorschläge (mindestens zwei)</legend>
                <div id="poll-opts">
                    @for ($i = 0; $i < 3; $i++)
                        <div class="opt-row"><input type="date" name="opt_date[]" aria-label="Datum"><input type="time" name="opt_time[]" value="19:30" aria-label="Beginn"><span class="muted">bis</span><input type="time" name="opt_end[]" aria-label="Ende"></div>
                    @endfor
                </div>
                <button type="button" class="btn btn-light btn-sm" data-add-option>{!! Icon::svg('plus', 13) !!}Weiterer Vorschlag</button>
            </fieldset>
            <div class="form-actions"><a class="btn btn-light" href="{{ route('finder.index') }}">Abbrechen</a><button class="btn btn-dark">Umfrage erstellen</button></div>
        </form>
    @endif

    <div class="poll-grid">
        @foreach ($polls as $p)
            @php $open = $p->status === 'open'; @endphp
            <a class="card poll-card{{ $open ? '' : ' closed' }}" href="{{ route('finder.index', ['poll' => $p->id]) }}">
                <div class="poll-top"><span class="tag {{ $open ? 'tag-open' : '' }}">{{ $open ? 'offen' : 'abgeschlossen' }}</span>@if ($open && ! $p->my_votes)<span class="badge" title="Noch nicht beantwortet">!</span>@endif</div>
                <h3>{{ $p->title }}</h3>
                @if ($p->description)<p class="muted small">{{ \Illuminate\Support\Str::limit($p->description, 120) }}</p>@endif
                <div class="poll-meta">
                    <span>{!! Icon::svg('cal', 13) !!}{{ $p->n_options }} Vorschläge</span>
                    <span>{!! Icon::svg('users', 13) !!}{{ $p->n_people }} Antworten</span>
                    @if ($p->deadline && $open)<span>{!! Icon::svg('clock', 13) !!}bis {{ dt($p->deadline)->format('d.m.') }}</span>@endif
                </div>
                <div class="muted small">von {{ $p->author ?? '–' }}</div>
            </a>
        @endforeach
        @if ($polls->isEmpty())<section class="card pad"><p class="muted">Noch keine Umfragen. Mit «Neue Umfrage» schlägst du mehrere Termine vor; alle Angemeldeten können dann zu- oder absagen.</p></section>@endif
    </div>
@endsection
