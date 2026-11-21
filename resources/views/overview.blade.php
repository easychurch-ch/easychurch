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
    @php
        $byDay = $weekEvents->groupBy(fn ($e) => substr($e->starts_at, 0, 10));
        $resByDay = $weekReservations->groupBy(fn ($r) => substr($r->starts_at, 0, 10));
    @endphp
    <div class="ov-top">
        <section class="card card-week">
            <h2 class="card-head">{!! Icon::svg('cal', 16) !!}Wochenübersicht <small class="muted">{{ $today->format('d.m.') }} – {{ $today->copy()->addDays(6)->format('d.m.Y') }}</small></h2>
            @forelse ($byDay as $day => $items)
                <div class="list-head">{{ EC_WEEKDAYS[dt($day)->dayOfWeek] }}, {{ dt($day)->format('d.m.') }}{{ $day === $today->format('Y-m-d') ? ' · heute' : '' }}</div>
                <div class="ev-tiles">
                    @foreach ($items as $ev)
                        <div class="ev-tile" style="--c: {{ $ev->color }}">
                            <div class="ev-tile-time">{!! Icon::svg('clock', 12) !!}{{ time_range($ev) }}</div>
                            <b>{{ $ev->title }}</b>
                            <div class="ev-tile-meta">
                                @if ($ev->group_name)<span><i class="dot" style="--c: {{ $ev->color }}"></i>{{ $ev->group_name }}</span>@endif
                                @if ($ev->location)<span>{!! Icon::svg('building', 12) !!}{{ $ev->location }}</span>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @empty
                <p class="empty pad">In den nächsten 7 Tagen keine Termine.</p>
            @endforelse
            <div class="card-foot"><a href="{{ route('events.index') }}">Alle Termine anzeigen ›</a> · <a href="{{ route('events.ical') }}">{!! Icon::svg('download', 14) !!}iCal</a></div>
        </section>
        @php
            // Reservationen je Geschoss: Obergeschoss, Erdgeschoss, Untergeschoss, dann weitere; Räume ohne Geschoss unter ihrer Gruppe (z. B. Infrastruktur)
            $order = ['Obergeschoss' => 1, 'Erdgeschoss' => 2, 'Untergeschoss' => 3];
            $floors = $weekReservations->groupBy(fn ($r) => $r->floor ?: ($r->group_name ?: 'Weitere'))
                ->sortBy(fn ($items, $name) => [$order[$name] ?? 9, $name]);
        @endphp
        <section class="card card-week">
            <h2 class="card-head">{!! Icon::svg('building', 16) !!}Reservierte Räume <small class="muted">nächste 7 Tage</small></h2>
            @forelse ($floors as $floor => $items)
                <div class="floor-row">
                    <div class="floor-name">{{ $floor }}</div>
                    <div class="floor-items">
                        @foreach ($items as $r)
                            <div class="res-chip{{ $r->status === 'pending' ? ' pending' : '' }}" style="--c: {{ $r->color }}" title="{{ $r->resource_name }}{{ $r->purpose ? ' · '.$r->purpose : '' }}{{ $r->status === 'pending' ? ' (Anfrage)' : '' }}">
                                <span class="res-when">{{ mb_substr(EC_WEEKDAYS[dt($r->starts_at)->dayOfWeek], 0, 2) }} {{ dt($r->starts_at)->format('d.m.') }} · {{ dt($r->starts_at)->format('H:i') }}–{{ dt($r->ends_at)->format('H:i') }}</span>
                                <b>{{ \Illuminate\Support\Str::before($r->resource_name, ' ') }}</b>
                                <span class="muted">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::after($r->resource_name, ' ') ?: $r->purpose, 26) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <p class="empty pad">In den nächsten 7 Tagen sind keine Räume reserviert.</p>
            @endforelse
            <div class="card-foot"><a href="{{ route('reservations.index') }}">Alle Reservationen ›</a></div>
        </section>
    </div>

    <h2 class="section-title">{!! Icon::svg('info', 16) !!}News</h2>
    <div class="news-grid">
        @foreach ($news as $n)
            @php $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '</li>'], ' ', $n->body_html)))));  $cut = mb_strlen($text) > 170; @endphp
            <article class="news-tile">
                <header>
                    <h3>{{ \Illuminate\Support\Str::limit($n->title, 70) }}</h3>
                    @if ($n->subtitle)<small>{{ \Illuminate\Support\Str::limit($n->subtitle, 90) }}</small>@endif
                </header>
                <p class="news-excerpt">{{ \Illuminate\Support\Str::limit($text, 170, '…') }}</p>
                <footer>
                    <span class="muted small">{{ $n->author }}{{ $n->author && $n->published_on ? ' · ' : '' }}{{ $n->published_on ? dt($n->published_on)->format('d.m.Y') : '' }}</span>
                    <button type="button" class="btn btn-light btn-xs" data-news-open="n-{{ $n->id }}">Öffnen {!! Icon::svg('chev-right', 12) !!}</button>
                </footer>
            </article>
            <dialog class="news-modal" id="n-{{ $n->id }}" aria-label="{{ $n->title }}">
                <form method="dialog" class="news-modal-head"><h3>{{ $n->title }}@if ($n->subtitle)<small>{{ $n->subtitle }}</small>@endif</h3><button class="btn btn-light btn-icon" aria-label="Schliessen">{!! Icon::svg('x', 14) !!}</button></form>
                <div class="news-body">{!! $n->body_html !!}</div>
                <div class="news-meta"><span>{!! Icon::svg('author', 13) !!}{{ $n->author }}</span>@if ($n->published_on)<span>{!! Icon::svg('clock', 13) !!}{{ dt($n->published_on)->format('d.m.Y') }}</span>@endif</div>
            </dialog>
        @endforeach
        @if ($news->isEmpty())<p class="empty">Keine News.</p>@endif
    </div>
    <script>
        document.querySelectorAll('[data-news-open]').forEach((b) => b.addEventListener('click', () => document.getElementById(b.dataset.newsOpen).showModal()));
        document.querySelectorAll('.news-modal').forEach((d) => d.addEventListener('click', (e) => { if (e.target === d) d.close(); }));
    </script>
@endsection
