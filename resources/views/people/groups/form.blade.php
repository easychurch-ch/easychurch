@extends('layouts.app')
@php
    use App\Support\Icon;
    $g = $group;
    $edit = Gate::allows('people.groups');
    $val = fn ($f, $d = '') => old($f, $g->{$f} ?? $d);
@endphp

@section('title', $g ? $g->name : 'Neue Gruppe')

@section('content')
    <a class="back" href="{{ route('people.groups', $g && $g->parent_id ? ['parent' => $g->parent_id] : []) }}">← Gruppen</a>
    <div class="page-head">
        <h1>{{ $g ? $g->name : 'Neue Gruppe' }} @if ($g && $g->is_team)<small>Team</small>@endif</h1>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="pf">
        <div class="pf-main stack">
            <form method="post" action="{{ $g ? route('people.groups.update', $g->id) : route('people.groups.store') }}" class="card pf-section">
                @csrf
                @if ($g) @method('put') @endif
                <h2><span class="pf-ic">{!! Icon::svg('users', 16) !!}</span>Gruppe</h2>
                <fieldset class="pf-grid" style="border:0;padding:0;margin:0" @disabled(! $edit)>
                    <label class="field pf-2">Name *
                        <input type="text" name="name" value="{{ $val('name') }}" required maxlength="120" @if (! $g) autofocus @endif>
                    </label>
                    <label class="field pf-2">Übergeordnete Gruppe
                        <select name="parent_id">
                            <option value="">– oberste Gruppe –</option>
                            @foreach ($parents as $p)<option value="{{ $p->id }}" @selected($val('parent_id') === $p->id)>{{ $p->name }}</option>@endforeach
                        </select>
                    </label>
                    <label class="field pf-4">Beschreibung
                        <textarea name="description" rows="2" maxlength="2000">{{ $val('description') }}</textarea>
                    </label>
                    <label class="chk pf-2"><input type="checkbox" name="is_team" value="1" @checked((bool) $val('is_team', false))> <span><b>Ist ein Team</b><span class="hint">Kann im Dienstplan einem Dienst zugeteilt werden.</span></span></label>
                    <label class="chk pf-2"><input type="checkbox" name="is_small_group" value="1" @checked((bool) $val('is_small_group', false))> <span><b>Ist eine Kleingruppe</b><span class="hint">Erscheint unter «Kleingruppen» und in der Gruppenauswahl bei den Personen.</span></span></label>
                    <label class="chk pf-2"><input type="checkbox" name="is_active" value="1" @checked((bool) $val('is_active', true))> <span><b>Aktiv</b></span></label>
                </fieldset>
                @if ($edit)
                    <div class="actions"><button class="btn btn-primary" type="submit">Speichern</button>
                        @if ($g)<button class="btn-link" style="color:var(--danger)" form="group-delete" data-confirm="Gruppe «{{ $g->name }}» wirklich löschen? Die Mitglieder bleiben als Personen erhalten.">Gruppe löschen</button>@endif
                    </div>
                @endif
            </form>
            @if ($g && $edit)
                <form id="group-delete" method="post" action="{{ route('people.groups.destroy', $g->id) }}">@csrf @method('delete')</form>
            @endif

            @if ($g)
                <section class="card pf-section">
                    <h2><span class="pf-ic">{!! Icon::svg('person', 16) !!}</span>Mitglieder <small class="muted">{{ $members->count() }}</small></h2>
                    @if ($edit)
                        <form method="post" action="{{ route('people.groups.members.add', $g->id) }}" class="inline" style="gap:8px;margin-bottom:12px;align-items:flex-start">
                            @csrf
                            <div class="picker" data-person-picker data-url="{{ route('people.lookup') }}" style="flex:1;max-width:360px">
                                <input type="search" placeholder="Person suchen und hinzufügen …" aria-label="Person suchen" autocomplete="off">
                                <input type="hidden" name="person_id">
                                <ul class="picker-list" hidden></ul>
                            </div>
                            <select name="role" aria-label="Rolle"><option value="member">Mitglied</option><option value="leader">Leiter</option></select>
                            <button class="btn btn-dark">Hinzufügen</button>
                        </form>
                    @endif
                    <div class="chips">
                        @forelse ($members as $m)
                            <span class="chip {{ $m->role === 'leader' ? 'leader' : '' }}">
                                <a href="{{ route('people.show', $m->id) }}">{{ $m->first_name }} {{ $m->last_name }}</a>
                                @if ($m->role === 'leader')<small class="muted">Leiter</small>@endif
                                @if ($edit)
                                    <form method="post" action="{{ route('people.groups.members.role', [$g->id, $m->id]) }}">@csrf @method('put')<input type="hidden" name="role" value="{{ $m->role === 'leader' ? 'member' : 'leader' }}"><button class="chip-x" title="{{ $m->role === 'leader' ? 'Zum Mitglied machen' : 'Zum Leiter machen' }}" aria-label="Rolle wechseln">★</button></form>
                                    <form method="post" action="{{ route('people.groups.members.remove', [$g->id, $m->id]) }}">@csrf @method('delete')<button class="chip-x" aria-label="Entfernen" title="Aus der Gruppe entfernen">×</button></form>
                                @endif
                            </span>
                        @empty
                            <span class="muted">Noch keine Mitglieder.</span>
                        @endforelse
                    </div>
                </section>
            @endif
        </div>

        @if ($g)
            <aside class="pf-side stack">
                <div class="card pad">
                    <h3 style="margin-top:0">Untergruppen</h3>
                    @forelse ($children as $c)<div><a href="{{ route('people.groups.show', $c->id) }}">{{ $c->name }}</a></div>@empty<span class="muted">Keine.</span>@endforelse
                </div>
                <div class="card pad">
                    <h3 style="margin-top:0">Dienste</h3>
                    @forelse ($duties as $d)<div><a href="{{ route('rota.duties.edit', $d->id) }}">{{ $d->name }}</a></div>@empty<span class="muted">Keinem Dienst zugeteilt.</span>@endforelse
                </div>
            </aside>
        @endif
    </div>
@endsection
