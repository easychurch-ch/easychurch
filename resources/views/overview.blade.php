@extends('layouts.app')
@php
    use App\Support\Icon;
    $item = function ($ev, bool $withDay) {
        ob_start(); ?>
        <li class="ev" style="--c: <?= e($ev->color) ?>">
            <?php if ($withDay): ?><div class="ev-day"><?= e(EC_WEEKDAYS[dt($ev->starts_at)->dayOfWeek]) ?>, <?= e(dt($ev->starts_at)->format('d.m.')) ?>: <?= e($ev->group_name ?? '') ?></div><?php endif; ?>
            <div class="ev-title"><?= e($ev->title) ?></div>
            <div class="ev-meta">
                <span><?= Icon::svg('clock', 13) ?><?= e(time_range($ev)) ?></span>
                <?php if (! $withDay && $ev->group_name): ?><span><i class="dot"></i><?= e($ev->group_name) ?></span><?php endif; ?>
                <?php if ($ev->location): ?><span class="ev-loc"><?= Icon::svg('building', 13) ?><?= e($ev->location) ?></span><?php endif; ?>
            </div>
        </li>
        <?php return ob_get_clean();
    };
@endphp

@section('title', 'Übersicht')

@section('content')
    <div class="page-head">
        <h1>Willkommen <small>{{ date_long($today) }}</small></h1>
        <div class="page-actions">
            <a class="btn btn-light" href="{{ route('events.index', ['view' => 'month']) }}">{!! Icon::svg('calendar', 15) !!}Kalender</a>
            @auth<a class="btn btn-dark" href="{{ route('reservations.create') }}">{!! Icon::svg('building', 15) !!}Raum reservieren</a>@endauth
        </div>
    </div>
    <div class="home-grid">
        <section class="card">
            <h2 class="card-head">{!! Icon::svg('info', 16) !!}News</h2>
            @foreach ($news as $n)
                <article class="news">
                    <h3>{{ $n->title }}@if ($n->subtitle)<small>{{ $n->subtitle }}</small>@endif</h3>
                    <div class="news-body">{!! $n->body_html !!}</div>
                    <div class="news-meta"><span>{!! Icon::svg('author', 13) !!}{{ $n->author }}</span>@if ($n->published_on)<span>{!! Icon::svg('clock', 13) !!}{{ dt($n->published_on)->format('d.m.Y') }}</span>@endif</div>
                </article>
            @endforeach
            @if ($news->isEmpty())<p class="empty">Keine News.</p>@endif
        </section>
        <section class="card card-today">
            <h2 class="card-head">{!! Icon::svg('cal', 16) !!}Heute</h2>
            <div class="list-head">Termine heute ({{ $today->format('d.m.y') }})</div>
            <ul class="ev-list">
                @foreach ($todayEvents as $ev){!! $item($ev, false) !!}@endforeach
                @if ($todayEvents->isEmpty())<li class="empty">Heute keine Termine.</li>@endif
            </ul>
            <div class="list-head">Termine der nächsten Tage</div>
            <ul class="ev-list">
                @foreach ($nextEvents as $ev){!! $item($ev, true) !!}@endforeach
                @if ($nextEvents->isEmpty())<li class="empty">Keine Termine in den nächsten Tagen.</li>@endif
            </ul>
            <div class="card-foot"><a href="{{ route('events.index') }}">Alle Termine anzeigen ›</a> · <a href="{{ route('events.ical') }}">{!! Icon::svg('download', 14) !!}iCal</a></div>
        </section>
    </div>
@endsection
