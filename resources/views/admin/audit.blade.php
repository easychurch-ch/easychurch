@extends('layouts.app')

@section('title', __('admin.auditLog.title'))

@php
    $label = fn (int $n) => $n === 0 ? __('admin.auditLog.unlimited')
        : (\Illuminate\Support\Facades\Lang::has("admin.auditLog.retentionPeriods.$n") ? __("admin.auditLog.retentionPeriods.$n") : __('admin.auditLog.daysValue', ['days' => $n]));
@endphp

@section('content')
    <div class="page-head">
        <div class="inline">
            <h1>{{ __('admin.auditLog.title') }}</h1>
            @unless ($system)<span class="sbadge">{{ __('admin.auditLog.readOnly') }}</span>@endunless
            <span class="muted">{{ __('admin.auditLog.retention') }}: {{ $label($days) }}</span>
        </div>
    </div>

    @if ($system)
        <section class="card pad" style="margin-bottom:18px">
            <h2>{{ __('admin.auditLog.retention') }}</h2>
            <p class="muted">{{ __('admin.auditLog.retentionText') }}</p>
            <p class="small muted">
                @if ($oldest){{ __('admin.auditLog.statistics', ['total' => number_format($total, 0, '.', "'"), 'oldest' => \Illuminate\Support\Carbon::parse($oldest)->format('d.m.Y')]) }}@endif
                @if ($days > 0) {{ __('admin.auditLog.affected', ['amount' => $affected]) }}@endif
            </p>
            <form method="post" action="{{ route('admin.audit.retention') }}" class="inline">
                @csrf @method('put')
                <label>{{ __('admin.auditLog.retentionPeriod') }}
                    <select name="days" class="input" style="display:inline-block;width:auto;margin-left:8px">
                        @foreach ($options as $n)
                            <option value="{{ $n }}" @selected($n === $days)>{{ $label($n) }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="btn btn-primary" type="submit">{{ __('admin.auditLog.save') }}</button>
            </form>
        </section>
    @endif

    <x-list-view :list="$list" :result="$result" :action="route('admin.audit')" />
@endsection
