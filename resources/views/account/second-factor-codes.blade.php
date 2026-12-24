@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'Notfallcodes')

@section('content')
    <div class="page-head"><h1>Zweiter Faktor <small>Notfallcodes</small></h1></div>
    <div class="flash flash-ok" role="status">Der zweite Faktor ist eingeschaltet.</div>
    <section class="card pad">
        <h2 class="h2">Bewahre diese Codes sicher auf</h2>
        <p>Jeder Code ersetzt einmal den Code aus der App, zum Beispiel wenn du dein Handy verlierst. Drucke sie aus oder lege sie in deinen Passwort-Manager. <b>Sie werden nur jetzt angezeigt.</b></p>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:8px;font-size:1.05rem">
            @foreach ($codes as $c)<code>{{ $c }}</code>@endforeach
        </div>
        <div class="form-actions"><button type="button" class="btn" data-print>{!! Icon::svg('printer', 15) !!}Drucken</button><a class="btn btn-dark" href="{{ route('account') }}">Ich habe sie gespeichert</a></div>
    </section>
@endsection
