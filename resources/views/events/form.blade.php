@extends('layouts.app')
@php
    use App\Support\Icon;
    $ev = $event;
    $start = $ev ? dt($ev->starts_at) : null;
    $end = $ev && $ev->ends_at ? dt($ev->ends_at) : $start;
    $o = fn ($k, $d = '') => old($k, $d);
@endphp

@section('title', $ev ? 'Termin bearbeiten' : 'Termin erfassen')

@section('content')
    <div class="page-head"><h1>{{ $ev ? 'Termin bearbeiten' : 'Termin erfassen' }}</h1></div>
    @if ($errors->any())
        <div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif
    <form class="card form-card" method="post" action="{{ $ev ? route('events.update', $ev->id) : route('events.store') }}" @unless ($ev) data-new-event @endunless>
        @csrf
        @if ($ev) @method('put') @endif
        <div class="form-grid">
            <div class="form-row wide"><label for="e-title">Titel *</label><input id="e-title" name="title" value="{{ $o('title', $ev->title ?? '') }}" required maxlength="255"></div>
            <div class="form-row"><label for="e-group">Termingruppe</label>
                <select id="e-group" name="group_id"><option value="">–</option>
                    @foreach ($groups as $g)<option value="{{ $g->id }}" data-publish="{{ (int) $g->publish_default }}" @selected($o('group_id', $ev->group_id ?? '') === $g->id)>{{ $g->name }}</option>@endforeach
                </select></div>
            <div class="form-row"><label for="e-loc">Ort</label><input id="e-loc" name="location" value="{{ $o('location', $ev->location ?? '') }}"></div>
            <div class="form-row"><label for="e-date">Datum *</label><input id="e-date" type="date" name="date" value="{{ $o('date', $start?->format('Y-m-d') ?? ($date ?: today()->format('Y-m-d'))) }}" required></div>
            <div class="form-row"><label for="e-date2">Bis Datum</label><input id="e-date2" type="date" name="end_date" value="{{ $o('end_date', $end && $start && ! $end->isSameDay($start) ? $end->format('Y-m-d') : '') }}"></div>
            <div class="form-row two">
                <div><label for="e-start">Von</label><input id="e-start" type="time" name="start" value="{{ $o('start', $start?->format('H:i') ?? '19:00') }}"></div>
                <div><label for="e-end">Bis</label><input id="e-end" type="time" name="end" value="{{ $o('end', $end?->format('H:i') ?? '21:00') }}"></div>
            </div>
            <div class="form-row">
                <label class="check-inline"><input type="checkbox" name="all_day" value="1" @checked($o('all_day', $ev->all_day ?? false))> Ganztägig</label>
                <label class="check-inline"><input type="checkbox" name="is_published" value="1" @checked($o('is_published', $ev ? $ev->is_published : ($groups->firstWhere('id', $o('group_id', ''))->publish_default ?? false)))> {!! Icon::svg('globe', 13) !!} Auf der Webseite publizieren</label>
                <span class="hint">Vorbelegt nach der Termingruppe; hier für diesen Termin übersteuerbar.</span>
            </div>
            <div class="form-row wide"><label for="e-desc">Beschreibung</label><textarea id="e-desc" name="description" rows="3">{{ $o('description', $ev->description ?? '') }}</textarea></div>
        </div>
        <div class="form-actions">
            <a class="btn btn-light" href="{{ route('events.index', $start ? ['m' => $start->format('Y-m')] : []) }}">Abbrechen</a>
            <button class="btn btn-dark" type="submit">Speichern</button>
        </div>
    </form>
    @if ($ev)
        <form method="post" action="{{ route('events.destroy', $ev->id) }}" class="mt">
            @csrf @method('delete')
            <button class="btn btn-danger" type="submit" data-confirm="Termin wirklich löschen?">{!! Icon::svg('trash', 15) !!}Löschen</button>
        </form>
    @endif

    <script>
        // Neuer Termin: Haken „publizieren“ folgt der Standardvorgabe der gewählten Termingruppe (danach frei änderbar)
        (() => {
            const f = document.querySelector('[data-new-event]'); if (!f) return;
            const sel = f.querySelector('[name=group_id]'), cb = f.querySelector('[name=is_published]');
            sel.addEventListener('change', () => { cb.checked = sel.selectedOptions[0]?.dataset.publish === '1'; });
        })();
    </script>
@endsection
