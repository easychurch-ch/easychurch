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
        $rows = old('items') ? array_values(old('items')) : array_map(fn ($i) => array_merge($i, ['tabs' => CustomMenu::tabsText($i)]), $items);
        // Ohne Einträge ein Beispiel vorbereiten (wird erst beim Speichern übernommen)
        $example = ! $items && ! old('items');
        if ($example) {
            $rows = [['id' => '', 'label' => 'Infrastruktur', 'icon' => 'building', 'level' => 'staff', 'tabs' => 'Projektoren/Beamer | /beamer']];
        }
        $rows[] = ['id' => '', 'label' => '', 'icon' => 'grid', 'level' => 'staff', 'section' => '', 'tabs' => ''];
        $secRows = old('sections') ? array_values(old('sections')) : $sections;
        $secRows[] = ['id' => '', 'label' => ''];
        // Auswahl «Abschnitt» für Menüpunkte und Plugins (nur gespeicherte Abschnitte)
        $choices = ['' => '– ohne (bei den easychurch-Punkten) –'] + array_column($sections, 'label', 'id');
    @endphp

    <form method="post" action="{{ route('admin.menu.save') }}">
        @csrf @method('put')
        <fieldset @disabled($readonly) style="border:0;padding:0;margin:0">
            <h2>Abschnitte</h2>
            <div class="menu-grid sort-list" id="m-sections" style="margin-bottom:8px">
                @foreach ($secRows as $n => $sec)
                    @php $syn = ($sec['id'] ?? '') === CustomMenu::SYNOLOGY; $newSec = $loop->last; @endphp
                    <section class="card pad sort-item" draggable="true">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px">
                            <h3 style="margin:0"><span class="sort-grip" title="Ziehen zum Sortieren" aria-hidden="true">{!! Icon::svg('grip', 14) !!}</span> {{ $newSec ? 'Neuer Abschnitt' : ($syn ? 'Dateiablage (Synology)' : 'Abschnitt') }}</h3>
                            @unless ($newSec || $syn)<label class="check-inline small"><input type="checkbox" name="sections[{{ $n }}][delete]" value="1"> Entfernen</label>@endunless
                        </div>
                        <input type="hidden" name="sections[{{ $n }}][id]" value="{{ $sec['id'] ?? '' }}">
                        <label for="s-{{ $n }}-label">Überschrift</label>
                        <input id="s-{{ $n }}-label" name="sections[{{ $n }}][label]" maxlength="40" value="{{ $sec['label'] ?? '' }}" @if ($newSec) placeholder="z. B. Infrastruktur" @elseif ($syn) placeholder="{{ \App\Support\Synology::DEFAULT_MENU_LABEL }}" @endif>
                        @if ($syn)<p class="hint" style="margin:6px 0 0">Zeigt zuerst die Synology-Dienste, die unter Anmeldung &amp; SSO eingeblendet sind, danach die Menüpunkte und Plugins dieses Abschnitts.</p>@endif
                    </section>
                @endforeach
            </div>
            <p class="hint" style="margin-bottom:18px">Einen neuen Abschnitt zuerst speichern, danach kann man ihm Menüpunkte und Plugins zuweisen. Wird ein Abschnitt entfernt, rücken seine Punkte zu den easychurch-Punkten.</p>

            <h2>Eigene Menüpunkte</h2>
            @if ($example)
                <p class="hint">Vorschlag für den ersten Menüpunkt. Mit «Speichern» übernehmen oder anpassen.</p>
            @endif
            <div class="menu-grid sort-list" id="m-order">
                @foreach ($rows as $n => $r)
                    @php $new = $loop->last; @endphp
                    <section class="card pad sort-item" draggable="true">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px">
                            <h2 style="margin:0"><span class="sort-grip" title="Ziehen zum Sortieren" aria-hidden="true">{!! Icon::svg('grip', 14) !!}</span> {{ $new ? 'Neuer Menüpunkt' : ($r['label'] ?: 'Menüpunkt') }}</h2>
                            @unless ($new)<label class="check-inline small"><input type="checkbox" name="items[{{ $n }}][delete]" value="1"> Entfernen</label>@endunless
                        </div>
                        <input type="hidden" name="items[{{ $n }}][id]" value="{{ $r['id'] }}">
                        <label for="m-{{ $n }}-label">Name</label>
                        <input id="m-{{ $n }}-label" name="items[{{ $n }}][label]" maxlength="40" value="{{ $r['label'] }}" @if ($new) placeholder="z. B. Infrastruktur" @endif>
                        <div class="form-row two">
                            <div>
                                <label for="m-{{ $n }}-icon">Symbol</label>
                                <select id="m-{{ $n }}-icon" name="items[{{ $n }}][icon]">
                                    @foreach (CustomMenu::ICONS as $ic)<option value="{{ $ic }}" @selected($r['icon'] === $ic)>{{ $ic }}</option>@endforeach
                                </select>
                            </div>
                            <div>
                                <label for="m-{{ $n }}-level">Sichtbar ab</label>
                                <select id="m-{{ $n }}-level" name="items[{{ $n }}][level]">
                                    @foreach (CustomMenu::LEVELS as $lv)<option value="{{ $lv }}" @selected($r['level'] === $lv)>{{ __('tier.level.'.$lv) }}</option>@endforeach
                                </select>
                            </div>
                        </div>
                        <label for="m-{{ $n }}-section">Abschnitt</label>
                        <select id="m-{{ $n }}-section" name="items[{{ $n }}][section]">
                            @foreach ($choices as $sid => $slabel)<option value="{{ $sid }}" @selected(($r['section'] ?? '') === (string) $sid)>{{ $slabel }}</option>@endforeach
                        </select>
                        <label for="m-{{ $n }}-tabs">Tabs <small class="muted">(je Zeile «Name | Adresse», Adresse mit https:// oder / für diesen Server)</small></label>
                        <textarea id="m-{{ $n }}-tabs" name="items[{{ $n }}][tabs]" rows="3" placeholder="Projektoren/Beamer | /beamer">{{ $r['tabs'] }}</textarea>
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
        </fieldset>
    </form>
    <p class="hint" style="margin-top:12px">Die eingebettete Seite muss das Einbetten erlauben. Seiten auf demselben Server (Adresse mit /) gehen in der Regel ohne Weiteres.</p>
    <script>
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
