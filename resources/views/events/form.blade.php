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
            <fieldset class="form-row wide rota-box" data-rota>
                <legend>{!! Icon::svg('list', 14) !!} Dienste für diesen Termin</legend>
                @php $mode = $o('rota_mode', $rotaMode); @endphp
                <div class="rota-modes">
                    <label class="check-inline"><input type="radio" name="rota_mode" value="default" @checked($mode === 'default')> Wie Termingruppe <small class="muted" data-rota-default></small></label>
                    <label class="check-inline"><input type="radio" name="rota_mode" value="on" @checked($mode === 'on')> Dienste planen</label>
                    <label class="check-inline"><input type="radio" name="rota_mode" value="off" @checked($mode === 'off')> Keine Dienste</label>
                </div>
                <div class="rota-duties" data-rota-duties>
                    @foreach ($duties as $d)
                        <label class="chk" data-groups="{{ implode(',', $dutyGroups[$d->id] ?? []) }}">
                            <input type="checkbox" name="duties[]" value="{{ $d->id }}" @checked(in_array($d->id, $o('duties', $rotaChosen), true))>
                            <span>{{ $d->name }}@if (in_array($d->id, $withSlots, true)) <small class="muted">(eingeteilt)</small>@endif</span>
                        </label>
                    @endforeach
                </div>
                <span class="hint">Mit Diensten erscheint der Termin in der Planungsansicht «Einteilen». Die Auswahl folgt den Standard-Diensten der Termingruppe; hier lässt sie sich für diesen Termin abwählen oder ad hoc ergänzen.</span>
            </fieldset>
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
    <script>
        // Dienste: bei Wechsel der Termingruppe die Standard-Dienste vorwählen; Bereich ausgrauen bei «Keine Dienste»
        (() => {
            const f = document.querySelector('form.form-card'); const box = f && f.querySelector('[data-rota]'); if (!box) return;
            const sel = f.querySelector('[name=group_id]');
            const hasRota = @json($groupRota);
            const modes = box.querySelectorAll('[name=rota_mode]'), list = box.querySelector('[data-rota-duties]'), info = box.querySelector('[data-rota-default]');
            const mode = () => box.querySelector('[name=rota_mode]:checked').value;
            const refresh = () => {
                const g = sel.value, on = hasRota[g] === true;
                info.textContent = '(' + (on ? 'Dienste: ja' : 'Dienste: nein') + ')';
                list.style.opacity = mode() === 'off' ? .4 : 1;
                list.querySelectorAll('input').forEach((i) => (i.disabled = mode() === 'off'));
            };
            const preselect = () => list.querySelectorAll('label').forEach((l) => { l.querySelector('input').checked = (l.dataset.groups || '').split(',').includes(sel.value); });
            sel.addEventListener('change', () => { preselect(); refresh(); });
            modes.forEach((m) => m.addEventListener('change', refresh));
            refresh();
        })();
    </script>
@endsection
