@extends('layouts.app')

@section('title', __('nav.security'))

@php
    use App\Support\Security\Finding;
    use App\Support\Security\LibraryCheck;
    use App\Support\Security\PhpFunctions;
    use App\Support\Security\PortChecks;
    use App\Support\Security\SecurityCheck;
    use App\Support\Security\SecurityChecklist;
    $time = fn (?string $at) => $at ? \Illuminate\Support\Carbon::parse($at)->format('d.m.Y H:i') : null;
@endphp

@section('content')
    <h1 style="margin-bottom:18px">{{ __('nav.security') }}</h1>

    <x-todo-banner route="admin.security" />

    @if (session('error'))<p class="error-text" role="alert">{{ session('error') }}</p>@endif

    <section class="card pad sec-top">
        <div class="sec-counts" role="status">
            @foreach (Finding::STATUS as $s => $label)
                <span class="sec-count sec-{{ $s }}"><b>{{ $count[$s] }}</b> {{ $label }}</span>
            @endforeach
            <span class="sec-count {{ $open ? 'sec-warn' : 'sec-ok' }}"><b>{{ $total - $open }}/{{ $total }}</b> von Hand bestätigt</span>
        </div>
        <form method="post" action="{{ route('admin.security.hosting') }}" class="sec-hosting">
            @csrf @method('put')
            <label for="sec-hosting">easychurch läuft auf</label>
            <select class="input inline-select" id="sec-hosting" name="hosting" data-autosubmit>
                @foreach (SecurityChecklist::HOSTING as $k => $label)<option value="{{ $k }}" @selected($k === $hosting)>{{ $label }}</option>@endforeach
            </select>
            <noscript><button class="btn" type="submit">Speichern</button></noscript>
        </form>
    </section>

    <h2 class="sec-title" id="automatisch">1. Automatische Prüfung</h2>
    <div class="sec-actions">
        <form method="post" action="{{ route('admin.security.run') }}" data-busy>
            @csrf
            <button class="btn btn-primary" type="submit">Jetzt prüfen</button>
            <span class="busy" role="status"><span class="spinner"></span> Prüfung läuft, das kann bis zu einer Minute dauern …</span>
        </form>
        <span class="small muted">{{ $state['at'] ? 'Zuletzt geprüft am '.$time($state['at']).($outdated ? ', das ist über '.SecurityCheck::MAX_AGE.' Tage her.' : '.') : 'Noch nie geprüft.' }} easychurch sieht nur nach und ändert nichts.</span>
    </div>
    <div class="sec-grid">
        <section class="card pad"><h2>Bibliotheken <span class="small muted">täglich geprüft</span></h2>@include('admin.partials.security-findings', ['findings' => [LibraryCheck::finding()]])</section>
        @foreach (SecurityCheck::AREAS as $area => $title)
            @if (! empty($state['areas'][$area]))
                <section class="card pad"><h2>{{ $title }}</h2>@include('admin.partials.security-findings', ['findings' => $state['areas'][$area]])</section>
            @endif
        @endforeach
    </div>

    <h2 class="sec-title" id="aussen">2. Prüfung von aussen</h2>
    <section class="card pad">
        @if ($host)
            <p>Zwei fremde Dienste melden, welche Ports von <b>{{ $host }}</b> aus dem Internet erreichbar sind:
                @foreach (PortChecks::SERVICES as $name => $url)<a href="{{ $url }}" target="_blank" rel="noopener noreferrer">{{ $name }}</a>{{ $loop->last ? '.' : ' und ' }}@endforeach
                Sie erfahren dabei die Adresse des Servers, aber keine Personendaten.</p>
            <div class="sec-actions">
                <form method="post" action="{{ route('admin.security.external') }}" data-busy>
                    @csrf
                    <button class="btn" type="submit">Von aussen prüfen</button>
                    <span class="busy" role="status"><span class="spinner"></span> Prüfung läuft …</span>
                </form>
                <span class="small muted">{{ $external['at'] ? 'Zuletzt geprüft am '.$time($external['at']).'.' : 'Noch nie geprüft.' }}</span>
            </div>
            @if ($external['findings'])@include('admin.partials.security-findings', ['findings' => Finding::sort($external['findings'])])@endif
            <p class="small muted">Verschlüsselung und Kopfzeilen im Detail (die Adresse geht an die jeweilige Seite):
                <a href="https://www.ssllabs.com/ssltest/analyze.html?d={{ urlencode($host) }}&amp;hideResults=on" target="_blank" rel="noopener noreferrer">SSL Labs</a>,
                <a href="https://developer.mozilla.org/en-US/observatory/analyze?host={{ urlencode($host) }}" target="_blank" rel="noopener noreferrer">HTTP Observatory von Mozilla</a></p>
        @else
            <p>Die Adresse von easychurch (<code>{{ config('app.url') }}</code>) ist nur im internen Netz gültig und lässt sich von aussen nicht prüfen.</p>
        @endif
    </section>

    <h2 class="sec-title" id="bestaetigen">3. Von Hand bestätigen</h2>
    <form method="post" action="{{ route('admin.security.confirm') }}" id="sec-form">
        @csrf @method('put')
        <div class="sec-grid">
            @foreach ($checklist as $title => $items)
                <section class="card pad">
                    <h2>{{ $title }}</h2>
                    <ul class="sec-list">
                        @foreach ($items as $i)
                            <li class="sec-check{{ $i['state'] === 'open' ? '' : ' is-done' }}">
                                <input type="hidden" name="shown[]" value="{{ $i['key'] }}">
                                <label class="check">
                                    <input type="checkbox" name="done[]" value="{{ $i['key'] }}" @checked($i['state'] === 'done')>
                                    <span>{{ $i['text'] }}<small>{{ $i['hint'] }}</small></span>
                                </label>
                                <div class="sec-meta">
                                    <label><input type="checkbox" name="na[]" value="{{ $i['key'] }}" @checked($i['state'] === 'na')> trifft nicht zu</label>
                                    <span>@if ($i['overdue'])<b class="text-warning">wieder fällig,</b> zuletzt {{ $time($i['at']) }}, {{ $i['by'] }}@elseif ($i['at']){{ $time($i['at']) }}, {{ $i['by'] }}@elseif ($i['months']){{ $i['months'] === 1 ? 'jeden Monat' : ($i['months'] === 12 ? 'jedes Jahr' : 'alle '.$i['months'].' Monate') }}@endif</span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
        <div class="sec-save"><button class="btn btn-primary" type="submit">Speichern</button></div>
    </form>

    <script>
        // Prüfung dauert: Knopf sperren und Anzeige einblenden
        document.querySelectorAll('form[data-busy]').forEach((f) => f.addEventListener('submit', () => { f.classList.add('is-busy'); f.querySelector('button').disabled = true; }));
        // «gemacht» und «trifft nicht zu» schliessen sich aus
        document.getElementById('sec-form').addEventListener('change', (e) => {
            if (!e.target.checked) return;
            e.target.closest('.sec-check').querySelectorAll('input[type=checkbox]').forEach((b) => { if (b !== e.target) b.checked = false; });
        });
    </script>

    <h2 class="sec-title" id="php-funktionen">4. PHP-Funktionen</h2>
    <section class="card pad">
        <p>Diese Funktionen braucht easychurch im Webserver nicht. Trag die Zeile im PHP-Profil bei <code>disable_functions</code> ein, dann kann ein Angreifer über PHP keine Befehle auf dem Server starten.</p>
        <div class="sec-line"><code>{{ $line }}</code><button class="btn" type="button" data-copy="{{ $line }}">Kopieren</button></div>
        <ul class="small">
            <li><b>Synology:</b> Web Station → Skriptspracheneinstellungen → PHP-Profil bearbeiten.</li>
            <li><b>Eigener Server:</b> in der php.ini des Webservers. In <code>.user.ini</code> und <code>.htaccess</code> wirkt der Eintrag nicht.</li>
            <li><b>Provider:</b> Oft lässt sich das nicht einstellen. Dann ist hier nichts zu tun.</li>
        </ul>
        <p class="alert alert-info"><b>Nicht bei der geplanten Aufgabe eintragen.</b> Sie braucht <code>proc_open</code>. Ist es dort gesperrt, meldet die Aufgabe Erfolg, aber Backup und Update-Prüfung laufen nicht.</p>
        <div class="table-scroll">
            <table class="data">
                <thead><tr><th>Funktion</th><th>Webserver</th><th>Wofür</th></tr></thead>
                <tbody>
                    @foreach (PhpFunctions::REQUIRED as $f => $why)<tr><td><code>{{ $f }}</code></td><td>nötig</td><td>{{ $why }}</td></tr>@endforeach
                    @foreach (PhpFunctions::OPTIONAL as $f => $why)<tr><td><code>{{ $f }}</code></td><td>nur bei Bedarf</td><td>{{ $why }}</td></tr>@endforeach
                    @foreach (PhpFunctions::SCHEDULER as $f => $why)<tr><td><code>{{ $f }}</code></td><td>sperren</td><td>{{ $why }} (nur Kommandozeile)</td></tr>@endforeach
                </tbody>
            </table>
        </div>
        <p class="hint">Nötige Erweiterungen: {{ implode(', ', PhpFunctions::EXTENSIONS) }}. Empfohlen: intl, gd. Plugins aus anderen Quellen können weitere Funktionen brauchen.</p>
    </section>
@endsection
