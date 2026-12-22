{{-- Rahmen im Aufbau des Prototyps (legacy/templates/layout.php): Seitenleiste mit Untermenüs und Zahnrad-Panel,
     Kopfzeile mit Hell/Dunkel und Anmelde-Menü, Untermenü als Pillen und untere Leiste auf dem Handy. --}}
@php
    use App\Support\Icon;
    use App\Support\Navigation;
    $user = auth()->user();
    $nav = Navigation::for($user);
    $subtabs = collect($nav['tabs'])->firstWhere('active', true)['children'] ?? [];   // Untertabs des aktiven Tabs
    $hasAdmin = $nav['management'] || $nav['infrastructure'] || $nav['system'];
    $current = collect($nav['main'])->merge($nav['custom'])->firstWhere('active', true);
    $openLogin = ! $user && (request()->has('login') || $errors->has('username'));
    $theme = \App\Support\Design::current()['theme'] ?? 'light';
    $helpTopic = $user ? \App\Support\Help::forRequest() : null;
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@hasSection('title')@yield('title') · @endif{{ site_name() }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    <style id="design">{!! \App\Support\Design::css() !!}</style>
    <script>try{var t=localStorage.getItem('ec-theme')||@json($theme);if(t==='system')t=matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';if(t==='dark')document.documentElement.dataset.theme='dark'}catch(e){}</script>
</head>
<body class="page-{{ $nav['section'] ?? 'other' }}{{ $current && $current['children'] ? ' has-subnav' : '' }}@hasSection('sidebar') has-filter @endif">
<div class="shell">
    <aside class="sidebar{{ $nav['inAdmin'] ? ' show-settings' : '' }} no-anim" id="side">
        @php $logo = logo_info(); @endphp
        <a class="brand{{ $logo["custom"] ? " brand-logo" : "" }}" href="{{ route("home") }}" title="{{ site_name() }}"><img src="{{ $logo["url"] }}" alt="{{ $logo["custom"] ? site_name() : "" }}" class="brand-img">@unless ($logo["custom"])<span>{{ site_name() }}</span>@endunless</a>
        <div class="side-panels">
            <nav id="sidebar" class="side-panel panel-main" aria-label="{{ __('nav.mainMenu') }}" @if ($nav['inAdmin']) aria-hidden="true" inert @endif>
                <ul class="nav">
                    @foreach ($nav['main'] as $i)
                        <li>
                            <a class="nav-link{{ $i['active'] ? ' active' : '' }}" data-nav="{{ $i['key'] }}" href="{{ $i['url'] }}" @if ($i['active']) aria-current="page" @endif>{!! Icon::svg($i['icon'], 16) !!}<span>{{ $i['label'] }}</span>@if (! empty($i['todo']))<span class="badge badge-{{ $i['todo']['level'] }}" title="{{ $i['todo']['label'] }}">{{ $i['todo']['count'] }}</span>@endif</a>
                            @if ($i['active'] && $i['children'])
                                <ul class="subnav">
                                    @foreach ($i['children'] as $c)
                                        <li><a class="sub-link{{ $c['active'] ? ' active' : '' }}" href="{{ $c['url'] }}">{{ $c['label'] }}@if (! empty($c['todo']))<span class="badge badge-{{ $c['todo']['level'] }}" title="{{ $c['todo']['label'] }}">{{ $c['todo']['count'] }}</span>@endif</a></li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
                {{-- Eigene Menüpunkte und Plugins ohne Abschnitt: zuunterst im ersten Abschnitt; danach die Abschnitte (Darstellung → Menü) --}}
                @if ($nav['extra'])
                    @include('layouts.nav-items', ['items' => $nav['extra']])
                @endif
                @foreach ($nav['sections'] as $s)
                    <div class="nav-divider" role="separator"><span>{{ $s['label'] }}</span></div>
                    @include('layouts.nav-items', ['items' => $s['items']])
                @endforeach
                @yield('sidebar')
            </nav>
            @if ($hasAdmin)
                <nav class="side-panel panel-settings" id="settings-panel" aria-label="{{ __('nav.admin') }}" @unless ($nav['inAdmin']) aria-hidden="true" inert @endunless>
                    <div class="panel-head">
                        <button type="button" class="panel-back" id="settings-back" title="{{ __('nav.back') }}" aria-label="{{ __('nav.back') }}">{!! Icon::svg('arrow-left', 18) !!}</button>
                        <span>{{ __('nav.admin') }}</span>
                    </div>
                    @foreach (['management' => __('nav.management'), 'infrastructure' => __('nav.infrastructure'), 'system' => __('nav.systemAdmin')] as $group => $title)
                        @if ($nav[$group])
                            <div class="panel-group">{{ $title }}</div>
                            <ul class="nav">
                                @foreach ($nav[$group] as $i)
                                    <li><a class="nav-link{{ $i['active'] ? ' active' : '' }}" href="{{ $i['url'] }}" @if ($i['active']) aria-current="page" @endif>{!! Icon::svg($i['icon'], 16) !!}<span>{{ $i['label'] }}</span>@if ($i['todo'])<span class="badge badge-{{ $i['todo']['level'] }}" title="{{ $i['todo']['label'] }}">{{ $i['todo']['count'] }}</span>@endif</a></li>
                                @endforeach
                            </ul>
                        @endif
                    @endforeach
                </nav>
            @endif
        </div>
        <div class="version">
            <span>{{ __('app.version', ['version' => config('easychurch.version')]) }}</span>
            @if ($hasAdmin)
                <button type="button" class="gear-btn{{ $nav['inAdmin'] ? ' active' : '' }}" id="settings-btn" title="{{ __('nav.admin') }}" aria-label="{{ __('nav.admin') }}" aria-controls="settings-panel" aria-expanded="{{ $nav['inAdmin'] ? 'true' : 'false' }}">{!! Icon::svg('settings', 24) !!}@if ($nav['todoSummary'] && ! $nav['inAdmin'])<span class="badge badge-{{ $nav['todoSummary']['level'] }}" title="{{ $nav['todoSummary']['count'] }} offene Aufgaben in der Administration">{{ $nav['todoSummary']['count'] }}</span>@endif</button>
            @endif
        </div>
    </aside>

    <div class="content">
        @if (\App\Support\Settings::maintenance()['active'])
            <div role="status" style="background:#fbbf24;color:#451a03;padding:6px 16px;text-align:center;font-weight:600">{{ __('admin.system.maintenanceActive') }}</div>
        @endif
        @if (\App\Support\Impersonation::active())
            @php $imp = \App\Support\Impersonation::impersonator(); @endphp
            <div role="status" id="impersonation-bar" data-user="{{ auth()->user()->name }}" style="background:#7c3aed;color:#fff;padding:8px 16px;display:flex;flex-wrap:wrap;gap:8px 16px;align-items:center;justify-content:center;font-weight:600">
                <span>Identität angenommen: Du bist als <u>{{ auth()->user()->name }}</u> angemeldet ({{ __('tier.level.'.(auth()->user()->level ?? 'visitor')) }}). Änderungen werden im Protokoll als «{{ $imp?->name }} im Namen von {{ auth()->user()->name }}» vermerkt.</span>
                <form method="post" action="{{ route('impersonate.stop') }}" data-no-impersonation-warning>@csrf <button type="submit" style="background:#fff;color:#5b21b6;border:0;border-radius:999px;padding:4px 14px;font:inherit;font-weight:600;cursor:pointer">Zurück zu meinem Konto</button></form>
            </div>
            <script>
                // Warnung vor jeder Änderung im Namen des Benutzers (alle Formulare ausser GET und «Zurück»)
                document.addEventListener('submit', (e) => {
                    const f = e.target;
                    if (!(f instanceof HTMLFormElement) || (f.method || 'get').toLowerCase() === 'get' || f.hasAttribute('data-no-impersonation-warning')) return;
                    const who = document.getElementById('impersonation-bar').dataset.user;
                    if (!confirm('Achtung: Du hast die Identität von ' + who + ' angenommen.\n\nDiese Änderung wird im Namen von ' + who + ' gespeichert und im Protokoll mit deinem Namen vermerkt.\n\nFortfahren?')) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                    }
                }, true);
                // Änderungen per Skript (z. B. Ziehen im Dienstplan): einmal pro Seite nachfragen
                (() => {
                    const orig = window.fetch.bind(window);
                    let ok = false;
                    window.fetch = (input, init = {}) => {
                        const method = (init.method || (input instanceof Request ? input.method : 'GET')).toUpperCase();
                        if (method !== 'GET' && method !== 'HEAD' && !ok) {
                            const who = document.getElementById('impersonation-bar').dataset.user;
                            if (!confirm('Achtung: Du hast die Identität von ' + who + ' angenommen.\n\nÄnderungen auf dieser Seite werden im Namen von ' + who + ' gespeichert und im Protokoll mit deinem Namen vermerkt.\n\nFortfahren?')) {
                                return Promise.reject(new Error('Abgebrochen (angenommene Identität)'));
                            }
                            ok = true;
                        }
                        return orig(input, init);
                    };
                })();
            </script>
        @endif
        <header class="topbar" role="banner">
            <a class="topbar-brand" href="{{ route('home') }}">{{ site_name() }}</a>
            <div class="topbar-actions">
                <button type="button" class="icon-btn" id="mode-btn" aria-label="Dunkles Design umschalten">{!! Icon::svg('moon', 20, 'ic ic-moon') !!}{!! Icon::svg('sun', 20, 'ic ic-sun') !!}</button>
                @if ($user && ($bell = \App\Support\PrivateChat::bell($user)))
                    {{-- Glocke: immer da; rote Zahl = private Unterhaltungen mit ungelesenen Nachrichten, das Fenster listet sie auf --}}
                    <div class="user-menu bell-menu">
                    <a class="icon-btn bell-btn{{ $bell['unread'] ? ' has-new' : '' }}" id="bell-btn" href="{{ route('chat.private.index') }}" role="button" aria-haspopup="true" aria-expanded="false" title="{{ $bell['unread'] ? $bell['unread'].' Unterhaltung'.($bell['unread'] === 1 ? '' : 'en').' mit neuen Nachrichten' : 'Keine neuen Meldungen' }}" aria-label="Meldungen, {{ $bell['unread'] ? $bell['unread'].' neu' : 'keine neuen' }}">{!! Icon::svg('bell', 22) !!}@if ($bell['unread'])<span class="badge">{{ $bell['unread'] }}</span>@endif</a>
                        <div class="popover" id="bell-pop" role="dialog" aria-label="Meldungen">
                            <h3>Meldungen</h3>
                            @forelse ($bell['threads'] as $t)
                                <a class="bell-item" href="{{ route('chat.private.show', $t->id) }}"><b>{{ $t->title }}</b><small>{{ $t->subject !== '' && $t->with ? 'mit '.implode(', ', $t->with).' · ' : '' }}{{ dt($t->updated_at)->format('d.m.Y H:i') }}</small></a>
                            @empty
                                <p class="muted">Keine neuen Meldungen.</p>
                            @endforelse
                            <a class="btn btn-light btn-block" href="{{ route('chat.private.index') }}">Private Chats öffnen</a>
                        </div>
                    </div>
                @endif
                @if ($user)
                    <a class="icon-btn help-btn" id="help-btn" href="{{ route('help.index', $helpTopic ? ['t' => $helpTopic] : []) }}{{ $helpTopic ? '#'.$helpTopic : '' }}" title="Hilfe" aria-label="Hilfe">{!! Icon::svg('help', 22) !!}</a>
                @endif
                <div class="user-menu">
                    <button type="button" class="btn btn-dark btn-sm" id="user-btn" aria-haspopup="true" aria-expanded="{{ $openLogin ? 'true' : 'false' }}">@if ($user){{ \App\Support\Avatar::html($user->id, $user->name, 22) }}@else{!! Icon::svg('user', 15) !!}@endif<span>{{ $user ? $user->name : 'Anmelden' }}</span></button>
                    <div class="popover{{ $openLogin ? ' open' : '' }}" id="user-pop" role="dialog" aria-label="{{ $user ? 'Benutzermenü' : 'Anmelden' }}">
                        @if ($user)
                            <h3>Angemeldet</h3>
                            <p class="muted">{{ $user->name }} · {{ __("tier.{$user->tier}") }}</p>
                            <a class="btn btn-light btn-block" href="{{ route('account') }}" style="margin-bottom:8px">{!! Icon::svg('user', 15) !!}Mein Profil</a>
                            <form method="post" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn btn-dark btn-block">{!! Icon::svg('logout', 15) !!}{{ __('nav.logout') }}</button>
                            </form>
                        @else
                            @if (\App\Support\Oidc::enabled())
                                <div class="login-form">
                                    <h3>Anmelden</h3>
                                    <p class="muted">Für Personen, Dienstplan und das Bearbeiten von Terminen.</p>
                                    @error('username')<p class="form-error">{{ $message }}</p>@enderror
                                    <a class="btn btn-dark btn-block" href="{{ route('auth.sso', ['back' => request()->getRequestUri()]) }}">Mit {{ \App\Support\Oidc::displayName() }} anmelden</a>
                                    @if (\App\Http\Controllers\Admin\AuthSettingsController::get('registration_open'))<p class="hint"><a href="{{ route('register') }}">Noch kein Zugang? Registrieren ›</a></p>@endif
                                    <p class="hint">Fragen? Bitte an das Sekretariat wenden. <a href="{{ route('syslogin') }}">System-Anmeldung</a></p>
                                </div>
                            @else
                                <form method="post" action="{{ url('/login') }}" class="login-form">
                                    @csrf
                                    <input type="hidden" name="back" value="{{ request()->getRequestUri() }}">
                                    <h3>System-Anmeldung</h3>
                                    @error('username')<p class="form-error">{{ $message }}</p>@enderror
                                    <label for="login-user">Benutzer</label>
                                    <input id="login-user" name="username" type="text" autocomplete="username" value="{{ old('username') }}">
                                    <label for="login-pass">Passwort</label>
                                    <input id="login-pass" name="password" type="password" autocomplete="current-password">
                                    <button type="submit" class="btn btn-dark btn-block">Anmelden</button>
                                    @if (\App\Http\Controllers\Admin\AuthSettingsController::get('registration_open'))<p class="hint"><a href="{{ route('register') }}">Noch kein Zugang? Registrieren ›</a></p>@endif
                                </form>
                            @endif
                        @endif
                    </div>
                </div>
            </div>
        </header>

        @if ($current && $current['children'])
            <nav class="pills" aria-label="Unterseiten">
                @foreach ($current['children'] as $c)
                    <a class="pill{{ $c['active'] ? ' active' : '' }}" href="{{ $c['url'] }}">{{ $c['label'] }} @if (! empty($c['todo']))<span class="badge badge-{{ $c['todo']['level'] }}" title="{{ $c['todo']['label'] }}">{{ $c['todo']['count'] }}</span>@endif</a>
                @endforeach
            </nav>
        @endif
        @hasSection('sidebar')
            <details class="filter-card">
                <summary><h2 class="filter-title">{!! Icon::svg('filter', 16) !!}Filter</h2></summary>
                <div class="filter-body">@yield('sidebar')</div>
            </details>
        @endif

        <div class="content-body {{ View::hasSection('rightbar') ? 'with-rightbar' : '' }}">
        <main id="main" role="main" class="main" @if ($helpTopic) data-help-page="{{ $helpTopic }}" @endif>
            @if (session('status'))
                <div class="flash flash-ok" role="status">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="flash flash-err" role="alert">{{ session('error') }}</div>
            @endif
            @foreach (array_filter([$nav['tabs'], $subtabs]) as $row => $tabs)
                <nav class="tabs section-tabs{{ $row ? ' section-subtabs' : '' }}" aria-label="{{ $row ? 'Untertabs' : 'Unterseiten' }}">
                    @foreach ($tabs as $t)
                        <a class="tab{{ $t['active'] ? ' active' : '' }}{{ $t['danger'] ? ' tab-danger' : '' }}" href="{{ $t['url'] }}" @if ($t['active']) aria-current="{{ $t['children'] ? 'true' : 'page' }}" @endif>{{ $t['label'] }}@if ($t['todo'])<span class="badge badge-{{ $t['todo']['level'] }}" title="{{ $t['todo']['label'] }}">{{ $t['todo']['count'] }}</span>@endif</a>
                    @endforeach
                </nav>
            @endforeach
            @if (request()->attributes->get('admin.readonly'))
                <div class="flash" role="status">Nur ansehen: Zum Ändern fehlt dir in dieser Systemadministration das Recht. Die Stufen und Rechte legt die Matrix unter «Rollen & Rechte» fest.</div>
                <fieldset disabled style="border:0;padding:0;margin:0;min-width:0">@yield('content')</fieldset>
            @else
                @yield('content')
            @endif
        </main>
        @hasSection('rightbar')
            {{-- Rechte Navigationsleiste (z. B. Termingruppen, Nur publizierte); auf dem Handy als Schublade, die von rechts hereinkommt.
                 Beschriftung der Lasche: @section('rightbar-label', …); 'rightbar-active' = Auswahl ist gesetzt (Punkt an der Lasche) --}}
            <x-drawer-tab for="rightbar" :label="new \Illuminate\Support\HtmlString($__env->yieldContent('rightbar-label', 'Auswahl'))" :active="trim($__env->yieldContent('rightbar-active')) !== ''" />
            <aside class="rightbar drawer" id="rightbar" data-drawer aria-label="@yield('rightbar-label', 'Auswahl')">
                <x-drawer-head>@yield('rightbar-label', 'Auswahl')</x-drawer-head>
                @hasSection('rightbar-top')<div class="rightbar-card rightbar-top">@yield('rightbar-top')</div>@endif
                <div class="rightbar-card filter-body">@yield('rightbar')</div>
            </aside>
        @endif
        </div>

        <footer class="footer">
            <a href="https://easychurch.ch" target="_blank" rel="noopener">easychurch.ch</a> – © René Zimmerli
        </footer>
    </div>
</div>

@php $mobile = Navigation::mobile($nav); @endphp
<nav class="bottom-nav" aria-label="Navigation">
    @foreach ($mobile['bar'] as $i)
        <a class="{{ $i['active'] ? 'active' : '' }}" href="{{ $i['url'] }}"><span class="bn-ic">{!! Icon::svg($i['icon'], 18) !!}@if (! empty($i['todo']))<span class="badge badge-{{ $i['todo']['level'] }}" title="{{ $i['todo']['label'] }}">{{ $i['todo']['count'] }}</span>@endif</span><span>{{ ['reservations' => 'Räume', 'rota' => 'Dienste'][$i['key']] ?? $i['label'] }}</span></a>
    @endforeach
    @if ($mobile['groups'])
        <button type="button" class="{{ $mobile['active'] ? 'active' : '' }}" id="more-btn" aria-haspopup="dialog" aria-controls="more-menu" aria-expanded="false"><span class="bn-ic">{!! Icon::svg('more', 18) !!}@if ($mobile['todo'])<span class="badge badge-{{ $mobile['todo']['level'] }}" title="{{ $mobile['todo']['label'] }}">{{ $mobile['todo']['count'] }}</span>@endif</span><span>{{ __('nav.more') }}</span></button>
    @elseif ($user)
        <a href="{{ route('home') }}">{!! Icon::svg('user', 18) !!}<span>Ich</span></a>
    @else
        <a href="{{ request()->url() }}?login=1" data-open-login>{!! Icon::svg('user', 18) !!}<span>Anmelden</span></a>
    @endif
</nav>
@if ($mobile['groups'])
    {{-- «Mehr»: alle Menüpunkte, die in der unteren Leiste keinen Platz haben (Handy/Tablet) --}}
    <dialog class="more-menu" id="more-menu" aria-labelledby="more-title">
        <div class="more-head"><h2 id="more-title">{{ __('nav.moreTitle') }}</h2><button type="button" class="btn btn-light btn-icon" data-more-close aria-label="Schliessen">{!! Icon::svg('x', 16) !!}</button></div>
        <nav aria-label="{{ __('nav.moreTitle') }}">
            @foreach ($mobile['groups'] as $g)
                @if ($g['label'] !== '')<h3>{{ $g['label'] }}</h3>@endif
                <ul>
                    @foreach ($g['items'] as $i)
                        <li><a class="{{ $i['active'] ? 'active' : '' }}" href="{{ $i['url'] }}" @if ($i['active']) aria-current="page" @endif>{!! Icon::svg($i['icon'], 20) !!}<span>{{ $i['label'] }}</span>@if (! empty($i['todo']))<span class="badge badge-{{ $i['todo']['level'] }}" title="{{ $i['todo']['label'] }}">{{ $i['todo']['count'] }}</span>@endif</a></li>
                    @endforeach
                </ul>
            @endforeach
        </nav>
    </dialog>
@endif
@if ($user)
    {{-- Kontexthilfe: Fenster für das blaue (i); Inhalt kommt von /help/{thema} --}}
    <dialog class="news-modal help-modal" id="help-dialog" aria-labelledby="help-dialog-title" data-url="{{ url('/help') }}">
        <form method="dialog" class="news-modal-head"><h3 id="help-dialog-title" class="help-head-title">{!! Icon::svg('info', 20) !!}<span>Hilfe</span></h3><button class="btn btn-light btn-icon" aria-label="Schliessen">{!! Icon::svg('x', 16) !!}</button></form>
        <div class="help-modal-body" id="help-dialog-body"></div>
        <div class="help-modal-foot"><a href="{{ route('help.index') }}" id="help-dialog-all">Ganze Hilfe öffnen ›</a><span class="muted help-esc">Schliessen mit Esc</span></div>
    </dialog>
@endif
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
</body>
</html>
