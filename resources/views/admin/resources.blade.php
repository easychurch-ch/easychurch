@extends('layouts.app')
@php
    use App\Modules\Reservations\House;
    use App\Support\Avatar;
    use App\Support\ColorTone;
    use App\Support\Icon;
    $isRoom = $kind === 'room';
    $sections = $isRoom ? House::byFloor($items) : $items->groupBy(fn ($r) => $r->group_name ?? 'Ohne Gruppe')->map(fn ($all, $name) => (object) ['name' => $name, 'items' => $all])->values();
@endphp

@section('title', $isRoom ? 'Räume' : 'Material')

@section('content')
    @include('admin.partials.resource-head', ['view' => 'tiles'])
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <x-todo-banner :route="$isRoom ? 'admin.resources' : 'admin.material'" hint="Kachel anklicken und eintragen." />

    @forelse ($sections as $s)
        <section class="res-floor">
            <h2 class="h2">{{ $s->name }} <small>{{ $s->items->count() }}</small></h2>
            <div class="res-cards">
                @foreach ($s->items as $r)
                    @php $o = $owners[$r->id] ?? null; @endphp
                    <a class="res-card{{ $r->is_active ? '' : ' off' }}" href="{{ route('rooms.show', $r->id) }}" style="{{ ColorTone::css($r->color) }}">
                        <span class="res-cover">@if (isset($icons[$r->id])){!! $icons[$r->id] !!}@elseif (isset($covers[$r->id]))<img src="{{ route('rooms.files.show', [$r->id, $covers[$r->id]]) }}" alt="" loading="lazy">@else{!! Icon::svg($isRoom ? 'building' : 'puzzle', 30) !!}@endif</span>
                        <span class="res-body">
                            <b>{{ $r->name }}</b>
                            @if ($isRoom && $r->name_from)<span class="res-check">Name ergänzen, aus «{{ $r->name_from }}»</span>@endif
                            <span class="res-facts">{{ implode(' · ', array_filter([$r->capacity ? $r->capacity.' Plätze' : null, $r->is_active ? null : 'nicht reservierbar', $isRoom ? ($r->units->contains('is_active', 1) ? null : 'nicht buchbar') : null])) }}</span>
                            <span class="res-owner{{ $o ? '' : ' none' }}">
                                @if (! $o){!! Icon::svg('user', 15) !!}Verantwortlich fehlt
                                @elseif ($o->group_id){!! Icon::svg('users', 15) !!}{{ $o->group }}
                                @else{!! Avatar::forPerson($o->person_id, $o->person, 22) !!}<span>{{ $o->person }}@if ($o->deputy_id)<small>Stv. {{ $o->deputy }}</small>@endif</span>@endif
                            </span>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>
    @empty
        <p class="card pad muted">{{ $isRoom ? 'Noch keine Räume erfasst.' : 'Noch kein Material erfasst.' }}</p>
    @endforelse

    @if ($canEdit && $isRoom && $items->isNotEmpty())
        <details class="card pad res-groups" id="plans" @if ($errors->has('files')) open @endif><summary>Pläne und Raumsymbole für mehrere Räume hochladen</summary>
            <p class="muted small">Der Dateiname beginnt mit der Raumnummer, zum Beispiel «U11 Jugiraum.png». PDF und Bilder werden als Situationsplan hinterlegt, SVG-Dateien als Raumsymbol. Gleichnamige Pläne und bisherige Symbole werden ersetzt. Höchstens {{ (int) ini_get('max_file_uploads') ?: 20 }} Dateien aufs Mal.</p>
            <form method="post" action="{{ route('admin.resources.plans') }}" enctype="multipart/form-data">@csrf
                <span class="btn-row"><input type="file" name="files[]" multiple required accept=".svg,application/pdf,image/jpeg,image/png,image/webp" aria-label="Dateien"><button class="btn btn-dark btn-sm">{!! Icon::svg('upload', 14) !!}Hochladen</button></span>
            </form>
        </details>
    @endif
    @if ($canEdit && ! $isRoom)
        @include('admin.partials.resource-groups')
    @endif
@endsection
