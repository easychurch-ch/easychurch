@extends('layouts.app')
@php use App\Support\Icon; $n = $edit ?: ($isNew ? (object) [] : null); @endphp

@section('title', 'Infoseiten')

@section('content')
    <div class="page-head"><h1>Infoseiten <small>Verwaltung</small></h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <div class="admin-grid">
        <section class="card table-wrap">
            <div class="card-tools"><a class="btn btn-dark btn-sm" href="{{ route('admin.news', ['new' => 1]) }}">{!! Icon::svg('plus', 14) !!}Neue Infoseite</a></div>
            <table class="table">
                <thead><tr><th>Titel</th><th>Datum</th><th>Sichtbar</th><th>Reihenfolge</th></tr></thead>
                <tbody>
                @foreach ($news as $r)
                    <tr><td><a href="{{ route('admin.news', ['edit' => $r->id]) }}"><b>{{ $r->title }}</b></a>@if ($r->subtitle) <small class="muted">{{ $r->subtitle }}</small>@endif</td>
                        <td>{{ $r->published_on ? dt($r->published_on)->format('d.m.Y') : '' }}</td><td>{{ $r->is_visible ? 'Ja' : 'Nein' }}</td><td class="num">{{ $r->sort_order }}</td></tr>
                @endforeach
                @if ($news->isEmpty())<tr><td colspan="4" class="empty">Noch keine Infoseiten.</td></tr>@endif
                </tbody>
            </table>
        </section>
        <section class="card pad">
            @if ($n === null)
                <h2 class="h2">Infoseiten</h2>
                <p class="muted">Infoseiten erscheinen als News auf der Übersicht. Wähle links einen Eintrag oder lege eine neue an.</p>
            @else
                <h2 class="h2">{{ isset($n->id) ? 'Infoseite bearbeiten' : 'Neue Infoseite' }}</h2>
                <form method="post" action="{{ route('admin.news.save') }}">
                    @csrf
                    <input type="hidden" name="id" value="{{ $n->id ?? '' }}">
                    <label for="n-title">Titel *</label><input id="n-title" name="title" maxlength="70" value="{{ old('title', $n->title ?? '') }}" required>
                    <label for="n-sub">Untertitel</label><input id="n-sub" name="subtitle" maxlength="90" value="{{ old('subtitle', $n->subtitle ?? '') }}">
                    <label for="n-body">Text <small class="muted">(einfaches HTML erlaubt: &lt;p&gt; &lt;b&gt; &lt;a&gt; &lt;ol&gt; &lt;mark&gt; …)</small></label>
                    <textarea id="n-body" name="body_html" rows="10">{{ old('body_html', $n->body_html ?? '') }}</textarea>
                    <div class="form-grid">
                        <div class="form-row"><label for="n-author">Autor</label><input id="n-author" name="author" value="{{ old('author', $n->author ?? auth()->user()->name) }}"></div>
                        <div class="form-row"><label for="n-date">Datum</label><input id="n-date" type="date" name="published_on" value="{{ old('published_on', $n->published_on ?? date('Y-m-d')) }}"></div>
                        <div class="form-row"><label for="n-sort">Reihenfolge</label><input id="n-sort" type="number" name="sort_order" value="{{ old('sort_order', $n->sort_order ?? 0) }}"></div>
                        <div class="form-row"><label class="check-inline"><input type="checkbox" name="is_visible" value="1" @checked(old('is_visible', $n->is_visible ?? true))> Auf der Übersicht anzeigen</label></div>
                    </div>
                    <div class="form-actions"><button class="btn btn-dark">Speichern</button></div>
                </form>
                @isset($n->id)
                    <form method="post" action="{{ route('admin.news.destroy', $n->id) }}">@csrf @method('delete')<button class="btn btn-danger btn-sm" data-confirm="Infoseite löschen?">{!! Icon::svg('trash', 13) !!}Löschen</button></form>
                @endisset
            @endif
        </section>
    </div>
@endsection
