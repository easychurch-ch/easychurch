@extends('layouts.app')
@php use App\Support\Icon; use App\Support\CustomMenu; @endphp

@section('title', 'Menü')

@section('content')
    <h1>Menü</h1>
    <p class="muted" style="margin-bottom:18px">Eigene Menüpunkte für Seiten ausserhalb von easychurch. Sie stehen im Hauptmenü nach den easychurch-Punkten und vor der Dateiablage. Jeder Tab öffnet eine Seite eingebettet im Rahmen von easychurch. Reihenfolge durch Ziehen am Griff festlegen.</p>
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
        $rows[] = ['id' => '', 'label' => '', 'icon' => 'grid', 'level' => 'staff', 'tabs' => ''];
    @endphp

    <form method="post" action="{{ route('admin.menu.save') }}">
        @csrf @method('put')
        <fieldset @disabled($readonly) style="border:0;padding:0;margin:0">
            <div class="card pad" style="margin-bottom:16px">
                <label for="m-heading">Überschrift der Trennlinie <small class="muted">(leer = keine Trennlinie, die Punkte folgen direkt dem Hauptmenü)</small></label>
                <input id="m-heading" name="heading" maxlength="40" value="{{ old('heading', $heading) }}" style="max-width:360px">
            </div>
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
                        <label for="m-{{ $n }}-tabs">Tabs <small class="muted">(je Zeile «Name | Adresse», Adresse mit https:// oder / für diesen Server)</small></label>
                        <textarea id="m-{{ $n }}-tabs" name="items[{{ $n }}][tabs]" rows="3" placeholder="Projektoren/Beamer | /beamer">{{ $r['tabs'] }}</textarea>
                    </section>
                @endforeach
            </div>
            @unless ($readonly)<button class="btn btn-dark" type="submit" style="margin-top:12px">Speichern</button>@endunless
        </fieldset>
    </form>
    <p class="hint" style="margin-top:12px">Die eingebettete Seite muss das Einbetten erlauben. Seiten auf demselben Server (Adresse mit /) gehen in der Regel ohne Weiteres.</p>
    <script>
        (() => {
            const list = document.getElementById('m-order');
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
                [...list.querySelectorAll('.sort-item')].forEach((card, i) => card.querySelectorAll('[name^="items["]').forEach(f => { f.name = f.name.replace(/^items\[\d+\]/, 'items[' + i + ']'); }));
            });
        })();
    </script>
@endsection
