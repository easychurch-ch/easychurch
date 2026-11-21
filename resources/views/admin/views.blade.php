@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Ansichten')

@section('content')
    <div class="page-head"><h1>Ansichten <small>Systemadministration</small></h1></div>
    <p class="muted" style="margin-bottom:16px">Benutzer speichern Spalten, Filter und Sortierung einer Liste als Ansicht. Für alle sichtbar wird eine Ansicht erst, wenn du sie hier bewilligst. Namen: <em>Gegenstand – Zweck</em>, pro Liste eindeutig.</p>

    <x-todo-banner route="admin.views" hint="Unten bewilligen oder ablehnen." />
    <section class="card table-wrap">
        <div class="card-tools"><b>Vorschläge zur Freigabe</b> @if ($pending->count())<span class="badge">{{ $pending->count() }}</span>@endif</div>
        <table class="table">
            <thead><tr><th>Ansicht</th><th>Liste</th><th>Von</th><th>Vorschlag</th><th></th></tr></thead>
            <tbody>
            @foreach ($pending as $v)
                <tr>
                    <td><b>{{ $v->name }}</b></td>
                    <td>{{ $lists[$v->list]['label'] ?? $v->list }}</td>
                    <td>{{ $v->owner_name }}</td>
                    <td>{{ $v->proposed_state ? 'Änderung einer bewilligten Ansicht' : 'Neue Ansicht für alle' }}<br><small class="muted">{{ dt($v->updated_at)->format('d.m.Y H:i') }}</small></td>
                    <td class="nowrap">
                        <form method="post" action="{{ route('admin.views.approve', $v->id) }}" class="inline">@csrf<button class="btn btn-dark btn-sm">{!! Icon::svg('check', 13) !!}Bewilligen</button></form>
                        <form method="post" action="{{ route('admin.views.reject', $v->id) }}" class="inline">@csrf<input name="reason" class="inline-select" placeholder="Grund (optional)" style="width:150px" aria-label="Grund"><button class="btn btn-light btn-sm">Ablehnen</button></form>
                    </td>
                </tr>
            @endforeach
            @if ($pending->isEmpty())<tr><td colspan="5" class="empty">Keine offenen Vorschläge.</td></tr>@endif
            </tbody>
        </table>
    </section>

    <section class="card table-wrap mt">
        <div class="card-tools"><b>Für alle bewilligt</b></div>
        <table class="table compact">
            <thead><tr><th>Ansicht</th><th>Liste</th><th>Besitzer</th><th>Bewilligt</th><th></th></tr></thead>
            <tbody>
            @foreach ($shared as $v)
                <tr>
                    <td><b>{{ $v->name }}</b></td><td>{{ $lists[$v->list]['label'] ?? $v->list }}</td><td>{{ $v->owner_name }}</td>
                    <td>{{ $v->decided_at ? dt($v->decided_at)->format('d.m.Y') : '' }}</td>
                    <td class="nowrap">
                        <form method="post" action="{{ route('admin.views.unpublish', $v->id) }}" class="inline">@csrf<button class="btn-link" data-confirm="«{{ $v->name }}» nicht mehr für alle zeigen? Sie bleibt beim Besitzer.">Zurücknehmen</button></form>
                        <form method="post" action="{{ route('admin.views.destroy', $v->id) }}" class="inline">@csrf @method('delete')<button class="btn-link" style="color:var(--danger)" data-confirm="«{{ $v->name }}» endgültig löschen?">Löschen</button></form>
                    </td>
                </tr>
            @endforeach
            @if ($shared->isEmpty())<tr><td colspan="5" class="empty">Noch keine Ansicht für alle.</td></tr>@endif
            </tbody>
        </table>
    </section>
@endsection
