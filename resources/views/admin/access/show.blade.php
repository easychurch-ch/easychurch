@extends('layouts.app')
@php
    use App\Support\Avatar;
    use App\Support\Icon;
    $names = Gate::allows('people.read');
    $free = $groups->whereNotIn('id', $grants->pluck('gid')->filter());
@endphp

@section('title', $access->name)

@section('content')
    <a class="back" href="{{ route('admin.access-groups') }}">← Schliessgruppen</a>
    <div class="page-head"><h1>{{ $access->name }} <small>{{ implode(' · ', array_filter([$access->description, $people->count() === 1 ? '1 Person berechtigt' : $people->count().' Personen berechtigt'])) }}</small></h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <div class="detail-grid">
        <section class="card pad">
            <h2>Berechtigte Gruppen und Teams</h2>
            <ul class="list-plain">
                @forelse ($grants as $g)
                    <li>
                        <span class="grow">
                            @if (! $g->gid){{ $g->group_name }} <small class="text-warning">keine eindeutige Gruppe mit diesem Namen</small>
                            @else @if ($names)<a href="{{ route('people.groups.show', $g->gid) }}">{{ $g->current_name }}</a>@else{{ $g->current_name }}@endif
                                <small class="muted">{{ implode(' · ', array_filter([$g->is_team ? 'Team' : 'Gruppe', $g->include_subgroups && ! $canEdit ? 'mit Untergruppen' : null, $g->is_active ? null : 'inaktiv, niemand berechtigt'])) }}</small>@endif
                        </span>
                        @if ($canEdit)
                            @if ($g->gid)
                                @if ($g->include_subgroups || $g->has_children)<form method="post" action="{{ route('admin.access-groups.grant') }}">@csrf<input type="hidden" name="access_group_id" value="{{ $access->id }}"><input type="hidden" name="group_id" value="{{ $g->gid }}">
                                    <label class="check-inline"><input type="checkbox" name="include_subgroups" value="1" onchange="this.form.submit()" @checked($g->include_subgroups)> mit Untergruppen</label></form>@endif
                            @else
                                <form class="btn-row" method="post" action="{{ route('admin.access-groups.connect', $g->id) }}">@csrf<select name="group_id" required style="width:auto" aria-label="Gruppe für «{{ $g->group_name }}»">@include('admin.access._group-options', ['groups' => $free])</select><button class="btn btn-sm">Zuweisen</button></form>
                            @endif
                            <form method="post" action="{{ route('admin.access-groups.revoke', $g->id) }}">@csrf @method('delete')<button class="btn-link" style="color:var(--danger);padding:6px" title="Berechtigung entfernen" aria-label="Berechtigung von «{{ $g->current_name ?? $g->group_name }}» entfernen" data-confirm="«{{ $g->current_name ?? $g->group_name }}» die Berechtigung auf «{{ $access->name }}» entziehen?">{!! Icon::svg('trash', 16) !!}</button></form>
                        @endif
                    </li>
                @empty
                    <li class="muted">Noch niemand.</li>
                @endforelse
            </ul>
            @if ($canEdit)
                <form method="post" action="{{ route('admin.access-groups.grant') }}" class="mt">
                    @csrf<input type="hidden" name="access_group_id" value="{{ $access->id }}">
                    <label class="field">Gruppe oder Team berechtigen<select name="group_id" required>@include('admin.access._group-options', ['groups' => $free])</select></label>
                    <label class="check-inline"><input type="checkbox" name="include_subgroups" value="1"> auch Mitglieder der Untergruppen</label>
                    <div class="actions"><button class="btn btn-dark" type="submit">Berechtigen</button></div>
                </form>
            @endif
        </section>
        <section class="card pad">
            <h2>Berechtigte Personen</h2>
            @if (! $names)
                <p class="muted">{{ $people->count() }} Personen. Die Namen siehst du mit dem Recht, Personen anzusehen.</p>
            @else
                @forelse ($people as $p)
                    @php $n = trim("{$p->first_name} {$p->last_name}"); @endphp
                    <div class="room-person">{!! Avatar::forPerson($p->id, $n, 36) !!}<span><a href="{{ route('people.show', $p->id) }}">{{ $n }}</a> <small class="muted">{{ implode(', ', $p->groups) }}</small></span></div>
                @empty
                    <p class="muted">Zurzeit niemand.</p>
                @endforelse
            @endif
        </section>
        @if ($canEdit)
            <section class="card pad">
                <h2>Bearbeiten</h2>
                <form method="post" action="{{ route('admin.access-groups.update', $access->id) }}">
                    @csrf @method('put')
                    @include('admin.access._fields')
                    <div class="actions"><button class="btn btn-dark" type="submit">Speichern</button></div>
                </form>
                <form class="mt" method="post" action="{{ route('admin.access-groups.destroy', $access->id) }}">@csrf @method('delete')<button class="btn-link" data-confirm="Schliessgruppe «{{ $access->name }}» mit allen Berechtigungen löschen?">Schliessgruppe löschen</button></form>
            </section>
        @endif
    </div>
@endsection
