@extends('layouts.app')
@php
    use App\Modules\Reservations\House;
    use App\Modules\Reservations\Rooms;
    use App\Support\Avatar;
    use App\Support\Icon;
    $facts = array_filter([House::floor($room), $room->capacity ? $room->capacity.' Plätze' : null, $isRoom ? null : $room->group_name, $room->is_active ? null : 'nicht mehr reservierbar']);
    $texts = [
        'rules' => [$isRoom ? 'Raumordnung' : 'Regeln und Anleitung', $isRoom ? 'Bitte beachte sie, wenn du den Raum benutzt.' : 'Bitte beachte sie bei der Benutzung.', $isRoom ? 'Noch keine Raumordnung hinterlegt.' : 'Noch nichts hinterlegt.', 'z. B. Bestuhlung und Tische'],
        'plan' => [$isRoom ? 'Situationsplan und Gebäudeplan' : 'Pläne', '', 'Noch kein Plan hinterlegt.', 'z. B. Gebäudeplan'],
    ];
@endphp

@section('title', $room->name)

@section('content')
    <div class="page-head">
        <h1>{{ $room->name }} <small>{{ implode(' · ', $facts) }}</small></h1>
        <div class="page-actions">
            @if ($canAssign)<a class="btn btn-light" href="{{ route($isRoom ? 'admin.resources' : 'admin.material') }}">{!! Icon::svg('settings', 15) !!}{{ $isRoom ? 'Räume' : 'Material' }} verwalten</a>@endif
            <a class="btn btn-light" href="{{ route('rooms.index') }}">{!! Icon::svg('building', 15) !!}Alle Räume</a>
            @if ($room->is_active)<a class="btn btn-dark" href="{{ route('reservations.create', ['room' => $room->id]) }}">{!! Icon::svg('plus', 15) !!}{{ $isRoom ? 'Diesen Raum buchen' : 'Reservieren' }}</a>@endif
        </div>
    </div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="room-page">
        <div>
            @if ($room->description || $canEdit)
                <section class="card pad">
                    <h2 class="h2">Beschreibung</h2>
                    @if ($room->description)<p class="room-text">{{ $room->description }}</p>@endif
                    @if ($canEdit)
                        <details class="room-edit"><summary>{{ $room->description ? 'Ändern' : 'Beschreibung schreiben' }}</summary>
                            <form method="post" action="{{ route('rooms.update', $room->id) }}">@csrf @method('put')
                                <textarea name="description" rows="4" maxlength="1000" aria-label="Beschreibung" placeholder="z. B. Ausstattung, Technik, Schlüssel">{{ old('description', $room->description) }}</textarea>
                                <div class="actions"><button class="btn btn-dark btn-sm">Speichern</button></div>
                            </form>
                        </details>
                    @endif
                </section>
            @endif

            @foreach ($texts as $kind => [$title, $hint, $empty, $example])
                @php
                    $all = $files[$kind] ?? collect();
                    [$pdfs, $photos] = $all->partition(fn ($f) => $f->mime === 'application/pdf');
                @endphp
                <section class="card pad room-files" id="{{ $kind }}">
                    <h2 class="h2">{{ $title }}</h2>
                    @if ($all->isEmpty())<p class="muted small">{{ $empty }}</p>@elseif ($hint)<p class="muted small">{{ $hint }}</p>@endif
                    @if ($pdfs->isNotEmpty())
                        <ul class="room-pdfs">
                            @foreach ($pdfs as $f)
                                <li><a href="{{ route('rooms.files.show', [$room->id, $f->id]) }}" target="_blank">{!! Icon::svg('doc', 18) !!}<span>{{ $f->title }}<small>PDF, {{ $f->size >= 1048576 ? number_format($f->size / 1048576, 1, '.', '').' MB' : max(1, intdiv($f->size, 1024)).' KB' }}</small></span></a>
                                    @if ($canEdit)<form method="post" action="{{ route('rooms.files.destroy', [$room->id, $f->id]) }}">@csrf @method('delete')<button class="slot-x" data-confirm="«{{ $f->title }}» entfernen?" aria-label="«{{ $f->title }}» entfernen">×</button></form>@endif</li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($photos->isNotEmpty())
                        <div class="room-photos">
                            @foreach ($photos as $f)
                                <figure><a href="{{ route('rooms.files.show', [$room->id, $f->id]) }}" target="_blank"><img src="{{ route('rooms.files.show', [$room->id, $f->id]) }}" alt="{{ $f->title }}" loading="lazy"></a>
                                    <figcaption><span>{{ $f->title }}</span>
                                        @if ($canEdit)<form method="post" action="{{ route('rooms.files.destroy', [$room->id, $f->id]) }}">@csrf @method('delete')<button class="slot-x" data-confirm="«{{ $f->title }}» entfernen?" aria-label="«{{ $f->title }}» entfernen">×</button></form>@endif
                                    </figcaption></figure>
                            @endforeach
                        </div>
                    @endif
                    @if ($canEdit)
                        <details class="room-edit"><summary>PDF oder Fotos hinzufügen</summary>
                            <form method="post" action="{{ route('rooms.files.store', $room->id) }}" enctype="multipart/form-data" data-shrink-photos>@csrf<input type="hidden" name="kind" value="{{ $kind }}">
                                <label class="field">Dateien<input type="file" name="files[]" multiple required accept="application/pdf,image/jpeg,image/png,image/webp"></label>
                                <label class="field">Titel<input name="title" maxlength="160" placeholder="{{ $example }} (leer = Dateiname)"></label>
                                <div class="actions"><button class="btn btn-dark btn-sm">{!! Icon::svg('upload', 14) !!}Hinzufügen</button></div>
                            </form>
                        </details>
                    @endif
                </section>
            @endforeach
        </div>

        <div>
            <section class="card pad" id="owner">
                <h2 class="h2">Verantwortlich</h2>
                @if (! $owner)
                    <p class="@can('reservations.resources') todo-card todo-orange pad @else muted @endcan small">Noch niemand eingetragen.</p>
                @elseif ($owner->group_id)
                    <div class="room-person"><span class="room-team">{!! Icon::svg('users', 18) !!}</span><span>{{ $owner->group }}<small>{{ $managers->count() === 1 ? '1 Person' : $managers->count().' Personen' }}</small></span></div>
                @else
                    @foreach ($managers as $m)
                        <div class="room-person">{!! Avatar::html($m->user_id, $m->name, 36) !!}
                            <span>{{ $m->name }}<small>{{ implode(' · ', array_filter([$m->person_id === $owner->deputy_id ? 'Stellvertretung' : null, ! $canAssign ? null : (! $m->user_id ? 'ohne Konto, bekommt keine E-Mails' : (! $m->email ? 'ohne E-Mail-Adresse' : ($m->notify ? 'bekommt E-Mails bei Buchungen' : 'will keine E-Mails')))])) }}</small></span>
                        </div>
                    @endforeach
                @endif
                @if ($canAssign)
                    <details class="room-edit" @if ($errors->hasAny(['person_id', 'deputy_id', 'group_owner'])) open @endif><summary>{{ $owner ? 'Ändern' : 'Eintragen' }}</summary>
                        <form method="post" action="{{ route('rooms.owner', $room->id) }}">@csrf @method('put')
                            @include('admin.partials.owner-fields')
                            <div class="actions"><button class="btn btn-dark btn-sm">Speichern</button></div>
                        </form>
                    </details>
                @endif
                @if ($me)
                    <form method="post" action="{{ route('rooms.notify', $room->id) }}" class="room-notify">@csrf @method('put')
                        <label class="check-inline"><input type="checkbox" name="notify" value="1" @checked($me->notify) onchange="this.form.requestSubmit()"> Mir eine E-Mail schicken, wenn {{ $isRoom ? 'dieser Raum' : 'das' }} gebucht wird</label>
                        <noscript><button class="btn btn-light btn-xs">Speichern</button></noscript>
                    </form>
                @endif
            </section>

            <section class="card pad mt">
                <h2 class="h2">Nächste Reservationen</h2>
                <ul class="room-next">
                    @forelse ($next as $r)
                        <li><b>{{ date_short(substr($r->starts_at, 0, 10)) }}, {{ dt($r->starts_at)->format('H:i') }}–{{ dt($r->ends_at)->format('H:i') }}</b>@if ($r->status === 'pending') <span class="tag">Anfrage</span>@endif
                            <small>{{ implode(' · ', array_filter([$r->purpose, trim((string) $r->contact_name) ?: $r->account])) }}</small></li>
                    @empty
                        <li class="muted small">Keine Reservationen.</li>
                    @endforelse
                </ul>
            </section>

            @if ($canAssign)
                <section class="card pad mt">
                    <h2 class="h2">Verwalten</h2>
                    <details class="room-edit" @if ($errors->hasAny(['name', 'color', 'capacity', 'floor', 'kind'])) open @endif><summary>Name, Geschoss, Plätze, Farbe …</summary>
                        <form method="post" action="{{ route('admin.resources.update', $room->id) }}">@csrf @method('put')
                            @include('admin.partials.resource-fields', ['r' => $room, 'kind' => $room->kind])
                            <label class="field">Art<select name="kind"><option value="room" @selected($isRoom)>Raum</option><option value="material" @selected(! $isRoom)>Material</option></select></label>
                            <label class="check-inline"><input type="checkbox" name="is_active" value="1" @checked($room->is_active)> kann reserviert werden</label>
                            <div class="actions"><button class="btn btn-dark btn-sm">Speichern</button></div>
                        </form>
                    </details>
                    <form method="post" action="{{ route('admin.resources.destroy', $room->id) }}" class="room-edit">@csrf @method('delete')
                        <button class="btn-link" data-confirm="{{ $used ? '«'.$room->name.'» hat Reservationen und wird nur deaktiviert. Weiterfahren?' : '«'.$room->name.'» mit allen Dateien löschen?' }}">{{ $used ? 'Deaktivieren' : 'Löschen' }}</button></form>
                </section>
            @endif
        </div>
    </div>
@endsection
