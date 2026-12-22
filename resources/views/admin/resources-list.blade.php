@extends('layouts.app')

@section('title', $kind === 'room' ? 'Räume' : 'Material')

@section('content')
    @include('admin.partials.resource-head', ['view' => 'list'])
    <x-list-view :list="$list" :result="$result" :action="route($kind === 'room' ? 'admin.resources.list' : 'admin.material.list')" />
@endsection
