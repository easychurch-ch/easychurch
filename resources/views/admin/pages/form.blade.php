@extends('layouts.app')
@php
    use App\Support\Icon;
    $p = $page;
    $val = fn ($f, $d = '') => old($f, $p->{$f} ?? $d);
@endphp

@section('title', $p ? $p->title : 'Neue Seite')

@section('content')
    <a class="back" href="{{ route('admin.pages') }}">← Alle Infoseiten</a>
    <div class="page-head"><h1>{{ $p ? $p->title : 'Neue Infoseite' }}</h1>
        @if ($p && $p->published)<a class="btn btn-light" href="{{ route('info.show', $p->slug) }}" target="_blank">{!! Icon::svg('globe', 15) !!}Seite ansehen</a>@endif</div>

    @if ($errors->any())<div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <form method="post" action="{{ $p ? route('admin.pages.update', $p->id) : route('admin.pages.store') }}" class="pf" id="page-form">
        @csrf
        @if ($p) @method('put') @endif
        <div class="pf-main stack">
            <section class="card pf-section">
                <h2><span class="pf-ic">{!! Icon::svg('book', 16) !!}</span>Inhalt</h2>
                <div class="pf-grid">
                    <label class="field pf-4">Titel *<input name="title" id="pg-title" value="{{ $val('title') }}" required maxlength="255" @if (! $p) autofocus @endif></label>
                    <div class="field pf-4">
                        <div class="md-tabs" role="tablist"><button type="button" class="md-tab on" data-md="edit">Schreiben</button><button type="button" class="md-tab" data-md="preview">Vorschau</button></div>
                        <textarea name="content_markdown" id="pg-md" rows="18" class="md-area" placeholder="Markdown: # Titel, **fett**, - Listen, [Link](https://…)">{{ $val('content_markdown') }}</textarea>
                        <div id="pg-preview" class="prose md-preview" hidden></div>
                        <span class="hint">Markdown. HTML wird entfernt, Links nur mit http(s) oder mailto.</span>
                    </div>
                </div>
            </section>
        </div>
        <aside class="pf-side stack">
            <div class="card pad">
                <label class="chk"><input type="checkbox" name="published" value="1" @checked((bool) $val('published', false))> <span><b>Veröffentlicht</b></span></label>
                <label class="field" style="margin-top:12px">Sichtbar für
                    <select name="visibility">@foreach (\App\Modules\Portal\PortalLists::VISIBILITY as $v)<option value="{{ $v }}" @selected($val('visibility', 'community') === $v)>{{ __('portal.visibility.'.$v) }}</option>@endforeach</select></label>
                <label class="field">Kurzname (Adresse) *<input name="slug" id="pg-slug" value="{{ $val('slug') }}" required maxlength="80" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="gottesdienst-zeiten"><span class="hint">/info/<b>{{ $val('slug') ?: '…' }}</b></span></label>
                <label class="field">Reihenfolge<input type="number" name="sort_order" value="{{ $val('sort_order', 100) }}" min="0" max="9999"></label>
                <div class="actions"><button class="btn btn-primary" type="submit">Speichern</button>
                    @if ($p)<button class="btn-link" style="color:var(--danger)" form="page-delete" data-confirm="Seite «{{ $p->title }}» löschen?">Löschen</button>@endif</div>
            </div>
        </aside>
    </form>
    @if ($p)<form id="page-delete" method="post" action="{{ route('admin.pages.destroy', $p->id) }}">@csrf @method('delete')</form>@endif

    <script>
        (() => {
            const md = document.getElementById('pg-md'), prev = document.getElementById('pg-preview'), tok = document.querySelector('#page-form [name=_token]').value;
            const slug = document.getElementById('pg-slug'), title = document.getElementById('pg-title');
            // Neuer Kurzname aus dem Titel, solange er nicht von Hand geändert wurde
            let manual = slug.value !== '';
            slug.addEventListener('input', () => (manual = true));
            title.addEventListener('input', () => { if (!manual) slug.value = title.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''); });
            document.querySelectorAll('.md-tab').forEach((b) => b.addEventListener('click', async () => {
                document.querySelectorAll('.md-tab').forEach((x) => x.classList.toggle('on', x === b));
                const show = b.dataset.md === 'preview';
                md.hidden = show; prev.hidden = !show;
                if (show) {
                    const r = await fetch(@json(route('admin.pages.preview')), { method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-CSRF-TOKEN': tok }, credentials: 'same-origin', body: 'md=' + encodeURIComponent(md.value) });
                    prev.innerHTML = await r.text();
                }
            }));
        })();
    </script>
@endsection
