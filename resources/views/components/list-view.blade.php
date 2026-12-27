{{--
    Liste wie in myChurchPortal (Referenz: Personen): Suche, Filter-Symbol (blendet eine Filterzeile unter den Spaltenköpfen ein/aus; mit aktivem Filter daneben ein rotes X «Alle Filter entfernen»),
    Spaltenauswahl, Ansichten (speichern, für alle vorschlagen), Sortierung, Seiten, CSV-Export.
    Mit $details an der Definition lassen sich Zeilen aufklappen, mit $cards gibt es zusätzlich eine Kartenansicht (Teil der gespeicherten Ansicht).
    Der Zustand steht in der Adresse; eine gespeicherte Ansicht ist genau dieser Zustand (Spalten, Filter, Sortierung, Suche).
    Props: $list (App\Support\Lists\ListQuery), $result (ListQuery::page()), $action (Adresse der Seite)
--}}
@props(['list', 'result', 'action'])

@php
    use App\Support\Icon;
    use App\Support\Lists\ViewStore;
    $state = $list->state;
    $def = $list->def;
    $sort = $list->sortColumn();
    $dir = $list->sortDir();
    $visibleKeys = array_map(fn ($c) => $c->key, $list->visible);
    $activeFilters = $list->activeFilters();
    $slug = \Illuminate\Support\Str::slug($def->id);
    $url = fn (array $changes = []) => $action.(($q = http_build_query($state->toQuery($changes))) ? '?'.$q : '');
    $expPerm = (array) ($def->exportPermission ?? $def->permission);
    $canExport = $def->exportRoute && auth()->check() && ($expPerm === [] || collect($expPerm)->contains(fn ($p) => \App\Support\Permissions::can(auth()->user(), $p)));
    $bulk = $def->bulk ? ($def->bulk)() : [];
    $cards = $list->cards();
    $details = $def->details && ! $cards ? ($def->details)($result['rows']) : [];
    $openDetails = $state->q !== '';   // Treffer kann im aufgeklappten Teil stehen
    $range = fn ($key) => array_pad(explode('..', $state->filter[$key] ?? '', 2), 2, '');

    // Ansichten
    $user = auth()->user();
    $views = $user ? ViewStore::forUser($def->id, $user) : ['own' => collect(), 'shared' => collect()];
    $active = $state->viewId ? ($views['own']->firstWhere('id', $state->viewId) ?? $views['shared']->firstWhere('id', $state->viewId)) : null;
    $dirty = $list->dirty($active);
    $isOwn = $active && $active->owner_id === $user?->id;
    $stored = json_encode($list->storable(), JSON_UNESCAPED_UNICODE);
    $badge = fn ($v) => match (true) {
        $v->share_status === 'pending' => 'wartet auf Freigabe',
        $v->share_status === 'rejected' => 'abgelehnt',
        $v->share_status === 'approved' && $v->proposed_state => 'für alle · Änderung offen',
        $v->share_status === 'approved' => 'für alle',
        default => null,
    };
@endphp

