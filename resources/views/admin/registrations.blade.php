@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Registrierungen')

@section('content')
    <div class="page-head"><h1>Registrierungen <small>Verwaltung</small></h1></div>
    <x-todo-banner route="admin.registrations" hint="Unten freischalten oder ablehnen." />
    <section class="card table-wrap">
        <div class="card-tools"><b>Offene Anfragen</b> @if ($pending->count())<span class="badge">{{ $pending->count() }}</span>@endif
            <span class="muted small">{!! $open ? 'Selbst-Registrierung ist eingeschaltet.' : 'Selbst-Registrierung ist ausgeschaltet (einschalten unter Anmeldung &amp; SSO).' !!}</span></div>
        <table class="table">
            <thead><tr><th>Name</th><th>E-Mail</th><th>Nachricht</th><th>Eingegangen</th><th></th></tr></thead>
            <tbody>
            @foreach ($pending as $r)
                <tr><td><b>{{ trim($r->first_name.' '.$r->last_name) }}</b>@if ($r->username)<br><small class="muted">Wunsch: {{ $r->username }}</small>@endif</td>
                    <td>{{ $r->email }}@if (in_array($r->id, $check, true))<br><small class="hint"><b>Bitte zuerst nachfragen:</b> Name und E-Mail passen zu einer Person mit besonderen Rechten oder mit einer kürzlich geänderten Adresse.</small>@endif</td><td>{!! nl2br(e($r->message)) !!}</td><td>{{ dt($r->created_at)->format('d.m.Y H:i') }}</td>
                    <td class="nowrap">
                        <form method="post" action="{{ route('admin.registrations.approve', $r->id) }}" class="inline">@csrf
                            <select name="tier" class="inline-select"><option value="community">{{ __('tier.community') }}</option><option value="staff">{{ __('tier.staff') }}</option></select>
                            <button class="btn btn-dark btn-sm">{!! Icon::svg('check', 13) !!}Freischalten</button></form>
                        <form method="post" action="{{ route('admin.registrations.reject', $r->id) }}" class="inline">@csrf<button class="btn btn-light btn-sm" data-confirm="Anfrage ablehnen?">Ablehnen</button></form>
                    </td></tr>
            @endforeach
            @if ($pending->isEmpty())<tr><td colspan="5" class="empty">Keine offenen Registrierungen.</td></tr>@endif
            </tbody>
        </table>
    </section>
    @if ($done->isNotEmpty())
        <section class="card table-wrap mt">
            <div class="card-tools"><b>Erledigt</b></div>
            <table class="table compact">
                @foreach ($done as $r)
                    <tr><td>{{ trim($r->first_name.' '.$r->last_name) }}</td><td>{{ $r->email }}</td><td>{{ ['approved' => 'freigeschaltet', 'linked' => 'automatisch verknüpft (E-Mail-Abgleich)'][$r->status] ?? 'abgelehnt' }}</td><td>{{ $r->decided_at ? dt($r->decided_at)->format('d.m.Y') : '' }} {{ $r->decided_name }}</td></tr>
                @endforeach
            </table>
        </section>
    @endif
@endsection
