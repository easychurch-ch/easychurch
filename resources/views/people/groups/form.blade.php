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
                    <label class="chk pf-4"><input type="checkbox" name="is_active" value="1" @checked((bool) $val('is_active', true))> <span><b>Aktiv</b></span></label>
                </fieldset>
                @if ($edit)
                    <div class="actions"><button class="btn btn-primary" type="submit">Speichern</button>
                        @if ($g)<button class="btn-link" type="submit" style="color:var(--danger);margin-left:auto;padding:6px" form="group-delete" title="Gruppe löschen" aria-label="Gruppe löschen" data-confirm="Gruppe «{{ $g->name }}» wirklich löschen? Die Mitglieder bleiben als Personen erhalten.">{!! Icon::svg('trash', 18) !!}</button>@endif
                    </div>
                @endif
            </form>
            @if ($g && $edit)
                <form id="group-delete" method="post" action="{{ route('people.groups.destroy', $g->id) }}">@csrf @method('delete')</form>
            @endif

            @if ($g)
                @include('people.groups._members', ['g' => $g, 'members' => $members, 'edit' => $manage, 'full' => $edit, 'pending' => $pending, 'hints' => $hints, 'leadTitle' => $g->is_team ? 'Teamleitung' : 'Gruppenleitung', 'r' => ['add' => 'people.groups.members.add', 'role' => 'people.groups.members.role', 'remove' => 'people.groups.members.remove', 'emails' => 'people.groups.emails']])
            @endif
        </div>

        @if ($g)
            <aside class="pf-side stack">
                <div class="card pad">
                    <h3 style="margin-top:0">Untergruppen</h3>
                    @forelse ($children as $c)<div><a href="{{ route('people.groups.show', $c->id) }}">{{ $c->name }}</a></div>@empty<span class="muted">Keine.</span>@endforelse
                </div>
                @php
                    $canSet = Gate::allows('people.groups.roles');
                    $canWish = ! $canSet && $edit;
                    $s = ['is_role' => (bool) $g->is_role, 'is_team' => (bool) $g->is_team, 'grants_level' => $g->grants_level];
                @endphp
                <div class="card pad">
                    <h3 style="margin-top:0">Erweitert</h3>
                    <form method="post" action="{{ route('people.groups.advanced', $g->id) }}" class="stack" style="gap:10px">
                        @csrf @method('put')
                        <fieldset style="border:0;padding:0;margin:0;display:grid;gap:10px" @disabled(! $canSet && ! $canWish)>
                            <label class="chk"><input type="checkbox" name="is_role" value="1" @checked($s['is_role'])> <span><b>Ist eine Rolle</b><span class="hint">Erscheint unter Rollen &amp; Rechte → Spezialrechte.</span></span></label>
                            <label class="chk"><input type="checkbox" name="is_team" value="1" @checked($s['is_team'])> <span><b>Ist ein Team</b><span class="hint">Kann im Dienstplan einem Dienst zugeteilt werden.</span></span></label>
                            <label class="field">Basisrolle der Gruppe
                                <select name="grants_level">
                                    <option value="">– keine –</option>
                                    @foreach (\App\Support\LevelMatrix::baseRoles() as $lv)
                                        <option value="{{ $lv }}" @selected(($s['grants_level'] ?? '') === $lv)>{{ __("tier.level.$lv") }}</option>
                                    @endforeach
                                </select>
                                <span class="hint">Mitglieder erhalten die Rechte dieser Standardrolle laut Matrix (nur bei «Ist eine Rolle»).</span>
                            </label>
                        </fieldset>
                        @if ($canSet)
                            <div><button class="btn btn-primary" type="submit">Speichern</button></div>
                        @elseif ($canWish)
                            <div><button class="btn" type="submit">Änderung wünschen</button></div>
                            <p class="hint" style="margin:0">Ändern darf nur die Systemadministration. Dein Wunsch wird dort freigegeben oder abgelehnt.</p>
                        @else
                            <p class="hint" style="margin:0">Das legt die Systemadministration fest.</p>
                        @endif
                    </form>
                    @if ($changeRequest)
                        <div class="alert" style="margin-top:12px;font-size:13px">
                            Offener Wunsch {{ $changeRequest->by ? "von ".$changeRequest->by : "" }}: @include('people.groups._settings', ['s' => $changeRequest->changes])
                            @if ($canSet)
                                <div class="actions" style="margin-top:8px">
                                    <form method="post" action="{{ route('people.groups.changes.approve', $changeRequest->id) }}">@csrf <button class="btn btn-dark">Freigeben</button></form>
                                    <form method="post" action="{{ route('people.groups.changes.reject', $changeRequest->id) }}">@csrf <button class="btn">Ablehnen</button></form>
                                </div>
                            @else
                                <div class="muted">Wartet auf die Freigabe der Systemadministration.</div>
                            @endif
                        </div>
                    @endif
                </div>
                <div class="card pad">
                    <h3 style="margin-top:0">Dienste</h3>
                    @forelse ($duties as $d)<div><a href="{{ route('rota.duties.edit', $d->id) }}">{{ $d->name }}</a></div>@empty<span class="muted">Keinem Dienst zugeteilt.</span>@endforelse
                </div>
                @if (\App\Modules\Access\AccessGroups::ready() && (Gate::allows('reservations.resources') || (auth()->user()->hasTier('staff') && \App\Support\Permissions::can(auth()->user(), 'menu.admin.access-groups'))))@include('people.groups._access')@endif
            </aside>
        @endif
    </div>
@endsection
