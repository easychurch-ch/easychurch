@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Portal')

@section('content')
    <section class="hero">
        <div class="hero-text">
            <div class="hero-date">{{ mb_strtoupper(date_long($today)) }}</div>
            <h1>Willkommen</h1>
            <p>Alle Apps von {{ site_name() }} auf einen Blick.@if ($next) Nächster Termin: <b>{{ $next->title }}</b> am {{ EC_WEEKDAYS[dt($next->starts_at)->dayOfWeek] }}, {{ dt($next->starts_at)->format('d.m.') }} um {{ dt($next->starts_at)->format('H:i') }}@endif</p>
        </div>
        @unless ($user->isVisitor())
            <a class="btn btn-lime" href="{{ route('overview') }}">{!! Icon::svg('home', 15) !!}Zur Übersicht</a>
        @endunless
    </section>

    <div class="app-grid">
        @foreach ($cards as $card)
            @php [$icon, $name, $desc, $href, $cls, $count, $lock, $chips, $ext, $newsItem] = array_pad($card, 10, false); @endphp
            <article class="app-card {{ $cls }}" data-tile="{{ $name }}">
                @if ($newsItem)<button type="button" class="app-cover app-cover-btn" data-news-open="n-{{ $newsItem["id"] }}" aria-label="{{ $name }} öffnen"></button>@elseif ($href)<a class="app-cover" @if ($ext) target="_blank" rel="noopener noreferrer" @endif href="{{ $lock && ! $user ? request()->url().'?login=1' : $href }}" @if ($lock && ! $user) data-open-login @endif aria-label="{{ $name }} öffnen"></a>@endif
                <div class="app-head">
                    <span class="app-icon">{!! Icon::svg($icon, 20) !!}</span>
                    <div class="app-text">
                        <h2>{{ $name }}</h2>
                        <p @if (mb_strlen($desc) > 60) title="{{ $desc }}" @endif>{{ $desc }}</p>
                    </div>
                </div>
                @if ($chips)
                    <div class="app-foot"><div class="chips">
                        @foreach ($chips as $chip)<a class="chip" href="{{ $chip[0] }}" @if (! empty($chip[4])) title="{{ $chip[4] }}" @endif>{!! Icon::svg($chip[1], 12) !!}{{ $chip[2] }}@if (! empty($chip[3])) ({{ $chip[3] }})@endif</a>@endforeach
                    </div></div>
                @endif
                {{-- Unten links: Zahl, News-Datum oder Schloss --}}
                @if ($newsItem)
                    <div class="app-bottom"><span class="lock-badge news-badge">{!! Icon::svg('megaphone', 12) !!}News{{ $newsItem['date'] ? ' · '.$newsItem['date'] : '' }}</span></div>
                @elseif ($lock)
                    <div class="app-bottom"><span class="lock-badge">{!! Icon::svg('lock', 12) !!}Anmeldung</span></div>
                @elseif ($count)
                    <div class="app-bottom"><b>{{ $count[0] }}</b><small>{{ $count[1] }}</small></div>
                @endif
                @if ($href)<span class="app-arrow">{!! Icon::svg('chev-right', 14) !!}</span>@endif
            </article>
        @endforeach
    </div>
    @foreach ($cards as $card)
        @if (! empty($card[9]))
            @php $n = $card[9]; @endphp
            <dialog class="news-modal" id="n-{{ $n['id'] }}" aria-label="{{ $n['title'] }}">
                <form method="dialog" class="news-modal-head {{ $card[4] }}"><h3>{{ $n['title'] }}@if ($n['subtitle'])<small>{{ $n['subtitle'] }}</small>@endif</h3><button class="btn btn-light btn-icon" aria-label="Schliessen">{!! Icon::svg('x', 14) !!}</button></form>
                <div class="news-body">{!! $n['html'] !!}</div>
                <div class="news-meta"><span>{!! Icon::svg('author', 13) !!}{{ $n['author'] }}</span>@if ($n['date'])<span>{!! Icon::svg('clock', 13) !!}{{ $n['date'] }}</span>@endif</div>
            </dialog>
        @endif
    @endforeach
    <script>
        document.querySelectorAll('[data-news-open]').forEach((b) => b.addEventListener('click', () => document.getElementById(b.dataset.newsOpen).showModal()));
        document.querySelectorAll('.news-modal').forEach((d) => d.addEventListener('click', (e) => { if (e.target === d) d.close(); }));
    </script>
    @if (request()->boolean('tour') || \App\Support\Tour::due($user))
        @include('layouts.tour')
    @endif
@endsection
