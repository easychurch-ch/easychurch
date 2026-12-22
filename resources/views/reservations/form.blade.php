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
        </div>
        <fieldset>
            <legend>Gebucht für</legend>
            <div class="form-grid">
                <div class="form-row" role="radiogroup" aria-labelledby="r-usage">
                    <label id="r-usage">Gemeinde oder privat? *</label>
                    @foreach (['church' => 'Gemeinde', 'private' => 'Privat'] as $k => $label)
                        <label class="check-inline"><input type="radio" name="usage_type" value="{{ $k }}" required @checked(old('usage_type', 'church') === $k)> {{ $label }}</label>
                    @endforeach
                </div>
                @if ($forGroups)
                    <div class="form-row"><label for="r-group">Gruppe / Team</label>
                        <select id="r-group" name="for_group">
                            <option value="">– keine –</option>
                            @foreach ($forGroups as $title => $options)
                                <optgroup label="{{ $title }}">@foreach ($options as $value => $name)<option value="{{ $value }}" @selected(old('for_group') === $value)>{{ $name }}</option>@endforeach</optgroup>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="form-row"><label for="r-purpose">Zweck</label><input id="r-purpose" name="purpose" value="{{ old('purpose') }}" placeholder="z. B. Jugendabend, Sitzung …"></div>
            </div>
        </fieldset>
        <fieldset>
            <legend>Gebucht von</legend>
            <div class="form-grid">
                @if ($canBehalf)
                    <div class="form-row"><label for="r-name">Name <small class="muted">(für jemand anderen: Name tippen und wählen)</small></label>
                        <div class="picker" data-person-picker data-url="{{ route('reservations.people') }}">
                            <input id="r-name" type="search" name="booker_name" value="{{ old('booker_name', $booker['name']) }}" data-own="{{ $booker['name'] }}" autocomplete="off"><input type="hidden" id="r-booker" name="booker_person_id" value="{{ old('booker_person_id') }}"><ul class="picker-list" hidden></ul>
                        </div>
                        <a href="#" class="small" id="r-self" hidden>Wieder auf mich buchen</a></div>
                    <p class="muted small" id="r-other" hidden>E-Mail und Telefon werden aus den Personendaten der gewählten Person übernommen.</p>
                @else
                    <div class="form-row"><label for="r-name">Name</label><input id="r-name" value="{{ $booker['name'] }}" readonly></div>
                @endif
                <div class="form-row" data-self><label for="r-mail">E-Mail</label><input id="r-mail" type="email" value="{{ $booker['email'] }}" readonly></div>
                @if ($booker['phone'])
                    <div class="form-row" data-self><label for="r-phone">Telefon</label><input id="r-phone" type="tel" value="{{ $booker['phone'] }}" readonly></div>
                @else
                    <div class="form-row" data-self><label for="r-phone">Telefon</label><input id="r-phone" type="tel" name="contact_phone" maxlength="60" value="{{ old('contact_phone') }}" placeholder="Für Rückfragen (keine Nummer hinterlegt)"></div>
                @endif
            </div>
            <p class="muted small" data-self>Diese Angaben kommen aus deinem Konto. Ändern kannst du sie unter <a href="{{ route('account') }}">Mein Profil</a>.</p>
        </fieldset>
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
    <script>
        (() => {
            // Privat: keine Gruppe wählbar
            const group = document.getElementById('r-group'), radios = document.querySelectorAll('input[name="usage_type"]');
            const sync = () => { if (group) { group.disabled = document.querySelector('input[name="usage_type"]:checked')?.value === 'private'; } };
            radios.forEach((r) => r.addEventListener('change', sync));
            sync();

            // «Gebucht von» eine andere Person: eigene E-Mail und Telefon ausblenden
            const name = document.getElementById('r-name'), booker = document.getElementById('r-booker'), self = document.getElementById('r-self');
            if (booker) {
                const who = () => {
                    const other = booker.value !== '' || name.value.trim() !== name.dataset.own.trim();
                    document.querySelectorAll('[data-self]').forEach((el) => { el.hidden = other; el.querySelectorAll('input[name]').forEach((i) => { i.disabled = other; }); });
                    self.hidden = !other;
                    document.getElementById('r-other').hidden = booker.value === '';
                };
                booker.addEventListener('change', who);
                name.addEventListener('focus', () => name.select());
                self.addEventListener('click', (e) => { e.preventDefault(); name.value = name.dataset.own; booker.value = ''; who(); });
                who();
            }
        })();
    </script>
@endsection
