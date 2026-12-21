@extends('layouts.app')
@php use App\Support\Icon; @endphp
@section('title', 'Hilfe')

@section('content')
    <div class="page-head">
        <h1>Hilfe <small>Antworten auf die häufigsten Fragen. Auf jeder Seite öffnet das blaue {!! Icon::svg('info', 14, 'ic help-inline') !!} die passende Hilfe.</small></h1>
        <a class="btn btn-light" href="{{ route('home', ['tour' => 1]) }}">{!! Icon::svg('grid', 15) !!}{{ __('tour.start') }}</a>
    </div>

    <div class="help-search card pad">
        <label for="help-q" class="sr-only">In der Hilfe suchen</label>
        <div class="help-search-row">
            {!! Icon::svg('search', 18) !!}
            <input id="help-q" type="search" placeholder="Wonach suchst du? Zum Beispiel «Passwort», «Dienst tauschen», «Raum reservieren»" autocomplete="off">
        </div>
        <nav class="help-toc" aria-label="Themen">
            @foreach ($areas as $area)
                <div class="help-toc-area">
                    <span class="help-toc-title">{{ $area['title'] }}</span>
                    @foreach ($area['topics'] as $t)
                        <a class="help-chip" href="#{{ $t['key'] }}">{{ $t['title'] }}</a>
                    @endforeach
                </div>
            @endforeach
        </nav>
    </div>
    <p class="muted help-empty" id="help-empty" hidden>Dazu haben wir nichts gefunden. Versuch es mit einem anderen Wort.</p>

    @foreach ($areas as $area)
        <section class="help-area" data-help-area>
            <h2 class="help-area-title">{{ $area['title'] }}</h2>
            <div class="help-grid">
                @foreach ($area['topics'] as $t)
                    <article class="card pad help-card{{ $current === $t['key'] ? ' help-current' : '' }}" id="{{ $t['key'] }}" data-help-card>
                        <h3>{{ $t['title'] }}@if ($current === $t['key'])<span class="tag">Diese Seite</span>@endif</h3>
                        @include('help.topic', ['t' => $t, 'open' => false])
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach

    @if (auth()->user() && \Illuminate\Support\Facades\Gate::allows('chat.use') && \Illuminate\Support\Facades\Route::has('chat.index'))
        <p class="muted help-more">Deine Frage ist nicht dabei? Schreib sie im <a href="{{ route('chat.index') }}">Austausch</a> in den Kanal «Support» – dort hilft dir jemand weiter.</p>
    @else
        <p class="muted help-more">Deine Frage ist nicht dabei? Das Sekretariat hilft dir gerne weiter.</p>
    @endif

    <script>
        (() => {
            const q = document.getElementById('help-q'), empty = document.getElementById('help-empty');
            const cards = [...document.querySelectorAll('[data-help-card]')];
            const norm = (s) => s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            const run = () => {
                const words = norm(q.value.trim()).split(/\s+/).filter(Boolean);
                let any = false;
                cards.forEach((c) => {
                    const title = norm(c.querySelector('h3').textContent + ' ' + (c.querySelector('.help-intro')?.textContent || ''));
                    let hit = false;
                    c.querySelectorAll('.help-q').forEach((d) => {
                        const text = norm(d.textContent);
                        const ok = !words.length || words.every((w) => text.includes(w) || title.includes(w));
                        d.hidden = !ok;
                        d.open = words.length > 0 && words.every((w) => text.includes(w));
                        hit = hit || ok;
                    });
                    if (!words.length || words.every((w) => title.includes(w))) hit = true;
                    c.hidden = !hit;
                    any = any || hit;
                });
                document.querySelectorAll('[data-help-area]').forEach((a) => { a.hidden = ![...a.querySelectorAll('[data-help-card]')].some((c) => !c.hidden); });
                document.querySelector('.help-toc').hidden = words.length > 0;
                empty.hidden = any;
            };
            q.addEventListener('input', run);
            const target = location.hash ? document.getElementById(location.hash.slice(1)) : null;
            if (target) { target.classList.add('help-current'); target.scrollIntoView({ block: 'start' }); }
        })();
    </script>
@endsection
