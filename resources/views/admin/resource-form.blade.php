@extends('layouts.app')
@php $isRoom = $kind === 'room'; $base = \App\Http\Controllers\Admin\ResourceController::route($kind); @endphp

@section('title', $isRoom ? 'Neuer Raum' : 'Neues Material')

@section('content')
    <div class="page-head"><h1>{{ $isRoom ? 'Neuer Raum' : 'Neues Material' }}</h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <form class="card form-card" method="post" action="{{ route($isRoom ? 'admin.resources.save' : 'admin.material.save') }}">
        @csrf
        @include('admin.partials.resource-fields')
        @if ($isRoom)<label class="check-inline"><input type="checkbox" name="bookable" value="1" @checked(old('bookable'))> Dieser Raum ist einzeln buchbar <small class="muted">(legt gleich eine Buchungseinheit mit diesem Namen an)</small></label>@endif
        <fieldset><legend>Verantwortlich *</legend>@include('admin.partials.owner-fields')</fieldset>
        <div class="form-actions"><a class="btn btn-light" href="{{ route($base) }}">Abbrechen</a><button class="btn btn-dark" type="submit">Anlegen</button></div>
    </form>
@endsection
