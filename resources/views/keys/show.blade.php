@extends('layouts.app')
@php
    use App\Support\Avatar;
    use App\Support\Icon;
    $count = $key->quantity === null ? $key->issued.' ausgegeben' : $key->issued.' von '.$key->quantity.' ausgegeben';
@endphp

@section('title', $key->name)

@section('content')
    <div class="page-head">
        <h1>{{ $key->name }} <small>{{ implode(' · ', array_filter([$key->description, $count, $key->is_active ? null : 'wird nicht mehr ausgegeben'])) }}</small></h1>
        <div class="page-actions">
            <a class="btn btn-light" href="{{ route('keys.index') }}">{!! Icon::svg('key', 15) !!}Alle ausgegebenen</a>
            @if ($canManage)<a class="btn btn-light" href="{{ route('admin.keys.edit', $key->id) }}">{!! Icon::svg('edit', 15) !!}Bearbeiten</a>@endif
            @if ($canAssign && $key->is_active && $key->free !== 0)<a class="btn btn-dark" href="{{ route('keys.create', ['key' => $key->id]) }}">{!! Icon::svg('plus', 15) !!}Ausgeben</a>@endif
        </div>
    </div>
    <div class="detail-grid">
        <section class="card pad">
            <h2>Diesen Schlüssel haben</h2>
            @forelse ($out as $a)
                <div class="room-person">{!! Avatar::forPerson($a->person_id, $a->person, 36) !!}
                    <span>@if ($a->linkable && Gate::allows('people.read'))<a href="{{ route('people.show', $a->person_id) }}">{{ $a->person }}</a>@else{{ $a->person }}@endif
                        <small class="key-facts">{{ implode(' · ', array_filter([$a->issued_on ? 'seit '.dt($a->issued_on)->format('d.m.Y') : null, $a->note])) }}@if ($a->gone) <span class="text-warning">ehemalig oder gelöscht</span>@endif</small></span>
                    @if ($canAssign)<form method="post" action="{{ route('keys.return') }}">@csrf<input type="hidden" name="ids[]" value="{{ $a->id }}"><button class="btn btn-sm" data-confirm="«{{ $key->name }}» von {{ $a->person }} heute zurücknehmen?">Zurücknehmen</button></form>@endif
                </div>
            @empty
                <p class="muted">Zurzeit niemand.</p>
            @endforelse
        </section>
        @if ($returned->isNotEmpty())
            <section class="card pad">
                <h2>Zurückgegeben</h2>
                <ul class="list-plain">
                    @foreach ($returned as $a)
                        <li><span class="grow">{{ $a->person }}</span><span class="muted small">{{ $a->issued_on ? dt($a->issued_on)->format('d.m.Y').' bis ' : 'am ' }}{{ dt($a->returned_on)->format('d.m.Y') }}</span></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
