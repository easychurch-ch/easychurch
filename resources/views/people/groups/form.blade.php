@extends('layouts.app')
@php
    use App\Support\Icon;
    $g = $group;
    $edit = Gate::allows('people.groups');
    $val = fn ($f, $d = '') => old($f, $g->{$f} ?? $d);
@endphp

@section('title', $g ? $g->name : 'Neue Gruppe')

@section('content')
    <a class="back" href="{{ Gate::allows('people.read') ? route('people.groups', $g && $g->parent_id ? ['parent' => $g->parent_id] : []) : route('people.groups.mine') }}">← {{ Gate::allows('people.read') ? 'Gruppen' : 'Meine Gruppen' }}</a>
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
                    @if (auth()->user()->tier === 'admin')
                        <label class="chk pf-4"><input type="checkbox" name="is_role" value="1" @checked((bool) $val('is_role', false))> <span><b>Ist eine Rolle (Spezialrechte)</b><span class="hint">Die Gruppe erscheint unter Rollen &amp; Rechte → Spezialrechte; dort legst du fest, was ihre Mitglieder zusätzlich dürfen.</span></span></label>
                        <label class="field pf-4">Basisrolle der Gruppe
                            <select name="grants_level">
                                <option value="">– keine –</option>
                                @foreach (\App\Support\LevelMatrix::baseRoles() as $lv)
                                    <option value="{{ $lv }}" @selected($val('grants_level', '') === $lv)>{{ __("tier.level.$lv") }}</option>
                                @endforeach
                            </select>
                            <span class="hint">Ausgangslage: Mitglieder erhalten die Rechte dieser Standardrolle (inkl. aller Rollen links davon) laut Matrix. Einzelne Zusatzrechte stellst du unter Spezialrechte ein.</span>
                        </label>
                    @elseif ($g && $g->is_role)
                        <p class="hint pf-4">Diese Gruppe ist eine Rolle @if ($g->grants_level) (Basisrolle «{{ __("tier.level.{$g->grants_level}") }}»)@endif – nur ein Administrator kann das ändern.</p>
                    @endif
                    <label class="chk pf-2"><input type="checkbox" name="is_team" value="1" @checked((bool) $val('is_team', false))> <span><b>Ist ein Team</b><span class="hint">Kann im Dienstplan einem Dienst zugeteilt werden.</span></span></label>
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
                @include('people.groups._members', ['g' => $g, 'members' => $members, 'edit' => $manage, 'full' => $edit, 'pending' => $pending, 'r' => ['add' => 'people.groups.members.add', 'role' => 'people.groups.members.role', 'remove' => 'people.groups.members.remove']])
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
