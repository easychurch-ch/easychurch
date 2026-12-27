{{-- Schlüssel einer Person mit Knöpfen, in der aufgeklappten Zeile und auf der Karte. $keys = Keys::ofPeople()[…] --}}
@php $canAssign = Gate::allows('keys.assign'); $first = $keys->first(); @endphp
<ul class="key-list">
    @foreach ($keys as $k)
        <li @class(['is-primary' => $k->primary])>
            <span class="key-ic">{!! \App\Support\Icon::svg('key', 16) !!}</span>
            <span class="key-main"><a href="{{ route('keys.show', $k->key_id) }}">{{ $k->primary && $k->key_name ? $k->key_name : $k->name }}</a> <span @class(['tag', 'key-primary' => $k->primary])>{{ $k->primary ? 'Primärschlüssel' : 'Zweitschlüssel' }}</span>
                <small class="key-facts">{{ implode(' · ', array_filter([$k->primary && $k->key_name ? 'Nr. '.$k->name : null, $k->description, $k->issued_on ? 'seit '.dt($k->issued_on)->format('d.m.Y') : null, $k->note])) }}</small></span>
            @if ($canAssign)
                <span class="key-actions">
                    @if (! $k->primary)<form method="post" action="{{ route('keys.primary', $k->id) }}">@csrf<button class="btn btn-sm">Als Primärschlüssel</button></form>@endif
                    <form method="post" action="{{ route('keys.return') }}">@csrf<input type="hidden" name="ids[]" value="{{ $k->id }}"><button class="btn btn-sm" data-confirm="«{{ $k->name }}» von {{ $k->person }} heute zurücknehmen?">Zurücknehmen</button></form>
                </span>
            @endif
        </li>
    @endforeach
</ul>
<div class="key-foot">
    @if ($canAssign && ! $first->gone)<a class="btn btn-sm" href="{{ route('keys.create', ['person' => $first->person_id, 'from' => request()->routeIs('admin.*') ? 'admin' : 'list']) }}">+ Schlüssel ausgeben</a>@endif
    @if ($first->linkable && Gate::allows('people.read'))<a href="{{ route('people.show', $first->person_id) }}">Zur Person</a>@endif
</div>
