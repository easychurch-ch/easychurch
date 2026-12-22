@extends('layouts.app')

@section('title', 'Neue Schliessgruppe')

@section('content')
    <div class="page-head"><h1>Neue Schliessgruppe</h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <form class="card form-card" method="post" action="{{ route('admin.access-groups.save') }}">
        @csrf
        @include('admin.access._fields', ['access' => null])
        <div class="form-actions"><a class="btn btn-light" href="{{ route('admin.access-groups') }}">Abbrechen</a><button class="btn btn-dark" type="submit">Anlegen</button></div>
    </form>
@endsection
