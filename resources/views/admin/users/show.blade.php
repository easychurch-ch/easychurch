@extends('layouts.app')

@section('title', $user->name)

@section('content')
    <a class="back" href="{{ route('admin.users') }}">← {{ __('admin.users.title') }}</a>
    <div class="page-head">
        <div class="av-line">{{ \App\Support\Avatar::html($user->id, $user->name, 64) }}<div>
            <h1 style="margin-bottom:10px">{{ $user->name }}</h1>
            <span class="sbadge">{{ $user->tier === 'admin' ? __('tier.admin') : __('tier.level.'.($user->level ?? 'visitor')) }}</span>
            @if ($user->locked_at)<span class="sbadge" style="color:var(--danger)">{{ __('admin.users.columns.locked') }}</span>@endif
            @if ($user->is_local)<span class="sbadge">Eingebauter Administrator</span>@endif
        </div></div>
    </div>

    @if ($user->sso_email && mb_strtolower($user->sso_email) !== mb_strtolower((string) $user->email))
        <section class="card pad todo-card todo-orange" style="margin-bottom:16px">
            <h2>E-Mail-Abweichung</h2>
            <p>In easychurch steht <b>{{ $user->email ?? 'keine Adresse' }}</b>, der SSO-Anbieter meldet <b>{{ $user->sso_email }}</b>. Die Adresse wird nie automatisch überschrieben. Bitte entscheiden:</p>
            <form method="post" action="{{ route('admin.users.email', $user->id) }}" class="actions">
                @csrf @method('put')
                <button class="btn btn-primary" name="choice" value="adopt">Adresse vom Anbieter übernehmen</button>
                <button class="btn" name="choice" value="keep">Adresse im Konto behalten</button>
            </form>
            <p class="hint">Die Adresse des SSO-Anbieters gilt als vertrauenswürdig und muss nicht bestätigt werden.</p>
        </section>
    @endif

    <div class="detail-grid">
        <section class="card pad">
            <h2>{{ $user->oidc_sub ? $ssoName.'-Konto' : 'Konto' }}</h2>
            <div class="rows">
                <div><span>{{ __('admin.users.columns.username') }}</span><span><code>{{ $user->username }}</code></span></div>
                <div><span>{{ __('admin.users.columns.email') }}</span><span>{{ $user->email ?? '–' }} @if ($user->email)<small class="muted">{{ $user->email_verified_at ? 'bestätigt' : 'nicht bestätigt' }}</small>@endif</span></div>
                <div><span>{{ $ssoName }}-Gruppen</span><span>{{ implode(', ', (array) $user->platform_groups) ?: '–' }}</span></div>
                <div><span>{{ __('admin.users.columns.lastLogin') }}</span><span>{{ $user->last_login_at?->timezone(config('app.timezone'))->format('d.m.Y H:i') ?? '–' }}</span></div>
                <div><span>{{ __('admin.users.columns.created') }}</span><span>{{ $user->created_at?->format('d.m.Y') }}</span></div>
                <div><span>Person</span><span>@if ($person)<a href="{{ route('people.show', $person->id) }}">{{ $person->first_name }} {{ $person->last_name }}</a>@else – @endif</span></div>
            </div>

            {{-- Sperren und Austragen nebeneinander, die Erklärungen darunter --}}
            @if (! $user->is_local)
                <div class="actions" style="margin-top:16px;flex-wrap:wrap;gap:8px">
                    @if ($user->tier !== 'admin' && $user->id !== auth()->id())
                        <form method="post" action="{{ route('admin.users.lock', $user->id) }}">
                            @csrf @method('put')
                            <input type="hidden" name="locked" value="{{ $user->locked_at ? 0 : 1 }}">
                            <button class="btn {{ $user->locked_at ? '' : 'btn-danger' }}" type="submit">{{ $user->locked_at ? 'Entsperren' : 'Sperren' }}</button>
                        </form>
                    @endif
                    @if (\App\Support\Impersonation::blockedReason(auth()->user(), $user) === null)
                        <form method="post" action="{{ route('admin.users.impersonate', $user->id) }}" data-confirm="Identität von «{{ $user->name }}» annehmen? Du siehst und kannst dann genau das, was {{ $user->name }} sieht und kann. Änderungen werden im Protokoll mit deinem Namen vermerkt.">
                            @csrf
                            <button class="btn" type="submit" title="Support: die Anwendung mit den Rechten dieses Benutzers ansehen">Identität annehmen</button>
                        </form>
                    @endif
                    @if ($secondFactor && auth()->user()->tier === 'admin' && $user->id !== auth()->id())
                        <form method="post" action="{{ route('admin.users.second-factor', $user->id) }}" data-confirm="Zweiten Faktor von «{{ $user->name }}» entfernen? Prüfe zuerst persönlich, ob die Anfrage wirklich von dieser Person kommt.">
                            @csrf @method('delete')
                            <button class="btn" type="submit" title="Wenn die Person ihr Handy und die Notfallcodes verloren hat">Zweiten Faktor entfernen</button>
                        </form>
                    @endif
                    @if ($deleteBlock === null)
                        <form method="post" action="{{ route('admin.users.destroy', $user->id) }}" data-confirm="Konto «{{ $user->username }}» austragen? Es wird nur aus easychurch entfernt, die Person bleibt erhalten.{{ $user->oidc_sub ? ' Das SSO-Konto bleibt bestehen; bei der nächsten Anmeldung entsteht es hier neu.' : '' }}">
                            @csrf @method('delete')
                            <button class="btn btn-danger" type="submit" title="{{ $user->oidc_sub ? 'Das Konto wird aus easychurch entfernt, es bleibt aber im System mit SSO bestehen.' : 'Das Konto wird aus easychurch entfernt, die Person bleibt erhalten.' }}">Konto austragen</button>
                        </form>
                    @endif
                </div>
                @if ($deleteBlock !== null)<p class="muted small" style="margin-top:10px">Austragen nicht möglich: {{ $deleteBlock }}</p>@endif
            @endif
            @if ($user->tier !== 'admin' && ! $user->is_local)
                <p class="hint" style="margin-top:14px">Die Freischaltstufe kommt automatisch aus der verknüpften Person. @if ($person)<a href="{{ route('people.show', $person->id) }}">Zugang bei der Person ändern</a>@else Ohne verknüpfte Person ist das Konto «Registriert»: Person suchen und dort unter «Benutzer» das Konto verknüpfen.@endif</p>
            @else
                <p class="hint" style="margin-top:14px">{{ $user->is_local ? 'Der eingebaute Administrator kann nicht gesperrt werden.' : ($platformAdmin ? 'Administrator über die Admin-Gruppe von '.$ssoName.'.' : 'Administratoren können nicht gesperrt werden; entziehe zuerst die Administratorrolle.') }}</p>
            @endif
        </section>

        <section class="card pad">
            <h2>Personendaten</h2>
            @if ($personFull)
                <div class="rows">
                    <div><span>Name</span><span>{{ trim($personFull->salutation.' '.$personFull->first_name.' '.$personFull->last_name) }}</span></div>
                    <div><span>Status</span><span>{{ __('people.status.'.$personFull->status) }}@if ($personFull->deleted_at) <small class="muted">(im Papierkorb)</small>@endif</span></div>
                    @if ($personFull->gender)<div><span>Geschlecht</span><span>{{ __('people.gender.'.$personFull->gender) }}</span></div>@endif
                    @if ($personFull->company)<div><span>Firma</span><span>{{ $personFull->company }}</span></div>@endif
                    @foreach ($personFull->contacts as $k)<div><span>{{ __('people.contactType.'.$k->type) }}</span><span>{{ $k->value }}</span></div>@endforeach
                    <div><span>Gruppen</span><span>{{ $personFull->groups->implode(', ') ?: '–' }}</span></div>
                </div>
                <p class="hint" style="margin-top:16px">Nur zur Ansicht. Geändert wird bei der Person.</p>
                @can('people.read')<div class="actions"><a class="btn" href="{{ route('people.show', $personFull->id) }}">Zur Person →</a></div>@endcan
            @else
                <p class="muted">Mit diesem Konto ist keine Person verknüpft. Das Konto hat nur die Stufe «Registriert». Bei der Person unter «Benutzer» kann das Konto verknüpft werden.</p>
                @if ($linkHint)
                    <p class="hint"><b>Warum?</b> {{ $linkHint['reason'] }}</p>
                    @if ($linkHint['person'])
                        <form method="post" action="{{ route('admin.users.link-person', $user->id) }}">@csrf <button class="btn btn-dark">Jetzt mit dieser Person verknüpfen</button></form>
                    @elseif (count($linkHint['candidates']) > 1)
                        @foreach ($linkHint['candidates'] as $c)
                            <form method="post" action="{{ route('admin.users.link-person', $user->id) }}" style="display:inline-block;margin:2px 6px 2px 0">@csrf <input type="hidden" name="person_id" value="{{ $c['id'] }}"><button class="btn">Mit {{ $c['name'] }} verknüpfen</button></form>
                        @endforeach
                    @endif
                @endif
            @endif
        </section>

        <section class="card pad">
            <h2>{{ __('admin.roles.title') }}</h2>
            <p><b>Standardrolle:</b> {{ $user->tier === 'admin' ? __('tier.admin') : __('tier.level.'.($user->level ?? 'visitor')) }}</p>
            <p class="muted small">
                @if ($user->tier === 'admin')
                    Administratoren haben alle Rechte.
                @elseif ($user->level === 'visitor' || ! $user->level)
                    «Registriert» ist das Grundrecht nach der Registrierung. Keine Regel trifft zu. @if (! $personFull) (Es ist keine Person verknüpft.)@endif
                @else
                    Aus den Regeln und Gruppen: {{ collect($held)->reject(fn ($l) => $l === 'visitor')->map(fn ($l) => __('tier.level.'.$l))->implode(', ') }}. Die höchste gilt, ihre Rechte stehen in der Matrix unter Rollen &amp; Rechte.
                @endif
                @if ($roleGroups->isNotEmpty()) Spezialrechte über: {{ $roleGroups->implode(', ') }}.@endif
            </p>
            @if ($adminBlock === null)
                <form method="post" action="{{ route('admin.users.admin', $user->id) }}" style="margin:12px 0 0" data-confirm="{{ $user->tier === 'admin' ? 'Administratorrolle von «'.$user->name.'» entziehen?' : '«'.$user->name.'» zum Administrator machen? Administratoren haben alle Rechte.' }}">
                    @csrf @method('put')
                    <input type="hidden" name="admin" value="{{ $user->tier === 'admin' ? 0 : 1 }}">
                    <button class="btn {{ $user->tier === 'admin' ? 'btn-danger' : '' }}" type="submit">{{ $user->tier === 'admin' ? 'Administratorrolle entziehen' : 'Zum Administrator machen' }}</button>
                </form>
            @elseif (auth()->user()->tier === 'admin' && ! $user->is_local)
                <p class="muted small">Administratorrolle: {{ $adminBlock }}</p>
            @endif
            <h3 style="margin:22px 0 6px">Spezialrollen</h3>
            @if ($user->tier === 'admin')
                <p class="muted">Stufe Administration hat alle Rechte.</p>
            @endif
            @if ($roles->isEmpty())
                <p class="muted">Noch keine Rollen. @if ($canRoles)<a href="{{ route('admin.roles') }}">Rolle anlegen</a>@endif</p>
            @else
                <form method="post" action="{{ route('admin.users.roles', $user->id) }}">
                    @csrf @method('put')
                    @foreach ($roles as $r)
                        <label class="check" style="font-weight:500">
                            <input type="checkbox" name="roles[]" value="{{ $r->id }}" @checked(in_array($r->id, $assigned, true)) @disabled(! $canRoles || in_array($r->id, $fixedRoles, true))>
                            <span>{{ $r->name }}@if ($r->description)<small>{{ $r->description }}</small>@endif @if (in_array($r->id, $fixedRoles, true))<small>Enthält Rechte, die du selbst nicht hast. Diese Rolle vergibt nur ein Administrator.</small>@endif</span>
                        </label>
                    @endforeach
                    @if ($canRoles)
                        <div class="actions"><button class="btn btn-primary" type="submit">{{ __('admin.roles.save') }}</button></div>
                    @endif
                </form>
            @endif
        </section>
    </div>
@endsection
