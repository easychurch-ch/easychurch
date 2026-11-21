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
        @guest
            <a class="btn btn-lime" href="{{ request()->url() }}?login=1" data-open-login>{!! Icon::svg('user', 15) !!}Anmelden</a>
        @else
            <a class="btn btn-lime" href="{{ route('overview') }}">{!! Icon::svg('home', 15) !!}Zur Übersicht</a>
        @endguest
    </section>

    <div class="app-grid">
        @foreach ($cards as $card)
            @php [$icon, $name, $desc, $href, $cls, $count, $lock, $chips, $ext] = array_pad($card, 9, false); @endphp
            <article class="app-card {{ $cls }}">
                <a class="app-cover" @if ($ext) target="_blank" rel="noopener noreferrer" @endif href="{{ $lock && ! $user ? request()->url().'?login=1' : $href }}" @if ($lock && ! $user) data-open-login @endif aria-label="{{ $name }} öffnen"></a>
                <div class="app-top">
                    <span class="app-icon">{!! Icon::svg($icon, 22) !!}</span>
                    @if ($lock)
                        <span class="lock-badge">{!! Icon::svg('lock', 12) !!}Anmeldung</span>
                    @elseif ($count)
                        <span class="app-count"><b>{{ $count[0] }}</b><small>{{ $count[1] }}</small></span>
                    @endif
                </div>
                <h2>{{ $name }}</h2>
                <p>{{ $desc }}</p>
                @if ($chips)
                    <div class="app-foot"><div class="chips">
                        @foreach ($chips as [$h, $i, $l])<a class="chip" href="{{ $h }}">{!! Icon::svg($i, 12) !!}{{ $l }}</a>@endforeach
                    </div></div>
                @endif
                <span class="app-arrow">{!! Icon::svg('chev-right', 14) !!}</span>
            </article>
        @endforeach
    </div>
@endsection
