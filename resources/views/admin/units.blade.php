@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Buchungseinheiten')

@section('content')
    <div class="page-head">
        <h1>Buchungseinheiten <small>Was man reserviert: ein Raum oder mehrere zusammen</small></h1>
        @if ($canEdit)<div class="page-actions"><a class="btn btn-dark" href="{{ route('admin.units.create') }}">{!! Icon::svg('plus', 15) !!}Neue Buchungseinheit</a></div>@endif
    </div>
    <x-list-view :list="$list" :result="$result" :action="route('admin.units')" />
    @if ($canEdit)<div class="mt">@include('admin.partials.resource-groups')</div>@endif
@endsection
