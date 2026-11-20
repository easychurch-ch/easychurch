@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Reservation erfassen')

@section('content')
    <div class="page-head">
        <h1>Reservation erfassen <small>{{ $canManage ? 'Wird direkt bestätigt.' : 'Ihre Anfrage wird vom Sekretariat bestätigt.' }}</small></h1>
    </div>
    @if ($errors->any())
        <div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif
    <form class="card form-card" method="post" action="{{ route('reservations.store') }}">
        @csrf
        <div class="form-grid">
            <div class="form-row"><label for="r-date">Datum *</label><input id="r-date" type="date" name="date" value="{{ old('date', $date) }}" required></div>
            <div class="form-row two">
                <div><label for="r-start">Von *</label><input id="r-start" type="time" name="start" value="{{ old('start', '18:00') }}" required></div>
                <div><label for="r-end">Bis *</label><input id="r-end" type="time" name="end" value="{{ old('end', '20:00') }}" required></div>
            </div>
            <div class="form-row wide"><label for="r-purpose">Zweck</label><input id="r-purpose" name="purpose" value="{{ old('purpose') }}" placeholder="z. B. Jugendabend, Sitzung …"></div>
            <div class="form-row"><label for="r-name">Name *</label><input id="r-name" name="contact_name" value="{{ old('contact_name', auth()->user()->name) }}" required></div>
            <div class="form-row"><label for="r-mail">E-Mail</label><input id="r-mail" type="email" name="contact_email" value="{{ old('contact_email', auth()->user()->email) }}"></div>
            <div class="form-row"><label for="r-phone">Telefon</label><input id="r-phone" type="tel" name="contact_phone" value="{{ old('contact_phone') }}"></div>
        </div>
        <fieldset class="res-pick">
            <legend>Räume &amp; Material *</legend>
            @forelse ($resourceGroups as $g)
                <div class="res-group"><div class="side-sub">{{ $g->name }}</div>
                    @foreach ($g->items as $r)
                        <label class="check-inline"><input type="checkbox" name="resources[]" value="{{ $r->id }}" @checked(in_array($r->id, old('resources', []), true))> <i class="dot" style="--c: {{ $r->color }}"></i>{{ $r->name }}</label>
                    @endforeach
                </div>
            @empty
                <p class="muted">Noch keine Räume oder Materialien erfasst.</p>
            @endforelse
        </fieldset>
        <div class="form-actions">
            <a class="btn btn-light" href="{{ route('reservations.index') }}">Abbrechen</a>
            <button class="btn btn-dark" type="submit">{!! Icon::svg('plus', 15) !!}Reservation speichern</button>
        </div>
    </form>
@endsection
