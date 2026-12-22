@extends('layouts.app')
@php
    use App\Support\Icon;
    $d = $duty;
    $val = fn ($f, $default = '') => old($f, $d->{$f} ?? $default);
    $chosenT = old('groups', $chosenTeams);
    $chosenE = old('event_groups', $chosenEventGroups);
@endphp

@section('title', $d ? $d->name : 'Neuer Dienst')

@section('content')
    <a class="back" href="{{ route('rota.duties') }}">← Alle Dienste</a>
    <div class="page-head"><h1>{{ $d ? $d->name : 'Neuer Dienst' }}@if ($d) <small>{{ $candidates }} Personen vorgesehen</small>@endif</h1></div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="pf">
        <div class="pf-main stack">
            <form method="post" action="{{ $d ? route('rota.duties.update', $d->id) : route('rota.duties.store') }}" class="stack" id="duty-form">
                @csrf
                @if ($d) @method('put') @endif

                <section class="card pf-section">
                    <h2><span class="pf-ic">{!! Icon::svg('list', 16) !!}</span>Dienst</h2>
                    <div class="pf-grid">
                        <label class="field pf-2">Name *
                            <input type="text" name="name" value="{{ $val('name') }}" required maxlength="120" @if (! $d) autofocus @endif>
                        </label>
                        <label class="field pf-1">Reihenfolge<input type="number" name="sort_order" value="{{ $val('sort_order', 0) }}" min="0" max="9999"><span class="hint">Kleinere Zahl = weiter oben (Einteilen, Exporte).</span></label>
                        <label class="field pf-1">Personen pro Termin<input type="number" name="people_needed" value="{{ $val('people_needed', 1) }}" min="0" max="20"><span class="hint">So viele teilt die Automatik ein; 0 = nicht automatisch.</span></label>
                        <label class="field pf-4">Beschreibung
                            <textarea name="description" rows="2" maxlength="1000" placeholder="Was gehört zu diesem Dienst?">{{ $val('description') }}</textarea>
                        </label>
                    </div>
                </section>

                <section class="card pf-section">
                    <h2><span class="pf-ic">{!! Icon::svg('users', 16) !!}</span>Teams</h2>
                    <p class="hint" style="margin-bottom:10px">Die Mitglieder der gewählten Teams (samt Untergruppen) stehen beim Einteilen zur Auswahl. Teams sind <a href="{{ route('people.groups') }}">Gruppen</a> mit dem Kennzeichen «Team».</p>
                    <div class="pf-checks">
                        @forelse ($teams as $t)
                            <label class="chk"><input type="checkbox" name="groups[]" value="{{ $t->id }}" @checked(in_array($t->id, $chosenT, true))> <span>{{ $t->name }} <small class="muted">{{ $t->members }} Mitglieder{{ $t->parent ? ' · '.$t->parent : '' }}</small></span></label>
                        @empty
                            <span class="muted">Noch keine Gruppe ist als Team gekennzeichnet.</span>
                        @endforelse
                    </div>
                </section>

                <section class="card pf-section">
                    <h2><span class="pf-ic">{!! Icon::svg('check', 16) !!}</span>Konsensus (Verfügbarkeit)</h2>
                    <label class="chk"><input type="checkbox" name="allow_consensus" value="1" @checked(old('allow_consensus', $d->allow_consensus ?? false))> <span><b>Mitarbeiter melden ihre Verfügbarkeit</b><span class="hint">Die Vorgesehenen geben unter Dienstplan → Verfügbarkeit pro Termin Ja / Vielleicht / Nein an; beim Einteilen erscheinen die Antworten farbig.</span></span></label>
                    <label class="field" style="margin-top:10px">Hinweis für die Mitarbeiter
                        <textarea name="consensus_description" rows="2" maxlength="1000" placeholder="z. B. Vor allem Termine, die nicht gehen, mit «Nein» markieren.">{{ old('consensus_description', $d->consensus_description ?? '') }}</textarea>
                    </label>
                </section>

                <section class="card pf-section">
                    <h2><span class="pf-ic">{!! Icon::svg('cal', 16) !!}</span>Standardmässig bei diesen Termingruppen</h2>
                    <p class="hint" style="margin-bottom:10px">Bei Terminen dieser Gruppen erscheint der Dienst automatisch. Bei einzelnen Terminen lässt er sich abwählen, bei anderen ad hoc ergänzen.</p>
                    <div class="pf-checks">
                        @foreach ($eventGroups as $g)
                            <label class="chk"><input type="checkbox" name="event_groups[]" value="{{ $g->id }}" @checked(in_array($g->id, $chosenE, true))> <span><i class="dot" style="{{ \App\Support\ColorTone::css($g->color) }}"></i>{{ $g->name }}@if (! $g->has_rota) <small class="muted">(Dienste nicht standardmässig)</small>@endif</span></label>
                        @endforeach
                    </div>
                </section>

                <div class="actions"><button class="btn btn-primary" type="submit">Speichern</button>
                    @if ($d)<button class="btn-link" style="color:var(--danger)" form="duty-delete" data-confirm="Dienst «{{ $d->name }}» wirklich löschen?">Dienst löschen</button>@endif
                </div>
            </form>
            @if ($d)<form id="duty-delete" method="post" action="{{ route('rota.duties.destroy', $d->id) }}">@csrf @method('delete')</form>@endif

            @if ($d)
                @foreach ([['include', 'Direkt zugeteilte Personen', 'Personen ohne Team – oder zusätzlich zu den Teams.', $included, 'person'], ['exclude', 'Ausgeschlossene Personen', 'Mitglieder der Teams, die in diesem Dienst nicht eingeteilt werden sollen.', $excluded, 'x']] as [$mode, $title, $hint, $rows, $ic])
                    <section class="card pf-section">
                        <h2><span class="pf-ic">{!! Icon::svg($ic === 'x' ? 'lock' : 'person', 16) !!}</span>{{ $title }} <small class="muted">{{ $rows->count() }}</small></h2>
                        <p class="hint" style="margin-bottom:10px">{{ $hint }}</p>
                        <form method="post" action="{{ route('rota.duties.people.add', $d->id) }}" class="inline" style="margin-bottom:12px">
                            @csrf<input type="hidden" name="mode" value="{{ $mode }}">
                            <div class="picker" data-person-picker data-submit data-url="{{ route('people.lookup') }}" style="flex:1;max-width:360px">
                                <input type="search" placeholder="Person suchen …" aria-label="Person suchen" autocomplete="off">
                                <input type="hidden" name="person_id">
                                <ul class="picker-list" hidden></ul>
                            </div>
                        </form>
                        <div class="chips">
                            @forelse ($rows as $p)
                                <span class="chip has-av">{{ \App\Support\Avatar::forPerson($p->id, $p->first_name.' '.$p->last_name, 22) }}{{ $p->first_name }} {{ $p->last_name }}
                                    <form method="post" action="{{ route('rota.duties.people.remove', [$d->id, $p->id]) }}">@csrf @method('delete')<button class="chip-x" aria-label="Entfernen">×</button></form>
                                </span>
                            @empty
                                <span class="muted">Keine.</span>
                            @endforelse
                        </div>
                    </section>
                @endforeach
            @endif
        </div>
    </div>
@endsection
