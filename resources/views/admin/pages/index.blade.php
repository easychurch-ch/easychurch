@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Infoseiten')

@section('content')
    <div class="page-head">
        <div>
            <h1>Infoseiten</h1>
            <p class="muted">Seiten (Markdown) und externe Links erscheinen als Kacheln im Portal – je nach Sichtbarkeit für alle, Angemeldete oder Mitarbeitende. Die News der Übersicht pflegst du unter <a href="{{ route('admin.news') }}">News</a>.</p>
        </div>
        <a class="btn btn-primary" href="{{ route('admin.pages.create') }}">{!! Icon::svg('plus', 15) !!}Neue Seite</a>
    </div>

    <x-list-view :list="$list" :result="$result" :action="route('admin.pages')" />

    <section class="card pf-section" style="margin-top:24px" id="links">
        <h2><span class="pf-ic">{!! Icon::svg('globe', 16) !!}</span>Externe Links <small class="muted">{{ $links->count() }}</small></h2>
        <p class="hint" style="margin-bottom:12px">Homepage, Ordner, Formulare … je Link eine eigene Kachel im Portal.</p>
        @if ($errors->any())<div class="alert alert-danger" role="alert" style="margin-bottom:12px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
        <table class="table compact">
            <thead><tr><th>Titel</th><th>Adresse</th><th>Sichtbar für</th><th class="num">Reihenfolge</th><th></th></tr></thead>
            <tbody>
            @foreach ($links as $l)
                <tr>
                    <td><b>{{ $l->title }}</b>@if ($l->description)<br><small class="muted">{{ $l->description }}</small>@endif</td>
                    <td><a href="{{ $l->url }}" target="_blank" rel="noopener noreferrer">{{ \Illuminate\Support\Str::limit($l->url, 48) }}</a></td>
                    <td>{{ __('portal.visibility.'.$l->visibility) }}</td>
                    <td class="num">{{ $l->sort_order }}</td>
                    <td class="nowrap"><a class="btn-link" href="{{ route('admin.pages', ['link' => $l->id]) }}#link-form">Bearbeiten</a>
                        <form class="inline" method="post" action="{{ route('admin.links.destroy', $l->id) }}">@csrf @method('delete')<button class="btn-link" style="color:var(--danger)" data-confirm="Link «{{ $l->title }}» löschen?">Löschen</button></form></td>
                </tr>
            @endforeach
            @if ($links->isEmpty())<tr><td colspan="5" class="empty">Noch keine Links.</td></tr>@endif
            </tbody>
        </table>

        <form method="post" action="{{ route('admin.links.save') }}" id="link-form" style="margin-top:16px">
            @csrf
            @if ($editLink)<input type="hidden" name="id" value="{{ $editLink->id }}">@endif
            <h3 style="margin:0 0 8px">{{ $editLink ? 'Link bearbeiten' : 'Neuer Link' }}</h3>
            <div class="pf-grid">
                <label class="field pf-2">Titel *<input name="title" value="{{ old('title', $editLink->title ?? '') }}" required maxlength="255"></label>
                <label class="field pf-2">Adresse *<input type="url" name="url" value="{{ old('url', $editLink->url ?? '') }}" required maxlength="500" placeholder="https://…"></label>
                <label class="field pf-2">Beschreibung<input name="description" value="{{ old('description', $editLink->description ?? '') }}" maxlength="255"></label>
                <label class="field pf-1">Sichtbar für
                    <select name="visibility">@foreach (\App\Modules\Portal\PortalLists::VISIBILITY as $v)<option value="{{ $v }}" @selected(old('visibility', $editLink->visibility ?? 'community') === $v)>{{ __('portal.visibility.'.$v) }}</option>@endforeach</select></label>
                <label class="field pf-1">Reihenfolge<input type="number" name="sort_order" value="{{ old('sort_order', $editLink->sort_order ?? 100) }}" min="0" max="9999"></label>
            </div>
            <div class="actions"><button class="btn btn-primary">Speichern</button>@if ($editLink)<a class="btn" href="{{ route('admin.pages') }}">Abbrechen</a>@endif</div>
        </form>
    </section>
@endsection
