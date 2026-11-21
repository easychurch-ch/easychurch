@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Mein Profil')

@section('content')
    <div class="page-head">
        <div class="pf-hero">
            <span class="pf-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 2)) }}</span>
            <div><h1 style="margin:0">{{ $user->name }}</h1><p class="muted" style="margin:2px 0 0">{{ $user->username }} · {{ $user->tier === 'admin' ? __('tier.admin') : __('tier.level.'.($user->level ?? 'visitor')) }}</p></div>
        </div>
    </div>

    @if ($errors->any())<div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif

    <div class="pf">
        <div class="pf-main stack">
            <form method="post" action="{{ route('account.update') }}" class="card pf-section">
                @csrf @method('put')
                <h2><span class="pf-ic">{!! Icon::svg('user', 16) !!}</span>Profil</h2>
                <div class="pf-grid">
                    <label class="field pf-2">Anzeigename *<input name="name" value="{{ old('name', $user->name) }}" required maxlength="120"></label>
                    <label class="field pf-2">E-Mail @if ($user->email && ! $user->is_local && ! $user->oidc_sub)<small class="muted">{{ $user->email_verified_at ? '(bestätigt)' : '(nicht bestätigt)' }}</small>@endif<input type="email" name="email" value="{{ old('email', $user->email) }}" maxlength="190">@if (! $user->is_local && ! $user->oidc_sub)<span class="hint">Bei einer neuen Adresse schicken wir einen Bestätigungslink.</span>@endif</label>
                    <label class="field pf-2">Benutzername<input value="{{ $user->username }}" disabled></label>
                    <label class="field pf-2">Stufe<input value="{{ $user->tier === 'admin' ? __('tier.admin') : __('tier.level.'.($user->level ?? 'visitor')) }}" disabled></label>
                </div>
                @unless ($user->is_local)<p class="hint" style="margin-top:10px">Das Konto ist mit der Plattform verknüpft. Name und Gruppen kommen von dort und werden bei der nächsten Anmeldung abgeglichen.</p>@endunless
                <div class="actions"><button class="btn btn-primary">Speichern</button></div>
            </form>

            @if ($canPassword)
                <form method="post" action="{{ route('account.password') }}" class="card pf-section" autocomplete="off">
                    @csrf @method('put')
                    <h2><span class="pf-ic">{!! Icon::svg('lock', 16) !!}</span>Passwort ändern</h2>
                    <div class="pf-grid">
                        <label class="field pf-4">Aktuelles Passwort<input type="password" name="current_password" autocomplete="current-password" required></label>
                        <label class="field pf-2">Neues Passwort<input type="password" name="password" autocomplete="new-password" minlength="10" required><span class="hint">Mindestens 10 Zeichen, mit Buchstaben und Ziffern.</span></label>
                        <label class="field pf-2">Neues Passwort wiederholen<input type="password" name="password_confirmation" autocomplete="new-password" minlength="10" required></label>
                    </div>
                    <div class="actions"><button class="btn btn-primary">Passwort ändern</button></div>
                </form>
            @endif
        </div>
        <aside class="pf-side stack">
            <div class="card pad">
                <h3 style="margin-top:0">Meine Daten</h3>
                @if ($person)
                    <div><a href="{{ route('people.show', $person->id) }}">{!! Icon::svg('person', 14) !!} Mein Personeneintrag</a></div>
                @else
                    <p class="muted">Mit deinem Konto ist keine Person verknüpft.</p>
                @endif
                <div><a href="{{ route('rota.index', ['view' => 'mine']) }}">{!! Icon::svg('list', 14) !!} Meine Dienste <small class="muted">({{ $duties }} kommende)</small></a></div>
                <div><a href="{{ route('rota.consensus') }}">{!! Icon::svg('check', 14) !!} Meine Verfügbarkeit</a></div>
                <div><a href="{{ route('finder.index', ['view' => 'absences']) }}">{!! Icon::svg('cal', 14) !!} Meine Abwesenheiten</a></div>
            </div>
        </aside>
    </div>
@endsection
