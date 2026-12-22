@extends('layouts.app')
@php
    use App\Support\Icon;
    $prev = $month->copy()->subMonth()->format('Y-m');
    $next = $month->copy()->addMonth()->format('Y-m');
    $qs = fn (array $p) => route('events.index', array_filter($p + ['view' => $view === 'month' ? 'month' : null, 'q' => $q ?: null]));
    $todayStr = today()->format('Y-m-d');
@endphp

@section('title', 'Termine')

@section('rightbar-label', 'Termingruppen')
@section('rightbar')
    <div class="side-filter" data-filter-scope="ev">
        <div class="side-title">Termingruppen</div>
        <div class="side-links"><a href="#" data-filter-all>Alle</a><a href="#" data-filter-none>Keine</a></div>
        <ul class="checks">
            @foreach ($groups as $g)
                <li><label class="chk"><input type="checkbox" checked data-filter-key="{{ $g->id }}"><i class="dot" style="{{ \App\Support\ColorTone::css($g->color) }}"></i>{{ $g->name }}</label></li>
            @endforeach
            <li><label class="chk"><input type="checkbox" checked data-filter-key=""><i class="dot" style="{{ \App\Support\ColorTone::css('#777777') }}"></i>Ohne Gruppe</label></li>
        </ul>
        @auth
            <hr>
            <label class="check-plain"><input type="checkbox" data-filter-published>{!! Icon::svg('globe', 13) !!}Nur publizierte</label>
        @endauth
    </div>
@endsection

@section('content')
    <div class="page-head">
        <h1>Termine <small>{{ $events->count() }} Termine im {{ month_label($month) }}</small></h1>
        <div class="page-actions">
            @if ($canEdit)<a class="btn btn-dark" href="{{ route('events.create') }}">{!! Icon::svg('plus', 15) !!}Termin erfassen</a>@endif
            <a class="btn btn-light" href="{{ route('events.ical') }}">{!! Icon::svg('download', 15) !!}iCal</a>
        </div>
    </div>

    <div class="toolbar">
        <div class="month-nav">
            <a class="btn btn-light btn-icon" href="{{ $qs(['m' => $prev]) }}" aria-label="Vorheriger Monat">{!! Icon::svg('chev-left', 15) !!}</a>
            <span class="month-label">{{ month_label($month) }}</span>
            <a class="btn btn-light btn-icon" href="{{ $qs(['m' => $next]) }}" aria-label="Nächster Monat">{!! Icon::svg('chev-right', 15) !!}</a>
            <a class="btn btn-light btn-xs" href="{{ route('events.index', $view === 'month' ? ['view' => 'month'] : []) }}">Heute</a>
        </div>
        <div class="search">
            {!! Icon::svg('search', 14) !!}
            <input type="search" name="q" value="{{ $q }}" placeholder="Termine durchsuchen…" aria-label="Termine durchsuchen"
                   data-live-search data-base="{{ route('events.index') }}" data-m="{{ $month->format('Y-m') }}" @if ($view === 'month') data-view="month" @endif>
        </div>
        <div class="seg">
            <a class="{{ $view === 'list' ? 'active' : '' }}" href="{{ route('events.list') }}">{!! Icon::svg('list', 14) !!}Liste</a>
            <a class="{{ $view === 'month' ? 'active' : '' }}" href="{{ route('events.index', ['view' => 'month', 'm' => $month->format('Y-m')]) }}">{!! Icon::svg('cal', 14) !!}Monat</a>
        </div>
    </div>

    @if ($view === 'list')
        <section class="card day-list" data-filter-target="ev">
            @foreach ($events->groupBy(fn ($e) => substr($e->starts_at, 0, 10)) as $day => $items)
                <div class="day-block">
                    <div class="list-head">{{ date_short($day) }}{{ $day === $todayStr ? ' · heute' : '' }}</div>
                    <ul class="ev-list">
                        @foreach ($items as $ev)
                            <li class="ev" style="{{ \App\Support\ColorTone::css($ev->color) }}" data-g="{{ $ev->group_id }}" data-pub="{{ (int) $ev->is_published }}"
                                data-text="{{ mb_strtolower($ev->title.' '.$ev->location.' '.$ev->group_name) }}">
                                <div class="ev-title">@if ($canEdit)<a href="{{ route('events.edit', $ev->id) }}">{{ $ev->title }}</a>@else{{ $ev->title }}@endif</div>
                                <div class="ev-meta">
                                    <span>{!! Icon::svg('clock', 13) !!}{{ time_range($ev) }}</span>
                                    @if ($ev->group_name)<span><i class="dot"></i>{{ $ev->group_name }}</span>@endif
                                    @if ($ev->location)<span class="ev-loc">{!! Icon::svg('building', 13) !!}{{ $ev->location }}</span>@endif
                                    @if ($ev->description)<span class="ev-loc">{!! Icon::svg('chat', 13) !!}{{ $ev->description }}</span>@endif
                                    @if ($ev->is_published)<span title="publiziert">{!! Icon::svg('globe', 13) !!}</span>@endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            @if ($events->isEmpty())<p class="empty pad">Keine Termine in diesem Monat.</p>@endif
        </section>
    @else
        <section class="card cal cal-fit" data-filter-target="ev">
            <div class="cal-head">@foreach (['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] as $wd)<div>{{ $wd }}</div>@endforeach</div>
            <div class="cal-grid">
                @php $byDay = $gridEvents->groupBy(fn ($e) => substr($e->starts_at, 0, 10)); @endphp
                @for ($d = $gridStart->copy(); $d < $gridEnd; $d->addDay())
                    @php $key = $d->format('Y-m-d'); $dayItems = $byDay[$key] ?? collect(); @endphp
                    <div class="cal-cell{{ $d->month !== $month->month ? ' out' : '' }}" data-more="{{ route('events.index', ['m' => $d->format('Y-m')]) }}">
                        @if ($canEdit)
                            <a class="cal-num{{ $key === $todayStr ? ' today' : '' }}" href="{{ route('events.create', ['date' => $key]) }}" title="Termin am {{ $d->format('d.m.Y') }} erfassen">{{ $d->day }}</a>
                        @else
                            <span class="cal-num{{ $key === $todayStr ? ' today' : '' }}">{{ $d->day }}</span>
                        @endif
                        @foreach ($dayItems->take(40) as $ev)
                            <a class="cal-ev" style="{{ \App\Support\ColorTone::css($ev->color) }}" data-g="{{ $ev->group_id }}" data-pub="{{ (int) $ev->is_published }}"
                               href="{{ $canEdit ? route('events.edit', $ev->id) : route('events.index', ['m' => $d->format('Y-m')]) }}" title="{{ $ev->title }}"><span class="t">{{ dt($ev->starts_at)->format('H:i') }} </span>{{ $ev->title }}</a>
                        @endforeach
                    </div>
                @endfor
            </div>
        </section>
    @endif
@endsection
