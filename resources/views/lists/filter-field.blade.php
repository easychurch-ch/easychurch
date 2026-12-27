{{-- Eingabefeld eines Spaltenfilters. $c = Spalte; $slug, $state und $range aus x-list-view --}}
@if ($c->filterable && ! $c->filterOutside)
    @php $f = 'lvf-'.$slug; $cur = $state->filter[$c->key] ?? ''; @endphp
    @switch($c->type)
        @case('select')
            <select name="f[{{ $c->key }}]" form="{{ $f }}" data-auto aria-label="{{ __('view.filterFor', ['column' => $c->label()]) }}">
                <option value="">{{ __('view.all') }}</option>
                @foreach ($c->options['values'] ?? [] as $v)<option value="{{ $v }}" @selected($cur === $v)>{{ $c->optionLabel($v) }}</option>@endforeach
            </select>
            @break
        @case('boolean')
            <select name="f[{{ $c->key }}]" form="{{ $f }}" data-auto aria-label="{{ __('view.filterFor', ['column' => $c->label()]) }}">
                <option value="">{{ __('view.all') }}</option>
                <option value="1" @selected($cur === '1')>{{ __('view.yes') }}</option>
                <option value="0" @selected($cur === '0')>{{ __('view.no') }}</option>
            </select>
            @break
        @case('date')
        @case('timestamp')
        @case('number')
            @php [$from, $to] = $range($c->key); $t = $c->type === 'number' ? 'number' : 'date'; @endphp
            <div class="lv-range">
                <input type="{{ $t }}" name="f[{{ $c->key }}][from]" form="{{ $f }}" value="{{ $from }}" data-auto aria-label="{{ $c->label() }} {{ __('view.from') }}">
                <input type="{{ $t }}" name="f[{{ $c->key }}][to]" form="{{ $f }}" value="{{ $to }}" data-auto aria-label="{{ $c->label() }} {{ __('view.until') }}">
            </div>
            @break
        @default
            <input type="text" name="f[{{ $c->key }}]" form="{{ $f }}" value="{{ $cur }}" placeholder="{{ __('view.filter') }}" data-auto aria-label="{{ __('view.filterFor', ['column' => $c->label()]) }}">
    @endswitch
@endif