<div class="list-view" data-lv="{{ $slug }}" data-filters-active="{{ $activeFilters }}">
    <div class="lv-toolbar">
        <form method="get" action="{{ $action }}" id="lvf-{{ $slug }}" class="lv-form">
            <input type="search" name="q" value="{{ $state->q }}" placeholder="{{ __('view.search') }}" aria-label="{{ __('view.search') }}" class="lv-search">
            @if ($state->sort)<input type="hidden" name="sort" value="{{ $state->sort }}"><input type="hidden" name="dir" value="{{ $state->dir }}">@endif
            @if ($state->viewId)<input type="hidden" name="view" value="{{ $state->viewId }}">@endif
            <input type="hidden" name="per" value="{{ $state->perPage }}">
            @if ($cards)<input type="hidden" name="layout" value="cards">@endif
            <button class="btn" type="submit">{{ __('view.searchButton') }}</button>
            <x-help topic="lists" />

            {{-- Filter ohne Feld in der Filterzeile (Spalte ausgeblendet oder Auswahl in der Leiste rechts) bleiben beim Suchen und Filtern erhalten --}}
            @foreach (array_diff_key($state->filter, array_flip(array_map(fn ($c) => $c->key, array_filter($list->visible, fn ($c) => ! $c->filterOutside)))) as $k => $v)<input type="hidden" name="f[{{ $k }}]" value="{{ $v }}">@endforeach
            <span class="lv-filter-group">
            <button type="button" class="btn lv-filter-toggle" data-lv-filter-toggle aria-pressed="false" title="{{ __('view.filterShow') }}">
                {!! Icon::svg('filter', 14) !!}<span class="lv-filter-text">{{ $activeFilters ? __('view.filterActiveCount', ['amount' => $activeFilters]) : __('view.filter') }}</span>
            </button>
            @if ($activeFilters)<a class="lv-filter-clear" href="{{ $action.'?'.http_build_query($state->withoutFilters()) }}" title="{{ __('view.filterReset') }}" aria-label="{{ __('view.filterReset') }}">{!! Icon::svg('x', 15) !!}</a>@endif
            </span>

            <details class="lv-menu">
                <summary class="btn">{{ __('view.columns') }}</summary>
                <div class="lv-panel lv-columns">
                    @foreach ($list->allowed as $c)
                        <label><input type="checkbox" name="cols[]" value="{{ $c->key }}" @checked(in_array($c->key, $visibleKeys, true))> {{ $c->label() }}</label>
                    @endforeach
                    <div class="lv-panel-actions">
                        <button class="btn btn-primary" type="submit">{{ __('view.apply') }}</button>
                        <a class="btn" href="{{ $url(['cols' => null, 'page' => null]) }}">{{ __('view.columnsDefault') }}</a>
                    </div>
                </div>
            </details>
        </form>

        @if ($user)
            <details class="lv-menu lv-views">
                <summary class="btn" title="Gespeicherte Ansichten">
                    {!! Icon::svg('list', 14) !!}<span>{{ $active ? $active->name : 'Standardansicht' }}@if ($dirty) <em class="muted">(geändert)</em>@endif</span>
                </summary>
                <div class="lv-panel lv-views-panel">
                    <div class="lv-views-list">
                        <a class="lv-view{{ ! $active ? ' on' : '' }}" href="{{ $action }}?reset=1">Standardansicht</a>
                        @if ($views['own']->isNotEmpty())
                            <div class="lv-views-title">Meine Ansichten</div>
                            @foreach ($views['own'] as $v)
                                <a class="lv-view{{ $active && $active->id === $v->id ? ' on' : '' }}" href="{{ $action }}?view={{ $v->id }}">{{ $v->name }}@if ($b = $badge($v))<small class="tag">{{ $b }}</small>@endif</a>
                            @endforeach
                        @endif
                        @php $others = $views['shared']->where('owner_id', '!=', $user->id); @endphp
                        @if ($others->isNotEmpty())
                            <div class="lv-views-title">Für alle</div>
                            @foreach ($others as $v)
                                <a class="lv-view{{ $active && $active->id === $v->id ? ' on' : '' }}" href="{{ $action }}?view={{ $v->id }}">{{ $v->name }}<small class="muted">von {{ $v->owner_name }}</small></a>
                            @endforeach
                        @endif
                    </div>

                    <div class="lv-views-save">
                        @if ($isOwn)
                            <form method="post" action="{{ route('views.update', $active->id) }}">
                                @csrf @method('put')
                                <input type="hidden" name="list" value="{{ $def->id }}"><input type="hidden" name="state" value="{{ $stored }}"><input type="hidden" name="back" value="{{ $action }}">
                                <button class="btn btn-primary btn-xs" @disabled(! $dirty)>{{ __('view.saveChanges', ['name' => $active->name]) }}</button>
                                @if ($active->share_status === 'approved' && $dirty)<span class="hint">Eine Änderung an einer Ansicht für alle muss die Systemadministration erneut bewilligen.</span>@endif
                            </form>
                            <div class="lv-views-actions">
                                @if (in_array($active->share_status, ['none', 'rejected'], true))
                                    <form method="post" action="{{ route('views.share', $active->id) }}">@csrf<input type="hidden" name="list" value="{{ $def->id }}"><input type="hidden" name="back" value="{{ $action }}">
                                        <button class="btn-link">Für alle vorschlagen</button></form>
                                    @if ($active->share_status === 'rejected')<small class="error-text">Abgelehnt{{ $active->reject_reason ? ': '.$active->reject_reason : '' }}</small>@endif
                                @elseif ($active->share_status === 'pending')
                                    <form method="post" action="{{ route('views.withdraw', $active->id) }}">@csrf<input type="hidden" name="list" value="{{ $def->id }}"><input type="hidden" name="back" value="{{ $action }}">
                                        <button class="btn-link">Vorschlag zurückziehen</button></form>
                                    <small class="muted">wartet auf Freigabe</small>
                                @endif
                                @if ($active->share_status !== 'approved')
                                    <form method="post" action="{{ route('views.destroy', $active->id) }}">@csrf @method('delete')<input type="hidden" name="list" value="{{ $def->id }}"><input type="hidden" name="back" value="{{ $action }}">
                                        <button class="btn-link" style="color:var(--danger)" data-confirm="{{ __('view.deleteQuestion', ['name' => $active->name]) }}">Löschen</button></form>
                                @endif
                            </div>
                        @endif
                        <form method="post" action="{{ route('views.store') }}" class="lv-views-new">
                            @csrf
                            <input type="hidden" name="list" value="{{ $def->id }}"><input type="hidden" name="state" value="{{ $stored }}"><input type="hidden" name="back" value="{{ $action }}">
                            <label for="vn-{{ $slug }}">Als neue Ansicht speichern</label>
                            <div class="inline"><input id="vn-{{ $slug }}" name="name" maxlength="60" placeholder="Gegenstand – Zweck" required style="flex:1"><button class="btn btn-dark btn-xs">Speichern</button></div>
                            <span class="hint">{{ ViewStore::hint() }} Gespeichert werden Spalten, Filter, Sortierung und Suche. Zuerst ist die Ansicht privat; für alle sichtbar wird sie erst nach Freigabe.</span>
                        </form>
                        @error('name')<p class="error-text">{{ $message }}</p>@enderror
                    </div>
                </div>
            </details>
        @endif

        @if ($def->cards)
            <nav class="seg lv-layout" aria-label="{{ __('view.layout') }}">
                @foreach (['list' => 'list', 'cards' => 'grid'] as $key => $icon)
                    @php $on = $cards === ($key === 'cards'); @endphp
                    <a href="{{ $url(['layout' => $key]) }}" @class(['active' => $on]) @if ($on) aria-current="true" @endif>{!! Icon::svg($icon, 14) !!}{{ __('view.layouts.'.$key) }}</a>
                @endforeach
            </nav>
        @endif
        <span class="lv-spacer"></span>
        @if ($canExport)
            @php $custom = (bool) $state->export; $expKeys = $list->exportKeys(); @endphp
            <details class="lv-menu lv-export">
                <summary class="btn">{!! Icon::svg('download', 14) !!}<span>{{ __('view.export') }}</span></summary>
                <div class="lv-panel lv-export-panel">
                    <a class="lv-view" href="{{ route($def->exportRoute, $state->toQuery(['page' => null, 'format' => 'xlsx'])) }}">{{ __('view.exportExcel') }}</a>
                    <a class="lv-view" href="{{ route($def->exportRoute, $state->toQuery(['page' => null, 'format' => 'csv'])) }}">{{ __('view.exportCsv') }}</a>
                    @if ($def->emailExportRoute)
                        <button type="button" class="lv-view" data-copy-url="{{ route($def->emailExportRoute, $state->toQuery(['page' => null])) }}" title="Kopiert die E-Mail-Adressen der angezeigten Personen (alle Seiten, mit den aktuellen Filtern) durch Semikolon getrennt in die Zwischenablage.">Als E-Mail-Adressliste</button>
                    @endif
                    <div class="lv-views-title">{{ __('view.exportColumns') }}</div>
                    <form method="get" action="{{ $action }}" class="lv-export-cols">
                        @foreach (\Illuminate\Support\Arr::dot($state->toQuery(['exp' => null, 'page' => null])) as $k => $v)
                            <input type="hidden" name="{{ preg_replace('/\.(\w+)/', '[$1]', $k) }}" value="{{ $v }}">
                        @endforeach
                        <label><input type="radio" name="exp_mode" value="shown" @checked(! $custom) data-exp-mode> {{ __('view.exportShown') }}</label>
                        <label><input type="radio" name="exp_mode" value="custom" @checked($custom) data-exp-mode> {{ __('view.exportCustom') }}</label>
                        <div class="lv-exp-list" @if (! $custom) hidden @endif>
                            @foreach ($list->allowed as $c)
                                <label><input type="checkbox" name="exp[]" value="{{ $c->key }}" @checked(in_array($c->key, $expKeys, true)) @disabled(! $custom)> {{ $c->label() }}</label>
                            @endforeach
                        </div>
                        <button class="btn btn-xs" type="submit">{{ __('view.apply') }}</button>
                    </form>
                </div>
            </details>
        @endif
    </div>

    @if ($cards)
        <div class="lv-filterrow lv-filterbar" hidden>
            @foreach ($list->visible as $c)
                @if ($c->filterable && ! $c->filterOutside)<div class="lv-fcell"><span class="lv-filter-label">{{ $c->label() }}</span>@include('lists.filter-field')</div>@endif
            @endforeach
        </div>
        <div class="lv-cards">
            @forelse (($def->cards)($result['rows']) as $card){{ $card }}@empty<p class="muted">{{ __('view.none') }}</p>@endforelse
        </div>
    @else
    @if ($bulk)
        <form method="post" id="lvb-{{ $slug }}" class="lv-bulk" data-lv-bulk hidden>
            @csrf
            <b aria-live="polite"><span data-lv-bulk-count>0</span> {{ __('view.selected') }}</b>
            @foreach ($bulk as $b)
                <button class="btn {{ $b['class'] ?? '' }}" formaction="{{ $b['url'] }}" @isset($b['value']) name="action" value="{{ $b['value'] }}" @endisset @isset($b['confirm']) data-lv-bulk-confirm="{{ $b['confirm'] }}" @endisset>{{ $b['label'] }}</button>
            @endforeach
            <button type="button" class="btn-link" data-lv-bulk-clear>{{ __('view.selectNone') }}</button>
        </form>
    @endif
    <div class="lv-table-wrap">
        <table class="data lv-table">
            <thead>
            <tr>
                @if ($def->details)<th class="lv-toggle-cell"><button type="button" class="lv-toggle" data-lv-detail-all aria-expanded="false" aria-label="{{ __('view.expandAll') }}" title="{{ __('view.expandAll') }}">{!! Icon::svg('chev-right', 16) !!}</button></th>@endif
                @if ($bulk)<th class="lv-check"><input type="checkbox" data-lv-bulk-all aria-label="{{ __('view.selectAll') }}" title="{{ __('view.selectAll') }}"></th>@endif
                @foreach ($list->visible as $c)
                    @php $isSorted = $sort->key === $c->key; @endphp
                    <th class="{{ $c->type === 'number' ? 'num' : '' }}" @if ($isSorted) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>
                        @if ($c->sortable)
                            <a href="{{ $url(['sort' => $c->key, 'dir' => $isSorted && $dir === 'asc' ? 'desc' : 'asc', 'page' => null]) }}">
                                {{ $c->label() }} @if ($isSorted)<span aria-hidden="true">{{ $dir === 'asc' ? '▲' : '▼' }}</span>@endif
                            </a>
                        @else
                            {{ $c->label() }}
                        @endif
                    </th>
                @endforeach
                @if ($def->rowAction)<th><span class="sr-only">Aktion</span></th>@endif
                @if ($def->rowMenu)<th class="lv-menu-cell"><span class="sr-only">Kopieren</span></th>@endif
            </tr>
            <tr class="lv-filterrow" hidden>
                @if ($def->details)<th class="lv-fcell"></th>@endif
                @if ($bulk)<th class="lv-fcell"></th>@endif
                @foreach ($list->visible as $c)
                    <th class="lv-fcell">
                        @include('lists.filter-field')
                    </th>
                @endforeach
                @if ($def->rowAction)<th class="lv-fcell"></th>@endif
                @if ($def->rowMenu)<th class="lv-fcell"></th>@endif
            </tr>
            </thead>
            <tbody>
            @php $span = count($list->visible) + ($def->rowAction ? 1 : 0) + ($def->rowMenu ? 1 : 0) + ($bulk ? 1 : 0) + ($def->details ? 1 : 0); @endphp
            @php $menus = $def->rowMenu ? ($def->rowMenu)($result['rows']) : []; @endphp
            @forelse ($result['rows'] as $row)
                @php $href = $def->rowUrl ? ($def->rowUrl)($row) : null; @endphp
                @php $detail = $details[$row->__id] ?? null; $detailId = 'lvd-'.$slug.'-'.$loop->index; @endphp
                <tr @if ($detail) class="lv-expandable" @endif>
                    @if ($def->details)<td class="lv-toggle-cell">@if ($detail)<button type="button" class="lv-toggle" data-lv-detail aria-expanded="{{ $openDetails ? 'true' : 'false' }}" aria-controls="{{ $detailId }}" aria-label="{{ __('view.expandRow', ['name' => $list->visible[0]->display($row->{$list->visible[0]->key} ?? null)]) }}">{!! Icon::svg('chev-right', 16) !!}</button>@endif</td>@endif
                    @if ($bulk)<td class="lv-check"><input type="checkbox" name="ids[]" value="{{ $row->__id }}" form="lvb-{{ $slug }}" autocomplete="off" aria-label="{{ __('view.selectRow', ['name' => $list->visible[0]->display($row->{$list->visible[0]->key} ?? null)]) }}"></td>@endif
                    @foreach ($list->visible as $i => $c)
                        <td class="{{ $c->type === 'number' ? 'num' : '' }}">
                            @if ($i === 0 && $def->avatar){{ ($def->avatar)($row) }}@endif
                            @if ($i === 0 && $href)
                                <a href="{{ $href }}">{{ $c->display($row->{$c->key} ?? null) ?: '–' }}</a>
                            @elseif ($c->link && ($row->{$c->key.'__link'} ?? null))
                                <a href="{{ $c->link['url']($row->{$c->key.'__link'}) }}">{{ $c->display($row->{$c->key} ?? null) }}</a>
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
                    @if ($def->rowMenu)<td class="lv-menu-cell"><x-row-menu :items="$menus[$row->__id] ?? []" /></td>@endif
                </tr>
                @if ($detail)<tr class="lv-detail" id="{{ $detailId }}" @if (! $openDetails) hidden @endif><td colspan="{{ $span }}">{{ $detail }}</td></tr>@endif
            @empty
                <tr><td colspan="{{ $span }}" class="muted">{{ __('view.none') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @endif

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
                <select name="per" data-autosubmit>
                    @foreach (\App\Support\Lists\ListState::PER_PAGE as $n)
                        <option value="{{ $n }}" @selected($state->perPage === $n)>{{ $n }}</option>
                    @endforeach
                </select>
            </label>
        </form>
    </nav>
</div>

@once
    <script>
        // Filterzeile ein-/ausblenden (Zustand pro Liste im Browser gemerkt, bei aktiven Filtern immer offen);
        // Filter wirken sofort bei Auswahl/Datum und beim Verlassen eines Textfelds (Enter funktioniert ebenfalls).
        document.querySelectorAll('[data-lv]').forEach((box) => {
            const bulk = box.querySelector('[data-lv-bulk]');
            if (bulk) {   // Mehrfachauswahl: Leiste mit Aktionen, sobald etwas gewählt ist
                const all = box.querySelector('[data-lv-bulk-all]'), boxes = [...box.querySelectorAll('.lv-check input[name="ids[]"]')];
                const chosen = () => boxes.filter((b) => b.checked).length;
                const update = () => {
                    const n = chosen();
                    bulk.hidden = n === 0;
                    bulk.querySelector('[data-lv-bulk-count]').textContent = n;
                    all.checked = n > 0 && n === boxes.length; all.indeterminate = n > 0 && n < boxes.length;
                    boxes.forEach((b) => b.closest('tr').classList.toggle('lv-selected', b.checked));
                };
                const setAll = (on) => { boxes.forEach((b) => (b.checked = on)); update(); };
                all.addEventListener('change', () => setAll(all.checked));
                boxes.forEach((b) => b.addEventListener('change', update));
                bulk.querySelector('[data-lv-bulk-clear]').addEventListener('click', () => setAll(false));
                bulk.addEventListener('submit', (e) => {
                    const text = e.submitter?.dataset.lvBulkConfirm;
                    if (text && ! window.confirm(text.replace(':n', chosen()))) e.preventDefault();
                });
                window.addEventListener('pageshow', update);
                update();
            }
            const toggles = [...box.querySelectorAll('[data-lv-detail]')];
            if (toggles.length) {   // Aufklappbare Zeilen: Pfeil oder Klick auf die Zeile
                const allBtn = box.querySelector('[data-lv-detail-all]');
                const open = (b) => b.getAttribute('aria-expanded') === 'true';
                const show = (b, on) => { b.setAttribute('aria-expanded', on ? 'true' : 'false'); document.getElementById(b.getAttribute('aria-controls')).hidden = !on; };
                const sync = () => allBtn.setAttribute('aria-expanded', toggles.every(open) ? 'true' : 'false');
                toggles.forEach((b) => b.closest('tr').addEventListener('click', (e) => {
                    if (e.target.closest('a, input, select, label, button:not([data-lv-detail])') || String(window.getSelection())) return;
                    show(b, !open(b)); sync();
                }));
                allBtn.addEventListener('click', () => { const on = !toggles.every(open); toggles.forEach((b) => show(b, on)); sync(); });
                sync();
            }
            const key = 'ec-lv-filters-' + box.dataset.lv;
            const row = box.querySelector('.lv-filterrow'), btn = box.querySelector('[data-lv-filter-toggle]');
            if (!row || !btn) return;
            const set = (on) => { row.hidden = !on; btn.setAttribute('aria-pressed', on ? 'true' : 'false'); btn.classList.toggle('active', on); };
            let saved = false; try { saved = localStorage.getItem(key) === '1'; } catch (e) {}
            set(saved || Number(box.dataset.filtersActive) > 0);
            btn.addEventListener('click', () => { const on = row.hidden; set(on); try { localStorage.setItem(key, on ? '1' : '0'); } catch (e) {} });
            const form = document.getElementById('lvf-' + box.dataset.lv);
            row.querySelectorAll('[data-auto]').forEach((el) => {
                const initial = el.value;
                el.addEventListener('change', () => { if (el.value !== initial || el.tagName === 'SELECT') form.requestSubmit(); });
            });
        });
    </script>
@endonce
<script>
    // Export-Spalten: «angezeigte» oder «anpassen» (leert die Auswahl bei «angezeigte», damit nichts gespeichert wird)
    document.querySelectorAll('.lv-export-cols').forEach((f) => {
        const list = f.querySelector('.lv-exp-list');
        f.querySelectorAll('[data-exp-mode]').forEach((r) => r.addEventListener('change', () => {
            const custom = f.querySelector('[data-exp-mode][value=custom]').checked;
            list.hidden = !custom; list.querySelectorAll('input').forEach((i) => (i.disabled = !custom));
        }));
    });
</script>
