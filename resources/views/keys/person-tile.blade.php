{{-- Karte einer Person mit ihren Schlüsseln (Kartenansicht der Liste «Personen») --}}
@php $p = $keys->first(); @endphp
<section class="card pad key-card">
    <header>{!! \App\Support\Avatar::forPerson($p->person_id, $p->plain_name, 40) !!}
        <h2>{{ $p->person }}<small class="key-facts">{{ $keys->count() === 1 ? '1 Schlüssel' : $keys->count().' Schlüssel' }}@if ($p->gone) · <span class="text-warning">ehemalig oder gelöscht</span>@endif</small></h2></header>
    @include('keys.person-keys')
</section>
