@extends('layouts.app')
@php use App\Support\Icon; use App\Support\CustomMenu; @endphp

@section('title', 'Menü')

@section('content')
    <h1>Menü</h1>
    <p class="muted" style="margin-bottom:18px">Abschnitte im Hauptmenü (Trennlinie mit Überschrift), eigene Menüpunkte für Seiten ausserhalb von easychurch und der Platz der Plugins. Menüpunkte und Plugins ohne Abschnitt stehen zuunterst bei den easychurch-Punkten, vor der ersten Trennlinie. Ein Abschnitt erscheint nur, wenn er für die Person Menüpunkte hat. Reihenfolge durch Ziehen am Griff festlegen.</p>
    @if ($errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    @php
        $readonly = request()->attributes->get('admin.readonly');
        // Nach einem Eingabefehler die Angaben behalten; der Eintrag ohne id stammt aus dem Fenster «Neu …»
        $rows = old('items') !== null ? array_values(old('items')) : array_map(fn ($i) => array_merge($i, ['tabs' => CustomMenu::tabsText($i)]), $items);
        $secRows = old('sections') !== null ? array_values(old('sections')) : $sections;
        $newItem = collect($rows)->first(fn ($r) => empty($r['id'])) ?? [];
        $newSec = collect($secRows)->first(fn ($s) => empty($s['id'])) ?? [];
        $rows = array_values(array_filter($rows, fn ($r) => ! empty($r['id'])));
        $secRows = array_values(array_filter($secRows, fn ($s) => ! empty($s['id'])));
        // Auswahl «Abschnitt» für Menüpunkte und Plugins (nur gespeicherte Abschnitte)
        $choices = ['' => '– ohne (bei den easychurch-Punkten) –'] + array_column($sections, 'label', 'id');
    @endphp

    <form method="post" action="{{ route('admin.menu.save') }}">
        @csrf @method('put')
        <fieldset @disabled($readonly) style="border:0;padding:0;margin:0">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:10px">
                <h2 style="margin:0">Abschnitte</h2>
                @unless ($readonly)<button type="button" class="btn btn-primary" data-menu-new="section-dlg" aria-haspopup="dialog">+ Neuer Abschnitt</button>@endunless
            </div>
            <div class="menu-grid sort-list" id="m-sections" style="margin-bottom:8px">
                @foreach ($secRows as $n => $sec)
                    @php $syn = ($sec['id'] ?? '') === CustomMenu::SYNOLOGY; @endphp
                    <section class="card pad sort-item" draggable="true">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px">
                            <h3 style="margin:0"><span class="sort-grip" title="Ziehen zum Sortieren" aria-hidden="true">{!! Icon::svg('grip', 14) !!}</span> {{ $syn ? 'Dateiablage (Synology)' : 'Abschnitt' }}</h3>
                            @unless ($syn)<label class="check-inline small"><input type="checkbox" name="sections[{{ $n }}][delete]" value="1" @checked(! empty($sec['delete']))> Entfernen</label>@endunless
                        </div>
                        <input type="hidden" name="sections[{{ $n }}][id]" value="{{ $sec['id'] ?? '' }}">
                        <label for="s-{{ $n }}-label">Überschrift</label>
                        <input id="s-{{ $n }}-label" name="sections[{{ $n }}][label]" maxlength="40" value="{{ $sec['label'] ?? '' }}" @if ($syn) placeholder="{{ \App\Support\Synology::DEFAULT_MENU_LABEL }}" @endif>
                        @if ($syn)<p class="hint" style="margin:6px 0 0">Zeigt zuerst die Synology-Dienste, die unter Anmeldung &amp; SSO eingeblendet sind, danach die Menüpunkte und Plugins dieses Abschnitts.</p>@endif
                    </section>
                @endforeach
            </div>
            <p class="hint" style="margin-bottom:18px">Einem Abschnitt kann man unten Menüpunkte und Plugins zuweisen. Wird ein Abschnitt entfernt, rücken seine Punkte zu den easychurch-Punkten.</p>

            <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:10px">
                <h2 style="margin:0">Eigene Menüpunkte</h2>
                @unless ($readonly)<button type="button" class="btn btn-primary" data-menu-new="item-dlg" aria-haspopup="dialog">+ Neuer Menüpunkt</button>@endunless
            </div>
            @if (! $rows)<p class="muted">Noch keine eigenen Menüpunkte.</p>@endif
            <div class="menu-grid sort-list" id="m-order">
                @foreach ($rows as $n => $r)
                    <section class="card pad sort-item" draggable="true">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px">
                            <h3 style="margin:0"><span class="sort-grip" title="Ziehen zum Sortieren" aria-hidden="true">{!! Icon::svg('grip', 14) !!}</span> {{ ($r['label'] ?? '') ?: 'Menüpunkt' }}</h3>
                            <label class="check-inline small"><input type="checkbox" name="items[{{ $n }}][delete]" value="1" @checked(! empty($r['delete']))> Entfernen</label>
                        </div>
                        @include('admin.partials.menu-item-fields')
                    </section>
                @endforeach
            </div>

            @if ($plugins->isNotEmpty())
                <h2 style="margin-top:18px">Plugins</h2>
                <div class="menu-grid">
                    @foreach ($plugins as $p)
                        <section class="card pad">
                            <label for="p-{{ $p->id }}">{{ $p->manifest['menu']['label'] ?? '' ?: $p->name }} @unless ($p->active)<small class="muted">(ausgeschaltet)</small>@endunless</label>
                            <select id="p-{{ $p->id }}" name="plugins[{{ $p->id }}]">
                                @foreach ($choices as $sid => $slabel)<option value="{{ $sid }}" @selected(old('plugins.'.$p->id, $pluginSections[$p->id] ?? '') === (string) $sid)>{{ $slabel }}</option>@endforeach
                            </select>
                        </section>
                    @endforeach
                </div>
            @endif
            @unless ($readonly)<button class="btn btn-dark" type="submit" style="margin-top:12px">Speichern</button>@endunless

            {{-- Neue Einträge im Fenster; sie gehören zum selben Formular, darum gehen andere Änderungen auf der Seite nicht verloren --}}
            @unless ($readonly)
                <dialog class="news-modal ev-modal menu-new" id="section-dlg" aria-labelledby="section-dlg-title"{{ ! empty($newSec['label']) ? ' data-open' : '' }}>
                    <div class="news-modal-head"><h3 id="section-dlg-title">Neuer Abschnitt</h3><button type="button" class="btn" data-dlg-close>Schliessen</button></div>
                    @php $n = count($secRows); @endphp
                    <div>
                        <input type="hidden" name="sections[{{ $n }}][id]" value="">
                        <label for="s-{{ $n }}-label">Überschrift</label>
                        <input id="s-{{ $n }}-label" name="sections[{{ $n }}][label]" maxlength="40" value="{{ $newSec['label'] ?? '' }}" placeholder="z. B. Infrastruktur" data-required>
                        <button class="btn btn-dark" type="submit" style="margin-top:14px">Speichern</button>
                    </div>
                </dialog>
                <dialog class="news-modal ev-modal menu-new" id="item-dlg" aria-labelledby="item-dlg-title"{{ ! empty($newItem['label']) || ! empty($newItem['tabs']) ? ' data-open' : '' }}>
                    <div class="news-modal-head"><h3 id="item-dlg-title">Neuer Menüpunkt</h3><button type="button" class="btn" data-dlg-close>Schliessen</button></div>
                    <div>
                        @if ($errors->any())<div class="alert alert-danger" role="alert" style="margin-bottom:12px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
                        @include('admin.partials.menu-item-fields', ['n' => count($rows), 'r' => $newItem, 'required' => true])
                        <button class="btn btn-dark" type="submit" style="margin-top:14px">Speichern</button>
                    </div>
                </dialog>
            @endunless
        </fieldset>
    </form>
    <p class="hint" style="margin-top:12px">Die eingebettete Seite muss das Einbetten erlauben. Seiten auf demselben Server (Adresse mit /) gehen in der Regel ohne Weiteres.</p>
    <script>
        document.querySelectorAll('.menu-new').forEach(dlg => {
            const fields = [...dlg.querySelectorAll('input:not([type=hidden]), textarea, select')];
            // Pflichtfelder nur bei offenem Fenster, sonst liesse sich die Seite nicht speichern
            const open = () => { dlg.querySelectorAll('[data-required]').forEach(f => { f.required = true; }); dlg.showModal(); fields[0].focus(); };
            document.querySelector('[data-menu-new="' + dlg.id + '"]').addEventListener('click', open);
            dlg.querySelector('[data-dlg-close]').addEventListener('click', () => dlg.close());
            // Abgebrochen: Angaben verwerfen, damit sie beim Speichern der Seite nicht mitgehen
            dlg.addEventListener('close', () => fields.forEach(f => {
                f.required = false;
                if (f.tagName === 'SELECT') f.value = f.name.endsWith('[icon]') ? 'grid' : f.name.endsWith('[level]') ? 'staff' : '';
                else f.value = '';
            }));
            if (dlg.hasAttribute('data-open')) open();   // Eingabefehler: Fenster mit den Angaben wieder zeigen
        });
        [['m-order', 'items'], ['m-sections', 'sections']].forEach(([listId, field]) => {
            const list = document.getElementById(listId);
            let dragged = null;
            list.addEventListener('dragstart', e => { if (['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target.tagName)) return; dragged = e.target.closest('.sort-item'); dragged?.classList.add('dragging'); });
            list.addEventListener('dragend', () => { dragged?.classList.remove('dragging'); dragged = null; });
            list.addEventListener('dragover', e => {
                if (! dragged) return;
                e.preventDefault();
                const after = [...list.querySelectorAll('.sort-item:not(.dragging)')].find(el => e.clientY < el.getBoundingClientRect().top + el.offsetHeight / 2);
                list.insertBefore(dragged, after ?? null);
            });
            // Felder in der neuen Reihenfolge nummerieren, damit sie so gespeichert werden
            list.closest('form').addEventListener('submit', () => {
                [...list.querySelectorAll('.sort-item')].forEach((card, i) => card.querySelectorAll('[name^="' + field + '["]').forEach(f => { f.name = f.name.replace(new RegExp('^' + field + '\\[\\d+\\]'), field + '[' + i + ']'); }));
            });
        });
    </script>
@endsection
