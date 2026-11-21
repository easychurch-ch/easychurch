@extends('layouts.app')
@php
    use App\Support\Icon;
    use Illuminate\Support\Str;
    $address = (string) \App\Support\Settings::get(\App\Support\Settings::CORE, 'congregation_address', '');
    $plain = fn ($html) => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '</li>'], ' ', (string) $html)))));
    $byDay = $weekEvents->groupBy(fn ($e) => substr($e->starts_at, 0, 10));
    $resByDay = $weekReservations->groupBy(fn ($r) => substr($r->starts_at, 0, 10));
    $floorOrder = ['Obergeschoss' => 1, 'Erdgeschoss' => 2, 'Untergeschoss' => 3];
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

    <div class="ov-top">
        <section class="card card-week">
            <h2 class="card-head">{!! Icon::svg('cal', 16) !!}Wochenübersicht <small class="muted">{{ $today->format('d.m.') }} – {{ $today->copy()->addDays(6)->format('d.m.Y') }}</small></h2>
            <div class="ov-body">
            @forelse ($byDay as $day => $items)
                <div class="ov-day">
                <div class="list-head">{{ EC_WEEKDAYS[dt($day)->dayOfWeek] }}, {{ dt($day)->format('d.m.') }}{{ $day === $today->format('Y-m-d') ? ' · heute' : '' }}</div>
                <div class="ev-tiles">
                    @foreach ($items as $ev)
                        @php $desc = $plain($ev->description); @endphp
                        <div class="ev-tile" style="--c: {{ $ev->color }}" @if ($desc) data-tip="{{ Str::limit($desc, 360) }}" @endif>
                            <div class="ev-tile-top">
                                <span class="ev-tile-time">{!! Icon::svg('clock', 12) !!}{{ time_range($ev) }}</span>
                                @if ($ev->group_name)<span class="ev-badge" style="--c: {{ $ev->color }}">{{ $ev->group_name }}</span>@endif
                            </div>
                            <b>{{ $ev->title }}</b>
                            <div class="ev-tile-bottom">
                                <button type="button" class="btn btn-light btn-xs" data-ev-open="e-{{ $ev->id }}">Details</button>
                                @if ($ev->location)<span class="ev-loc">{!! Icon::svg('building', 12) !!}{{ $ev->location }}</span>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
                </div>
            @empty
                <p class="empty pad">In den nächsten 7 Tagen keine Termine.</p>
            @endforelse
            </div>
            <div class="card-foot"><a href="{{ route('events.index') }}">Alle Termine anzeigen ›</a> · <a href="{{ route('events.ical') }}">{!! Icon::svg('download', 14) !!}iCal</a></div>
        </section>

        <section class="card card-week">
            <h2 class="card-head">{!! Icon::svg('building', 16) !!}Reservierte Räume <small class="muted">nächste 7 Tage</small></h2>
            <div class="ov-body">
            @forelse ($resByDay as $day => $items)
                <div class="ov-day">
                <div class="list-head">{{ EC_WEEKDAYS[dt($day)->dayOfWeek] }}, {{ dt($day)->format('d.m.') }}{{ $day === $today->format('Y-m-d') ? ' · heute' : '' }}</div>
                @php
                    $floors = $items->groupBy(fn ($r) => $r->floor ?: ($r->group_name ?: 'Weitere'))->sortBy(fn ($list, $name) => [$floorOrder[$name] ?? 9, $name]);
                @endphp
                @foreach ($floors as $floor => $list)
                    <div class="floor-row">
                        <div class="floor-name">{{ $floor }}</div>
                        <div class="floor-items">
                            @foreach ($list as $r)
                                @php
                                    $tip = collect([$r->resource_name, dt($r->starts_at)->format('H:i').'–'.dt($r->ends_at)->format('H:i').($r->status === 'pending' ? ' (Anfrage)' : ''),
                                        $r->purpose ? 'Beschreibung: '.$r->purpose : null, ($r->contact_name && auth()->check()) ? 'Reserviert von: '.$r->contact_name : null])->filter()->implode("\n");
                                @endphp
                                <div class="res-chip{{ $r->status === 'pending' ? ' pending' : '' }}" style="--c: {{ $r->color }}" data-tip="{{ $tip }}">
                                    <span class="res-when">{{ dt($r->starts_at)->format('H:i') }}–{{ dt($r->ends_at)->format('H:i') }}</span>
                                    <b>{{ Str::before($r->resource_name, ' ') }}</b>
                                    @if (Str::contains($r->resource_name, ' '))<span class="muted">{{ Str::limit(Str::after($r->resource_name, ' '), 40) }}</span>@endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
                </div>
            @empty
                <p class="empty pad">In den nächsten 7 Tagen sind keine Räume reserviert.</p>
            @endforelse
            </div>
            <div class="card-foot"><a href="{{ route('reservations.index') }}">Alle Reservationen ›</a></div>
        </section>
    </div>

    @foreach ($weekEvents as $ev)
        <dialog class="news-modal ev-modal" id="e-{{ $ev->id }}" aria-label="{{ $ev->title }}" data-q="{{ $ev->location }}" data-fallback="{{ $address }}">
            <form method="dialog" class="news-modal-head" style="background: {{ $ev->color }}">
                <h3>{{ $ev->title }}<small>{{ EC_WEEKDAYS[dt($ev->starts_at)->dayOfWeek] }}, {{ dt($ev->starts_at)->format('d.m.Y') }} · {{ time_range($ev) }}</small></h3>
                <button class="btn btn-light btn-icon" aria-label="Schliessen">{!! Icon::svg('x', 14) !!}</button>
            </form>
            <div class="ev-detail-meta">
                @if ($ev->group_name)<span class="ev-badge" style="--c: {{ $ev->color }}">{{ $ev->group_name }}</span>@endif
                @if ($ev->location)<span class="ev-loc">{!! Icon::svg('building', 13) !!}{{ $ev->location }}</span>@endif
                @if ($ev->url)<a href="{{ $ev->url }}" target="_blank" rel="noopener noreferrer">{!! Icon::svg('globe', 13) !!}Webseite</a>@endif
            </div>
            @if ($ev->location || $address)<div class="ev-map" data-map><span class="muted small">Karte wird geladen …</span></div>@endif
            @if ($plain($ev->description))<div class="ev-desc">{!! nl2br(e(trim((string) $ev->description))) !!}</div>@else<p class="muted">Keine weitere Beschreibung.</p>@endif
        </dialog>
    @endforeach

    <script>
        (() => {
            // Details-Dialog; die Karte wird erst beim Öffnen geladen (OpenStreetMap, Ort über Nominatim gesucht)
            const mapFor = async (dlg) => {
                const box = dlg.querySelector('[data-map]'); if (!box || box.dataset.done) return; box.dataset.done = '1';
                const find = async (q) => { if (!q) return null; try { const r = await fetch('https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&q=' + encodeURIComponent(q)); const j = await r.json(); return j[0] || null; } catch (e) { return null; } };
                const hit = (await find(dlg.dataset.q)) || (await find(dlg.dataset.fallback));
                if (!hit) { box.innerHTML = '<span class="muted small">Keine Karte gefunden.</span>'; return; }
                const lat = +hit.lat, lon = +hit.lon, d = 0.004;
                box.innerHTML = '<iframe title="Karte" loading="lazy" src="https://www.openstreetmap.org/export/embed.html?bbox=' + [lon - d, lat - d * 0.7, lon + d, lat + d * 0.7].join('%2C') + '&layer=mapnik&marker=' + lat + '%2C' + lon + '"></iframe>'
                    + '<a class="small" target="_blank" rel="noopener noreferrer" href="https://www.openstreetmap.org/?mlat=' + lat + '&mlon=' + lon + '#map=17/' + lat + '/' + lon + '">Grössere Karte</a>';
            };
            document.querySelectorAll('[data-ev-open]').forEach((b) => b.addEventListener('click', () => { const d = document.getElementById(b.dataset.evOpen); d.showModal(); mapFor(d); }));
            document.querySelectorAll('.news-modal').forEach((d) => d.addEventListener('click', (e) => { if (e.target === d) d.close(); }));
            // Wochenübersicht und Räume füllen die Höhe bis zum Bildschirmrand; Tage, die nicht mehr passen, entfallen (Link unten bleibt)
            const cards = [...document.querySelectorAll('.ov-top .card-week')];
            const fit = () => {
                cards.forEach((c) => { c.style.height = ''; });
                if (window.innerWidth < 1024) { cards.forEach((c) => c.querySelectorAll('.ov-day').forEach((d) => (d.hidden = false))); return; }
                const top = cards[0].getBoundingClientRect().top;
                const h = Math.max(window.innerHeight - top - 28, 320);
                cards.forEach((c) => {
                    c.style.height = h + 'px';
                    const body = c.querySelector('.ov-body'), days = [...c.querySelectorAll('.ov-day')];
                    days.forEach((d) => (d.hidden = false));
                });
            };
            let t; window.addEventListener('resize', () => { clearTimeout(t); t = setTimeout(fit, 80); });
            fit(); setTimeout(fit, 300);
        })();
    </script>
@endsection
