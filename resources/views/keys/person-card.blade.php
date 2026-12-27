{{-- Schlüssel einer Person auf ihrer Seite. $keys = Keys::assignments(['person_id' => …]) --}}
@php $primary = \App\Modules\Keys\Keys::ofPeople([$p->id])->first()?->first()->id; [$out, $returned] = $keys->partition(fn ($a) => $a->returned_on === null); @endphp
<section class="card pad" id="keys">
    <h2>Schlüssel {!! $lock !!}</h2>
    @if ($out->isEmpty())<p class="muted">Hat keinen Schlüssel.</p>@endif
    <ul class="list-plain">
        @foreach ($out as $a)
            <li><div style="flex:1;min-width:0"><a href="{{ route('keys.show', $a->key_id) }}">{{ $a->key_name }}</a>@if ($a->id === $primary) <span class="tag key-primary">Primärschlüssel</span>@endif
                <small class="key-facts">{{ implode(' · ', array_filter([$a->key_description, $a->issued_on ? 'seit '.dt($a->issued_on)->format('d.m.Y') : null, $a->note])) }}</small></div>
                @can('keys.assign')<form method="post" action="{{ route('keys.return') }}">@csrf<input type="hidden" name="ids[]" value="{{ $a->id }}"><button class="btn btn-sm" data-confirm="«{{ $a->key_name }}» heute zurücknehmen?">Zurücknehmen</button></form>@endcan
            </li>
        @endforeach
    </ul>
    @if ($returned->isNotEmpty())<p class="small muted">Zurückgegeben: {{ $returned->map(fn ($a) => $a->key_name.' ('.dt($a->returned_on)->format('d.m.Y').')')->implode(', ') }}</p>@endif
    @if ($p->status !== 'anonymized' && Gate::allows('keys.assign'))<p><a class="btn" href="{{ route('keys.create', ['person' => $p->id]) }}">+ Schlüssel ausgeben</a></p>@endif
</section>
