@extends('layouts.app')

@section('title', __('admin.roles.title'))

@php
    $tabs = ['standard' => 'Standardrollen', 'special' => 'Spezialrechte', 'roles' => 'Spezialrollen'];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('admin.roles.title') }}</h1>
            <p class="muted">Standardrollen legen fest, was jede Freischaltstufe sehen und tun darf. Spezialrechte ergänzen einzelne Gruppen oder Teams. Die Stufe Administration hat immer alles.</p>
        </div>
    </div>
    <x-todo-banner route="admin.roles" />
    @if ($errors->any() && old('_role') !== 'new')
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <nav class="tabs" aria-label="Rollen und Rechte">
        @foreach ($tabs as $k => $label)
            <a class="tab @if ($tab === $k) active @endif" href="{{ route('admin.roles', $k === 'standard' ? [] : ['tab' => $k]) }}" @if ($tab === $k) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($tab === 'standard')
        @include('admin.partials.level-matrix')
    @elseif ($tab === 'special')
        @include('admin.partials.special-rights')
    @else
        @include('admin.partials.special-roles')
    @endif
    @if ($tab !== 'standard')
        <script>
            // Rechtelisten: «Alle einblenden», Zähler; ein neu angehaktes Recht bleibt auch in der kurzen Liste sichtbar
            document.querySelectorAll('[data-rights]').forEach((box) => {
                const list = box.querySelector('.rx-list'), all = box.querySelector('[data-rx-all]'), count = box.querySelector('[data-rx-count]');
                const rows = [...list.querySelectorAll('.rx-row:not(.rx-inh)')];
                const mark = () => rows.forEach((r) => r.classList.toggle('rx-on', r.querySelector('input').checked));
                const total = () => { count.textContent = rows.filter((r) => r.querySelector('input').checked).length; };
                all?.addEventListener('change', () => { mark(); list.classList.toggle('rx-all', all.checked); });
                list.addEventListener('change', total);
                // Der Browser stellt beim Neuladen Häkchen wieder her
                mark(); total(); if (all) list.classList.toggle('rx-all', all.checked);
            });
            document.querySelectorAll('[data-base]').forEach((s) => s.addEventListener('change', () => { s.closest('form').querySelector('[data-base-hint]').hidden = false; }));
            // Pflichtfeld in einem zugeklappten Abschnitt: aufklappen, damit der Hinweis sichtbar ist
            document.addEventListener('invalid', (e) => { const d = e.target.closest('details'); if (d) d.open = true; }, true);
        </script>
    @endif
@endsection
