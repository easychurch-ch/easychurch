@extends('layouts.app')

@section('title', $user->name)

@section('content')
    <a class="back" href="{{ route('admin.users') }}">← {{ __('admin.users.title') }}</a>
    <div class="page-head">
        <div>
            <h1>{{ $user->name }}</h1>
            <span class="sbadge">{{ $user->tier === 'admin' ? __('tier.admin') : __('tier.level.'.($user->level ?? 'visitor')) }}</span>
            @if ($user->locked_at)<span class="sbadge" style="color:var(--danger)">{{ __('admin.users.columns.locked') }}</span>@endif
            @if ($user->is_local)<span class="sbadge">Eingebauter Administrator</span>@endif
        </div>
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
            <h2>Konto</h2>
            <div class="rows">
                <div><span>{{ __('admin.users.columns.username') }}</span><span><code>{{ $user->username }}</code></span></div>
                <div><span>{{ __('admin.users.columns.email') }}</span><span>{{ $user->email ?? '–' }} @if ($user->email)<small class="muted">{{ $user->email_verified_at ? 'bestätigt' : 'nicht bestätigt' }}</small>@endif</span></div>
                <div><span>{{ __('admin.users.columns.groups') }}</span><span>{{ implode(', ', (array) $user->platform_groups) ?: '–' }}</span></div>
                <div><span>{{ __('admin.users.columns.lastLogin') }}</span><span>{{ $user->last_login_at?->timezone(config('app.timezone'))->format('d.m.Y H:i') ?? '–' }}</span></div>
                <div><span>{{ __('admin.users.columns.created') }}</span><span>{{ $user->created_at?->format('d.m.Y') }}</span></div>
                <div><span>Person</span><span>@if ($person)<a href="{{ route('people.show', $person->id) }}">{{ $person->first_name }} {{ $person->last_name }}</a>@else – @endif</span></div>
            </div>

            @if ($user->tier !== 'admin' && ! $user->is_local)
                <div class="actions">
                    @if ($user->id !== auth()->id())
                        <form method="post" action="{{ route('admin.users.lock', $user->id) }}">
                            @csrf @method('put')
                            <input type="hidden" name="locked" value="{{ $user->locked_at ? 0 : 1 }}">
                            <button class="btn {{ $user->locked_at ? '' : 'btn-danger' }}" type="submit">{{ $user->locked_at ? 'Entsperren' : 'Sperren' }}</button>
                        </form>
                    @endif
                </div>
                <p class="hint">Die Freischaltstufe kommt automatisch aus der verknüpften Person. @if ($person)<a href="{{ route('people.show', $person->id) }}">Zugang bei der Person ändern</a>@else Ohne verknüpfte Person ist das Konto Besucher: Person suchen und dort unter «Zugang» das Konto verknüpfen.@endif</p>
            @else
                <p class="hint">Administratoren werden über die Plattform-Admin-Gruppe verwaltet; der eingebaute Administrator kann nicht gesperrt werden.</p>
            @endif
            @if (! $user->is_local)
                <div class="actions" style="margin-top:10px">
                    @if ($deleteBlock === null)
                        <form method="post" action="{{ route('admin.users.destroy', $user->id) }}" onsubmit="return confirm('Konto «{{ $user->username }}» löschen? Die Person bleibt erhalten. Das Konto in der Synology löschst du dort separat.')">
                            @csrf @method('delete')
                            <button class="btn btn-danger" type="submit">Konto löschen</button>
                        </form>
                    @else
                        <p class="muted small">Löschen nicht möglich: {{ $deleteBlock }}</p>
                    @endif
                </div>
            @endif
        </section>

        <section class="card pad">
            <h2>{{ __('admin.roles.title') }}</h2>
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
                            <input type="checkbox" name="roles[]" value="{{ $r->id }}" @checked(in_array($r->id, $assigned, true)) @disabled(! $canRoles)>
                            <span>{{ $r->name }}@if ($r->description)<small>{{ $r->description }}</small>@endif</span>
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
