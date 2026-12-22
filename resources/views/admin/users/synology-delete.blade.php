@extends('layouts.app')
@php $n = $rows->count(); $people = \Illuminate\Support\Facades\Gate::allows('people.read'); @endphp

@section('title', 'Synology-Benutzer löschen')

@section('content')
    <a class="back" href="{{ route('admin.users.synology') }}">← {{ __('admin.synologyUsers.title') }}</a>
    <div class="page-head"><h1>Auf der Synology löschen <small>{{ $n === 1 ? '1 Benutzer' : $n.' Benutzer' }}</small></h1></div>
    @if ($blocks)
        <section class="card pad" style="margin-bottom:16px">
            <h2>Geschützt, wird nicht gelöscht</h2>
            <ul>@foreach ($blocks as $name => $reason)<li><b>{{ $name }}</b> – {{ $reason }}</li>@endforeach</ul>
        </section>
    @endif
    @if ($n)
        <form method="post" action="{{ route('admin.users.synology.destroy') }}">
            @csrf @method('delete')
            <div class="lv-table-wrap" style="margin-bottom:16px">
                <table class="data">
                    <thead><tr><th>Benutzername</th><th>Name</th>@if ($people)<th>Person in Datenbank</th>@endif<th>Letzter Login</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $r)
                        @php $p = $persons->get($r->person_id); @endphp
                        <tr>
                            <td><input type="hidden" name="ids[]" value="{{ $r->id }}">{{ $r->username }}</td><td>{{ $r->name }}</td>
                            @if ($people)<td>@if ($p)<a href="{{ route('people.show', $p->id) }}">{{ $p->first_name }} {{ $p->last_name }}</a>@else – @endif</td>@endif
                            <td>@if ($r->last){{ \Illuminate\Support\Carbon::parse($r->last)->format('d.m.Y H:i') }}@if ($r->last === $r->home_active_at) (Dateien)@endif @if ($r->last > now()->subMonths(3)->toDateTimeString()) <b style="color:var(--danger)">kürzlich aktiv</b>@endif @else nie erfasst @endif @if ($r->home_exists === 0) · kein Home-Ordner @endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <section class="card pad">
                <p>Die Konten werden auf der Synology <b>endgültig gelöscht</b>. Die Personen können sich danach nirgends mehr mit diesem Konto anmelden, auch nicht in easychurch. Persönliche Dateien auf der Synology (Ordner «home») können verloren gehen; sichere sie vorher, falls sie noch gebraucht werden. Personen und Konten in easychurch bleiben bestehen.</p>
                <label class="check-inline"><input type="checkbox" name="confirm" value="1" required> Ich habe die Liste geprüft und will {{ $n === 1 ? 'diesen Benutzer' : 'diese '.$n.' Benutzer' }} endgültig löschen</label>
                <div class="actions" style="margin-top:12px"><button class="btn btn-danger">Endgültig löschen</button> <a class="btn" href="{{ route('admin.users.synology') }}">Abbrechen</a></div>
            </section>
        </form>
    @else
        <p class="muted">Von den gewählten Benutzern kann keiner gelöscht werden.</p>
    @endif
@endsection
