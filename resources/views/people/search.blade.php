@extends('layouts.app')

@section('title', 'Personensuche')

@section('content')
    @php
        use App\Support\Icon;
        $tel = fn (string $n) => preg_replace('/[^0-9+]/', '', $n);
    @endphp
    <style>
        .ps-form{display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap}
        .ps-form .field{flex:1 1 320px;margin:0}
        .ps-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:16px;margin-top:18px}
        .ps-card{display:flex;flex-direction:column;gap:10px;padding:18px 20px;border:1px solid var(--line);border-radius:var(--r-lg);background:var(--soft);box-shadow:var(--shadow);min-width:0}
        .ps-card.ps-mini{padding:12px 16px}
        .ps-top{display:flex;align-items:flex-start;justify-content:space-between;gap:10px}
        .ps-name{font-size:17px;font-weight:600;line-height:1.3;overflow-wrap:anywhere}
        .ps-line{display:flex;gap:10px;align-items:flex-start;font-size:14px;line-height:1.45;min-width:0;overflow-wrap:anywhere}
        .ps-line .ic{flex:none;color:var(--muted);margin-top:2px}
        .ps-acc{flex:none;display:inline-flex;align-items:center;justify-content:center;width:36px;height:36px;margin:-6px -8px 0 0;padding:0;border:0;border-radius:50%;background:transparent;color:var(--muted);cursor:default}
        a.ps-acc,button.ps-acc{color:var(--link);cursor:pointer}
        a.ps-acc:hover,a.ps-acc:focus-visible,button.ps-acc:hover,button.ps-acc:focus-visible{background:var(--bg)}
        a.ps-acc.locked{color:var(--faint)}
        .ps-foot{margin-top:auto;padding-top:12px;border-top:1px solid var(--line)}
        .ps-btn{display:inline-flex;align-items:center;gap:6px;min-height:30px;max-width:100%;padding:5px 12px;border:1px solid var(--line);border-radius:16px;background:transparent;
            color:var(--link);font:inherit;font-size:13px;font-weight:500;line-height:1.3;text-align:left;cursor:pointer}
        .ps-btn svg{flex:none}
        .ps-btn:hover,.ps-btn:focus-visible{background:var(--bg);border-color:var(--link)}
        .ps-status{font-size:13px;color:var(--muted)}
        .ps-warn{display:flex;gap:10px;align-items:flex-start;margin:0 0 16px;padding:10px 14px;border:1px solid #d9a441;border-left-width:4px;border-radius:10px;font-size:14px;line-height:1.45}
        .ps-warn .ic{flex:none;margin-top:2px;color:#d9a441}
        .ps-locked{margin-bottom:16px}
        .ps-form input:disabled,.ps-form button:disabled{opacity:.5;cursor:not-allowed}
    </style>

    <h1>Personensuche</h1>
    @if ($ndaRequired && ! $locked)
        <div class="ps-warn" role="note"><span class="ic">{!! Icon::svg('shield', 16) !!}</span><span>Daten streng vertraulich behandeln. <a href="#nda" data-nda-open>Weitere Infos</a></span></div>
    @endif
    @if ($locked)
        <section class="card pad ps-locked">
            <h2>Zuerst bestätigen</h2>
            @if (\App\Support\Impersonation::active())
                <p>Dieser Benutzer hat den Hinweis zum Schutz von Personendaten noch nicht bestätigt. Das kann nur er selbst; bestätige ihn in deinem eigenen Konto, um die Suche beim Support zu benutzen.</p>
                <button class="btn" type="button" data-nda-open>Hinweis ansehen</button>
            @else
                <p>Die Personensuche zeigt geschützte Personendaten. Bitte lies den Hinweis bis zum Ende und bestätige ihn einmal.</p>
                <button class="btn btn-primary" type="button" data-nda-open>Hinweis zum Datenschutz lesen</button>
            @endif
        </section>
    @endif
    <p class="muted" style="margin-bottom:18px">
        Suche nach Vor- oder Nachname (mindestens zwei Buchstaben).
        @if ($detailed)
            Angezeigt werden Name, Adresse und Telefon. E-Mail-Adresse und Handynummer siehst du, wenn sie dir auf Anfrage freigegeben werden.
        @else
            Es werden nur Namen angezeigt; weitere Angaben erhältst du beim Sekretariat.
        @endif
    </p>

    @error('invite')<p class="error-text" role="alert">{{ $message }}</p>@enderror

    <section class="card pad">
        <form method="get" action="{{ route('persons.search') }}" role="search" class="ps-form">
            <label class="field">Name
                <input type="search" name="q" value="{{ $q }}" minlength="2" maxlength="60" autofocus autocomplete="off" placeholder="z. B. Maria Muster" @disabled($locked)>
            </label>
            <button class="btn btn-primary" type="submit" @disabled($locked)>Suchen</button>
        </form>
        @if (! $locked && ! $searched && $q !== '')
            <p class="muted" style="margin:12px 0 0">Bitte mindestens zwei Buchstaben eingeben.</p>
        @elseif ($searched && $results->isEmpty())
            <p class="muted" style="margin:12px 0 0">Keine Person gefunden.</p>
        @endif
    </section>

    @if ($searched && $results->isNotEmpty())
        <div class="ps-grid" aria-label="Suchergebnis">
            @foreach ($results as $r)
                @if (! $detailed)
                    <article class="ps-card ps-mini"><span class="ps-name">{{ $r->name }}</span></article>
                @else
                    <article class="ps-card">
                        <div class="ps-top">
                            <span class="ps-name">{{ $r->name }}</span>
                            @if ($manageUsers && $r->account)
                                <a class="ps-acc {{ $r->locked ? 'locked' : '' }}" href="{{ route('admin.users.show', $r->account) }}" title="Zum Benutzer{{ $r->locked ? ' (gesperrt)' : '' }}" aria-label="Zum Benutzer {{ $r->name }}">{!! Icon::svg('user-login', 24) !!}</a>
                            @elseif ($r->login)
                                <span class="ps-acc" title="Hat ein {{ $loginName }}-Login" role="img" aria-label="Hat ein {{ $loginName }}-Login">{!! Icon::svg('user-login', 24) !!}</span>
                            @elseif ($r->invitable)
                                <form method="post" action="{{ route('persons.invite', $r->id) }}" onsubmit="return confirm({{ \Illuminate\Support\Js::from('«'.$r->name.'» zu easychurch einladen? Die Person erhält ein E-Mail.') }})">
                                    @csrf
                                    <button class="ps-acc" type="submit" title="Per E-Mail einladen, sich bei easychurch anzumelden" aria-label="{{ $r->name }} einladen">{!! Icon::svg('user-invite', 24) !!}</button>
                                </form>
                            @elseif ($manageUsers)
                                <span class="ps-acc" title="Keine E-Mail-Adresse erfasst – Einladen nicht möglich" role="img" aria-label="Einladen nicht möglich" style="opacity:.4">{!! Icon::svg('user-invite', 24) !!}</span>
                            @endif
                        </div>
                        @if ($r->address)
                            <div class="ps-line"><span class="ic">{!! Icon::svg('home', 15) !!}</span><span>{{ $r->address }}</span></div>
                        @endif
                        @foreach ($r->phones as $ph)
                            <div class="ps-line"><span class="ic" title="Telefon">{!! Icon::svg('phone', 15) !!}</span><a href="tel:{{ $tel($ph) }}">{{ $ph }}</a></div>
                        @endforeach
                        @foreach ($r->shared as $c)
                            <div class="ps-line">
                                @if ($c->type === 'email')<span class="ic" title="E-Mail">{!! Icon::svg('mail', 15) !!}</span><a href="mailto:{{ $c->value }}">{{ $c->value }}</a>
                                @else<span class="ic" title="Handy">{!! Icon::svg('phone', 15) !!}</span><span><a href="tel:{{ $tel($c->value) }}">{{ $c->value }}</a> <small class="muted">Handy</small></span>@endif
                            </div>
                        @endforeach
                        @if (! in_array($r->request, ['none', 'self'], true) && ! ($r->request === 'approved' && $r->shared))
                            <div class="ps-foot">
                                @switch($r->request)
                                    @case('open')
                                        <form method="post" action="{{ route('persons.contact-request', $r->id) }}">
                                            @csrf <button class="ps-btn" type="submit" title="Die Person erhält deine Anfrage unter «Mein Profil» und gibt ihre E-Mail-Adresse und Handynummer selbst frei.">{!! Icon::svg('mail', 14) !!} E-Mail und Handy bei der Person anfragen</button>
                                        </form>
                                        @break
                                    @case('office')
                                        <form method="post" action="{{ route('persons.contact-request', $r->id) }}">
                                            @csrf <button class="ps-btn" type="submit" title="{{ $r->login ? 'Die Person kann noch nicht selbst gefragt werden.' : 'Die Person hat noch kein Konto.' }} Deine Anfrage geht deshalb an das Sekretariat, das E-Mail-Adresse und Handynummer freigibt.">{!! Icon::svg('mail', 14) !!} E-Mail und Handy beim Sekretariat anfragen</button>
                                        </form>
                                        @break
                                    @case('pending')<span class="ps-status">E-Mail und Handy angefragt – wartet auf die Person</span>@break
                                    @case('pending_office')<span class="ps-status">E-Mail und Handy angefragt – wartet auf das Sekretariat</span>@break
                                    @case('rejected')<span class="ps-status">Anfrage abgelehnt</span>@break
                                    @case('approved')<span class="ps-status">Freigegeben, aber keine E-Mail-Adresse oder Handynummer erfasst</span>@break
                                @endswitch
                            </div>
                        @endif
                    </article>
                @endif
            @endforeach
        </div>
        @if ($more)
            <p class="small muted" style="margin-top:12px">Es gibt weitere Treffer. Grenze die Suche mit Vor- und Nachname ein.</p>
        @endif
    @endif
    @if ($ndaRequired)
        @include('people.partials.nda-dialog', ['accept' => $locked && ! \App\Support\Impersonation::active()])
    @endif
@endsection
