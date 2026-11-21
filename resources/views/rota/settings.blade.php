@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Einstellungen Dienstplan')

@section('content')
    <div class="page-head"><h1>Einstellungen <small>Dienstplan</small></h1></div>

    <nav class="md-tabs" style="margin-bottom:16px">
        <a class="md-tab{{ $tab === 'user' ? ' on' : '' }}" href="{{ route('rota.settings') }}">Benutzer-Einstellungen</a>
        <a class="md-tab{{ $tab === 'global' ? ' on' : '' }}" href="{{ route('rota.settings', ['tab' => 'global']) }}">Globale Einstellungen</a>
    </nav>
    @if ($errors->any())<div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    @if ($tab === 'user')
        <form method="post" action="{{ route('rota.settings.user') }}" class="card pf-section" style="max-width:820px">
            @csrf
            <h2><span class="pf-ic">{!! Icon::svg('user', 16) !!}</span>Nur für mich</h2>
            <div class="pf-grid">
                <label class="field pf-4">Standard-Ansicht <span class="hint">Was erscheint, wenn du auf «Dienstplan» klickst (Portal und Menü).</span>
                    <select name="default_view">@foreach ($views as $k => $l)<option value="{{ $k }}" @selected(old('default_view', $prefs['default_view']) === $k)>{{ $l }}</option>@endforeach</select></label>
                <label class="field pf-2">Namensformat beim Einteilen
                    <select name="name_format">@foreach ($formats as $k => $l)<option value="{{ $k }}" @selected(old('name_format', $prefs['name_format']) === $k)>{{ $l }}</option>@endforeach</select></label>
                <label class="field pf-2">Personen-Auswahl sortieren nach
                    <select name="person_sort"><option value="first" @selected($prefs['person_sort'] === 'first')>Vorname</option><option value="last" @selected($prefs['person_sort'] === 'last')>Nachname</option></select></label>
            </div>
            <div class="actions"><button class="btn btn-primary">Speichern</button></div>
        </form>
    @else
        <form method="post" action="{{ route('rota.settings.global') }}" class="card pf-section" style="max-width:820px">
            @csrf
            <h2><span class="pf-ic">{!! Icon::svg('settings', 16) !!}</span>Für alle</h2>
            <fieldset class="pf-grid" style="border:0;padding:0;margin:0" @disabled(! $canGlobal)>
                <label class="field pf-4">Hinweistext im Konsensus
                    <textarea name="consensus_description" rows="3" maxlength="2000" placeholder="z. B. Konsensus ist wie Doodle: Gib an, wann du Einsatz leisten kannst.">{{ old('consensus_description', $global['consensus_description']) }}</textarea>
                    <span class="hint">Erscheint auf der Verfügbarkeits-Seite über allen Diensten. Pro Dienst gibt es zusätzlich einen eigenen Hinweis.</span></label>
                <label class="field pf-2">Antworten der anderen im Konsensus
                    <select name="consensus_counts">
                        <option value="none" @selected($global['consensus_counts'] === 'none')>Nicht anzeigen</option>
                        <option value="count" @selected($global['consensus_counts'] === 'count')>Nur Anzahl (Ja / Vielleicht / Nein)</option>
                        <option value="names" @selected($global['consensus_counts'] === 'names')>Anzahl mit Namen</option>
                    </select></label>
                <label class="field pf-2">iCal-Abo: vergangene Einsätze
                    <select name="ical_past_days">@foreach ([0 => 'Nur ab heute', 30 => '30 Tage zurück', 90 => '90 Tage zurück', 365 => '1 Jahr zurück'] as $k => $l)<option value="{{ $k }}" @selected($global['ical_past_days'] === $k)>{{ $l }}</option>@endforeach</select></label>
            </fieldset>
            @if ($canGlobal)<div class="actions"><button class="btn btn-primary">Speichern</button></div>@else<p class="hint">Globale Einstellungen ändert die Systemadministration.</p>@endif
        </form>
    @endif
@endsection
