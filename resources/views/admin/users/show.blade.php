@extends('layouts.app')

@section('title', $user->name)

@section('content')
    <a class="back" href="{{ route('admin.users') }}">← {{ __('admin.users.title') }}</a>
    <div class="page-head">
        <div>
            <h1>{{ $user->name }}</h1>
            <span class="sbadge">{{ __("tier.{$user->tier}") }}</span>
            @if ($user->locked_at)<span class="sbadge" style="color:var(--danger)">{{ __('admin.users.columns.locked') }}</span>@endif
            @if ($user->is_local)<span class="sbadge">Eingebauter Administrator</span>@endif
        </div>
    </div>

    <div class="detail-grid">
        <section class="card pad">
            <h2>Konto</h2>
            <div class="rows">
                <div><span>{{ __('admin.users.columns.username') }}</span><span><code>{{ $user->username }}</code></span></div>
                <div><span>{{ __('admin.users.columns.email') }}</span><span>{{ $user->email ?? '–' }}</span></div>
                <div><span>{{ __('admin.users.columns.groups') }}</span><span>{{ implode(', ', (array) $user->platform_groups) ?: '–' }}</span></div>
                <div><span>{{ __('admin.users.columns.lastLogin') }}</span><span>{{ $user->last_login_at?->timezone(config('app.timezone'))->format('d.m.Y H:i') ?? '–' }}</span></div>
                <div><span>{{ __('admin.users.columns.created') }}</span><span>{{ $user->created_at?->format('d.m.Y') }}</span></div>
                <div><span>Person</span><span>@if ($person)<a href="{{ route('people.show', $person->id) }}">{{ $person->first_name }} {{ $person->last_name }}</a>@else – @endif</span></div>
            </div>

            @if ($user->tier !== 'admin' && ! $user->is_local)
                <div class="actions">
                    <form method="post" action="{{ route('admin.users.tier', $user->id) }}">
                        @csrf @method('put')
                        @if ($user->tier === 'community')
                            <input type="hidden" name="tier" value="staff">
                            <button class="btn btn-primary" type="submit">{{ __('admin.users.approve') }}</button>
                        @else
                            <input type="hidden" name="tier" value="community">
                            <button class="btn" type="submit">{{ __('admin.users.demote') }}</button>
                        @endif
                    </form>
                    @if ($user->id !== auth()->id())
                        <form method="post" action="{{ route('admin.users.lock', $user->id) }}">
                            @csrf @method('put')
                            <input type="hidden" name="locked" value="{{ $user->locked_at ? 0 : 1 }}">
                            <button class="btn {{ $user->locked_at ? '' : 'btn-danger' }}" type="submit">{{ $user->locked_at ? 'Entsperren' : 'Sperren' }}</button>
                        </form>
                    @endif
                </div>
                <p class="hint">Freischalten = Stufe „{{ __('tier.staff') }}“. Sobald SSO eingerichtet ist, kommt die Stufe aus den Plattform-Gruppen.</p>
            @else
                <p class="hint">Administratoren werden über die Plattform-Admin-Gruppe verwaltet; der eingebaute Administrator kann nicht gesperrt werden.</p>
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
