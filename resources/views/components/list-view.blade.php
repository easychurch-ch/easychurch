{{--
    Liste mit Suche, Filter pro Spalte, Spaltenauswahl, Sortierung, Seiten und CSV-Export.
    Alles per GET, der Zustand steht in der Adresse (und wird pro Liste in der Session gemerkt).
    Props: $list (App\Support\Lists\ListQuery), $result (ListQuery::page()), $action (Adresse der Seite)
--}}
@props(['list', 'result', 'action'])

@php
    $state = $list->state;
    $def = $list->def;
    $sort = $list->sortColumn();
    $dir = $list->sortDir();
    $visibleKeys = array_map(fn ($c) => $c->key, $list->visible);
    $activeFilters = count(array_filter($state->filter, fn ($v, $k) => $list->find($k), ARRAY_FILTER_USE_BOTH));
    $url = fn (array $changes = []) => $action.(($q = http_build_query($state->toQuery($changes))) ? '?'.$q : '');
    $canExport = $def->exportRoute && collect((array) ($def->exportPermission ?? $def->permission))->contains(fn ($p) => \App\Support\Permissions::can(auth()->user(), $p));
    $range = fn ($key) => array_pad(explode('..', $state->filter[$key] ?? '', 2), 2, '');
@endphp

<div class="list-view">
    <form method="get" action="{{ $action }}" class="lv-toolbar" id="lv-form-{{ \Illuminate\Support\Str::slug($def->id) }}">
        <input type="search" name="q" value="{{ $state->q }}" placeholder="{{ __('view.search') }}" aria-label="{{ __('view.search') }}" class="lv-search">
        @if ($state->sort)
            <input type="hidden" name="sort" value="{{ $state->sort }}">
            <input type="hidden" name="dir" value="{{ $state->dir }}">
        @endif
        <input type="hidden" name="per" value="{{ $state->perPage }}">

        <details class="lv-menu" @if ($activeFilters) open @endif>
            <summary class="btn">{{ $activeFilters ? __('view.filterActiveCount', ['amount' => $activeFilters]) : __('view.filterInactive') }}</summary>
            <div class="lv-panel lv-filters">
                @foreach ($list->visible as $c)
                    @continue(! $c->filterable)
                    <div class="lv-filter">
                        <div class="lv-filter-label">{{ __($c->label) }}</div>
                        @switch($c->type)
                            @case('select')
                                @php $chosen = explode(',', $state->filter[$c->key] ?? ''); @endphp
                                <div class="lv-options">
                                    @foreach ($c->options['values'] ?? [] as $v)
                                        <label><input type="checkbox" name="f[{{ $c->key }}][]" value="{{ $v }}" @checked(in_array($v, $chosen, true))> {{ __($c->options['labelPrefix'].'.'.$v) }}</label>
                                    @endforeach
                                </div>
                                @break
                            @case('boolean')
                                <select name="f[{{ $c->key }}]">
                                    <option value="">{{ __('view.all') }}</option>
                                    <option value="1" @selected(($state->filter[$c->key] ?? '') === '1')>{{ __('view.yes') }}</option>
                                    <option value="0" @selected(($state->filter[$c->key] ?? '') === '0')>{{ __('view.no') }}</option>
                                </select>
                                @break
                            @case('date')
                            @case('timestamp')
                            @case('number')
                                @php [$from, $to] = $range($c->key); $type = $c->type === 'number' ? 'number' : 'date'; @endphp
                                <div class="lv-range">
                                    <input type="{{ $type }}" name="f[{{ $c->key }}][from]" value="{{ $from }}" aria-label="{{ __($c->label) }} {{ __('view.from') }}">
                                    <span>–</span>
                                    <input type="{{ $type }}" name="f[{{ $c->key }}][to]" value="{{ $to }}" aria-label="{{ __($c->label) }} {{ __('view.until') }}">
                                </div>
                                @break
                            @default
                                <input type="text" name="f[{{ $c->key }}]" value="{{ $state->filter[$c->key] ?? '' }}" placeholder="{{ __('view.filter') }}" aria-label="{{ __('view.filterFor', ['column' => __($c->label)]) }}">
                        @endswitch
                    </div>
                @endforeach
                <div class="lv-panel-actions">
                    <button class="btn btn-primary" type="submit">{{ __('view.apply') }}</button>
                    @if ($activeFilters)
                        <a class="btn" href="{{ $url(['f' => null, 'page' => null]) }}">{{ __('view.filterReset') }}</a>
                    @endif
                </div>
            </div>
        </details>

        <details class="lv-menu">
            <summary class="btn">{{ __('view.columns') }}</summary>
            <div class="lv-panel lv-columns">
                @foreach ($list->allowed as $c)
                    <label><input type="checkbox" name="cols[]" value="{{ $c->key }}" @checked(in_array($c->key, $visibleKeys, true))> {{ __($c->label) }}</label>
                @endforeach
                <div class="lv-panel-actions">
                    <button class="btn btn-primary" type="submit">{{ __('view.apply') }}</button>
                    <a class="btn" href="{{ $url(['cols' => null]) }}">{{ __('view.columnsDefault') }}</a>
                </div>
            </div>
        </details>

        <button class="btn" type="submit">{{ __('view.searchButton') }}</button>
        @if ($state->q !== '' || $activeFilters || $state->columns || $state->sort)
            <a class="btn-link" href="{{ $action }}?reset=1">{{ __('view.reset') }}</a>
        @endif

        <span class="lv-spacer"></span>
        @if ($canExport)
            <a class="btn" href="{{ route($def->exportRoute, $state->toQuery(['page' => null])) }}">{{ __('view.exportCsv') }}</a>
        @endif
    </form>

    <div class="lv-table-wrap">
        <table class="data lv-table">
            <thead>
            <tr>
                @foreach ($list->visible as $c)
                    @php $isSorted = $sort->key === $c->key; @endphp
                    <th class="{{ in_array($c->type, ['number'], true) ? 'num' : '' }}" @if ($isSorted) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>
                        @if ($c->sortable)
                            <a href="{{ $url(['sort' => $c->key, 'dir' => $isSorted && $dir === 'asc' ? 'desc' : 'asc', 'page' => null]) }}">
                                {{ __($c->label) }} @if ($isSorted)<span aria-hidden="true">{{ $dir === 'asc' ? '▲' : '▼' }}</span>@endif
                            </a>
                        @else
                            {{ __($c->label) }}
                        @endif
                    </th>
                @endforeach
                @if ($def->rowAction)<th><span class="sr-only">Aktion</span></th>@endif
            </tr>
            </thead>
            <tbody>
            @forelse ($result['rows'] as $row)
                @php $href = $def->rowUrl ? ($def->rowUrl)($row) : null; @endphp
                <tr>
                    @foreach ($list->visible as $i => $c)
                        <td class="{{ $c->type === 'number' ? 'num' : '' }}">
                            @if ($i === 0 && $href)
                                <a href="{{ $href }}">{{ $c->display($row->{$c->key} ?? null) ?: '–' }}</a>
                            @else
                                {{ $c->display($row->{$c->key} ?? null) }}
                            @endif
                        </td>
                    @endforeach
                    @if ($def->rowAction && ($act = ($def->rowAction)($row)))
                        <td><form method="post" action="{{ $act['url'] }}">@csrf<button class="btn" type="submit">{{ $act['label'] }}</button></form></td>
                    @elseif ($def->rowAction)
                        <td></td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ count($list->visible) + ($def->rowAction ? 1 : 0) }}" class="muted">{{ __('view.none') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <nav class="lv-pager" aria-label="{{ __('view.pages') }}">
        <span class="muted">{{ __('view.range', ['from' => $result['from'], 'until' => $result['to'], 'total' => number_format($result['total'], 0, '.', "'")]) }}</span>
        <span class="lv-spacer"></span>
        @if ($result['page'] > 1)
            <a class="btn" href="{{ $url(['page' => 1]) }}" aria-label="{{ __('view.firstPage') }}">«</a>
            <a class="btn" href="{{ $url(['page' => $result['page'] - 1]) }}" aria-label="{{ __('view.previousPage') }}">‹</a>
        @endif
        <span>{{ __('view.pageOf', ['page' => $result['page'], 'pages' => $result['pages']]) }}</span>
        @if ($result['page'] < $result['pages'])
            <a class="btn" href="{{ $url(['page' => $result['page'] + 1]) }}" aria-label="{{ __('view.nextPage') }}">›</a>
            <a class="btn" href="{{ $url(['page' => $result['pages']]) }}" aria-label="{{ __('view.lastPage') }}">»</a>
        @endif
        <form method="get" action="{{ $action }}" class="lv-per">
            @foreach (\Illuminate\Support\Arr::dot($state->toQuery(['per' => null, 'page' => null])) as $k => $v)
                @php $name = preg_replace('/\.(\w+)/', '[$1]', $k); @endphp
                <input type="hidden" name="{{ $name }}" value="{{ $v }}">
            @endforeach
            <label>{{ __('view.perPage') }}
                <select name="per" onchange="this.form.submit()">
                    @foreach (\App\Support\Lists\ListState::PER_PAGE as $n)
                        <option value="{{ $n }}" @selected($state->perPage === $n)>{{ $n }}</option>
                    @endforeach
                </select>
            </label>
        </form>
    </nav>
</div>
