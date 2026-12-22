@php
    use App\Support\Icon;
    $base = \App\Http\Controllers\Admin\ResourceController::route($kind);
@endphp
<div class="page-head">
    <h1>{{ $kind === 'room' ? 'Räume' : 'Material' }}</h1>
    <div class="page-actions">
        <div class="seg">
            <a class="{{ $view === 'tiles' ? 'active' : '' }}" href="{{ route($base) }}">{!! Icon::svg('grid', 14) !!}Kacheln</a>
            <a class="{{ $view === 'list' ? 'active' : '' }}" href="{{ route($base.'.list') }}">{!! Icon::svg('list', 14) !!}Liste</a>
        </div>
        @can('reservations.resources')<a class="btn btn-dark" href="{{ route($base.'.create') }}">{!! Icon::svg('plus', 15) !!}{{ $kind === 'room' ? 'Neuer Raum' : 'Neues Material' }}</a>@endcan
    </div>
</div>
