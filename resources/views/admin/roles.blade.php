@extends('layouts.app')

@section('title', __('admin.roles.title'))

@php
    $form = function (?object $role) use ($defs, $isAdmin) {
        return view('admin.partials.role-form', ['role' => $role, 'defs' => $defs, 'isAdmin' => $isAdmin])->render();
    };
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ __('admin.roles.title') }}</h1>
            <p class="muted">Die Matrix legt fest, was jede Freischaltstufe sehen und tun darf. Die Stufe Administration hat immer alles.</p>
        </div>
    </div>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    @include('admin.partials.level-matrix')

    <h2 style="margin:28px 0 6px">Zusätzliche Rollen</h2>
    <p class="muted">Rollen vergeben zusätzliche Rechte an einzelne Benutzer oder an Plattform-Gruppen – über die Rechte der Stufe hinaus. Sie sind optional.</p>
    <div class="grid">
        @foreach ($roles as $r)
            <section class="card pad" id="role-{{ $r->id }}">
                <h2>{{ $r->name }} <span class="tag">{{ $r->members }} {{ $r->members === 1 ? 'Benutzer' : 'Benutzer' }}</span></h2>
                {!! $form($r) !!}
                @unless ($r->system)
                    <form method="post" action="{{ route('admin.roles.destroy', $r->id) }}" onsubmit="return confirm('Rolle „{{ $r->name }}“ löschen?')" style="margin-top:8px">
                        @csrf @method('delete')
                        <button class="btn-link" type="submit" style="color:var(--danger)">{{ __('admin.roles.delete') }}</button>
                    </form>
                @endunless
            </section>
        @endforeach
        <section class="card pad">
            <h2>{{ __('admin.roles.new') }}</h2>
            {!! $form(null) !!}
        </section>
    </div>
@endsection
