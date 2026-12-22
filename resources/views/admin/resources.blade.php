@extends('layouts.app')

@php $isRoom = $kind === 'room'; @endphp
@section('title', $isRoom ? 'Räume' : 'Material')

@section('content')
    <h1>{{ $isRoom ? 'Räume' : 'Material' }}</h1>
    <p class="muted" style="margin-bottom:16px">{{ $isRoom ? 'Räume, die' : 'Geräte und Gegenstände, die' }} reserviert werden können. Mit Reservationen werden sie nur deaktiviert.</p>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <div class="admin-grid">
        <section class="card table-wrap">
            <table class="table compact"><tbody>
            @foreach ($resources as $r)
                <tr><td>
                    <form method="post" action="{{ route('admin.resources.save') }}" class="inline" style="width:100%">
                        @csrf<input type="hidden" name="id" value="{{ $r->id }}">
                        <input type="color" name="color" value="{{ $r->color }}" style="width:44px;padding:2px" aria-label="Farbe">
                        <input name="name" value="{{ $r->name }}" required style="flex:1;min-width:140px" aria-label="Name">
                        <select name="group_id" class="inline-select" aria-label="Gruppe"><option value="">ohne Gruppe</option>@foreach ($groups as $g)<option value="{{ $g->id }}" @selected($r->group_id === $g->id)>{{ $g->name }}</option>@endforeach</select>
                        <select name="kind" class="inline-select" aria-label="Art"><option value="room" @selected($isRoom)>Raum</option><option value="material" @selected(! $isRoom)>Material</option></select>
                        <input name="floor" value="{{ $r->floor }}" list="floors" placeholder="Geschoss" style="width:130px" aria-label="Geschoss">
                        <input type="{{ $isRoom ? 'number' : 'hidden' }}" name="capacity" value="{{ $r->capacity }}" placeholder="Plätze" style="width:80px" aria-label="Plätze">
                        <input type="number" name="sort_order" value="{{ $r->sort_order }}" style="width:70px" aria-label="Reihenfolge">
                        <label class="check-inline"><input type="checkbox" name="is_active" value="1" @checked($r->is_active)> aktiv</label>
                        <span class="muted small">{{ $r->n }} Res.</span>
                        <button class="btn btn-light btn-xs">Speichern</button>
                    </form>
                    <form method="post" action="{{ route('admin.resources.destroy', $r->id) }}" class="inline">@csrf @method('delete')<button class="btn-link" data-confirm="«{{ $r->name }}» entfernen?">Entfernen</button></form>
                </td></tr>
            @endforeach
            @if ($resources->isEmpty())<tr><td class="empty">{{ $isRoom ? 'Noch keine Räume.' : 'Noch kein Material.' }}</td></tr>@endif
            </tbody></table>
        </section>
        <div>
            <section class="card pad">
                <h2 class="h2">{{ $isRoom ? 'Neuer Raum' : 'Neues Material' }}</h2>
                <form method="post" action="{{ route('admin.resources.save') }}">
                    @csrf
                    <div class="form-grid">
                        <div class="form-row"><label>Name *</label><input name="name" required></div>
                        <div class="form-row"><label>Farbe</label><input type="color" name="color" value="#3281be"></div>
                        <div class="form-row"><label>Gruppe</label><select name="group_id"><option value="">ohne Gruppe</option>@foreach ($groups as $g)<option value="{{ $g->id }}">{{ $g->name }}</option>@endforeach</select></div>
                        @if ($isRoom)<div class="form-row"><label>Plätze</label><input type="number" name="capacity" min="0"></div>@endif
                        <div class="form-row"><label>Geschoss</label><input name="floor" list="floors" placeholder="z. B. Erdgeschoss" maxlength="40"></div>
                    </div>
                    <input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="is_active" value="1">
                    <div class="form-actions start"><button class="btn btn-dark">Anlegen</button></div>
                </form>
            </section>
            <section class="card pad mt">
                <h2 class="h2">Gruppen</h2>
                <ul class="team-list">@foreach ($groups as $g)<li>{{ $g->name }}<form class="inline" method="post" action="{{ route('admin.resource-groups.destroy', $g->id) }}">@csrf @method('delete')<button class="slot-x" data-confirm="Gruppe «{{ $g->name }}» löschen?" aria-label="Entfernen">×</button></form></li>@endforeach</ul>
                <form class="btn-row" method="post" action="{{ route('admin.resource-groups.save') }}">@csrf<input name="name" placeholder="Neue Gruppe, z. B. {{ $isRoom ? 'Räume' : 'Technik' }}" class="grow" required><button class="btn btn-dark btn-sm">Hinzufügen</button></form>
            </section>
        </div>
    </div>
    <datalist id="floors"><option value="Obergeschoss"><option value="Erdgeschoss"><option value="Untergeschoss"></datalist>
@endsection
