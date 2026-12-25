@extends('layouts.app')
@php use App\Support\Icon; use App\Support\CustomMenu; @endphp

@section('title', 'Menü')

@section('content')
    @php
        $readonly = request()->attributes->get('admin.readonly');
        // Nach einem Eingabefehler die Angaben behalten; der Eintrag ohne id stammt aus dem Fenster «Neu …»
        $rows = old('items') !== null ? array_values(old('items')) : array_map(fn ($i) => array_merge($i, ['tabs' => CustomMenu::tabsText($i)]), $items);
        $newItem = collect($rows)->first(fn ($r) => empty($r['id'])) ?? [];
        $newSec = collect(old('sections', []))->first(fn ($s) => empty($s['id'])) ?? [];
        $rows = array_values(array_filter($rows, fn ($r) => ! empty($r['id'])));
        $numbers = array_flip(array_column($rows, 'id'));
        $choices = ['' => 'Oberster Teil (ohne Überschrift)'] + array_column(array_slice($board, 1), 'label', 'id');
        $kinds = ['core' => '', 'synology' => 'Synology', 'custom' => 'Eigener', 'plugin' => 'Plugin'];
    @endphp
    <form method="post" action="{{ route('admin.menu.save') }}" id="menu-form">
        @csrf @method('put')
        <fieldset @disabled($readonly) style="border:0;padding:0;margin:0;min-width:0">
            <div class="mb-head">
                <h1>Menü</h1>
                @unless ($readonly)
                    <div class="mb-tools">
                        {{-- «Speichern» zuerst: Die Eingabetaste in einem Feld löst den ersten Knopf des Formulars aus --}}
                        <button class="btn btn-dark" type="submit">Speichern</button>
                        <button type="button" class="btn" data-menu-new="section-dlg" aria-haspopup="dialog">+ Neuer Abschnitt</button>
                        <button type="button" class="btn" data-menu-new="item-dlg" aria-haspopup="dialog">+ Neuer Menüpunkt</button>
                        <span class="mb-dirty" id="mb-dirty" role="status" hidden>Noch nicht gespeichert</span>
                    </div>
                @endunless
            </div>
            <p class="muted" style="margin-bottom:16px">Stell das Hauptmenü durch Ziehen zusammen: Punkte verschieben, in einen anderen Abschnitt legen oder nach rechts einrücken, damit sie dem Punkt darüber untergeordnet sind. Was jemand davon sieht, bestimmen weiterhin die Rechte.</p>
            @if ($errors->any())
                <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            @endif

            {{-- Die versteckten Felder «layout[]» gehen in der Reihenfolge der Seite mit und beschreiben den Aufbau (CustomMenu::parseLayout) --}}
            <div class="mb-board{{ $readonly ? ' mb-readonly' : '' }}" id="mb-board">
                @foreach ($board as $n => $sec)
                    @php $top = $sec['id'] === ''; $syn = $sec['id'] === CustomMenu::SYNOLOGY; @endphp
                    <section class="card mb-sec" data-section="{{ $sec['id'] }}" @if ($top) data-pinned @endif aria-label="{{ $sec['label'] ?: 'Oberster Teil' }}">
                        <input type="hidden" name="layout[]" value="section:{{ $sec['id'] }}">
                        <div class="mb-sec-head">
                            @if ($top)
                                <b>Oberster Teil</b><small class="muted">ohne Überschrift</small>
                            @else
                                @unless ($readonly)<button type="button" class="mb-grip" data-grip="section" title="Abschnitt verschieben (ziehen oder Pfeiltasten)" aria-label="Abschnitt {{ $sec['label'] }} verschieben">{!! Icon::svg('grip', 16) !!}</button>@endunless
                                <input type="hidden" name="sections[{{ $n }}][id]" value="{{ $sec['id'] }}">
                                <input name="sections[{{ $n }}][label]" maxlength="40" value="{{ $sec['label'] }}" aria-label="Überschrift des Abschnitts" @if ($syn) placeholder="{{ \App\Support\Synology::DEFAULT_MENU_LABEL }}" title="Abschnitt der Dateiablage, lässt sich nicht entfernen" @endif>
                                @unless ($syn || $readonly)<button type="submit" class="mb-btn" name="sections[{{ $n }}][delete]" value="1" title="Abschnitt entfernen" aria-label="Abschnitt {{ $sec['label'] }} entfernen" data-confirm="Abschnitt «{{ $sec['label'] }}» entfernen? Seine Menüpunkte rücken in den obersten Teil. Das Menü wird dabei gespeichert.">{!! Icon::svg('trash', 15) !!}</button>@endunless
                            @endif
                        </div>
                        <ul class="mb-list" data-empty="Leer: erscheint nicht im Menü. Zieh Menüpunkte hierher.">
                            @foreach ($sec['items'] as $i)
                                @include('admin.partials.menu-row', ['i' => $i, 'nested' => false])
                                @foreach ($i['nested'] as $c)
                                    @include('admin.partials.menu-row', ['i' => $c, 'nested' => true])
                                @endforeach
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>

            {{-- Fenster gehören zum selben Formular, darum gehen andere Änderungen auf der Seite nicht verloren --}}
            @foreach ($rows as $n => $r)
                <dialog class="news-modal ev-modal" id="item-{{ $r['id'] }}" aria-labelledby="item-{{ $r['id'] }}-title"{{ $errors->has("items.$n.*") ? ' data-open' : '' }}>
                    <div class="news-modal-head"><h3 id="item-{{ $r['id'] }}-title">{{ ($r['label'] ?? '') ?: 'Menüpunkt' }}</h3><button type="button" class="btn" data-dlg-close>Schliessen</button></div>
                    <div>
                        @include('admin.partials.menu-item-fields', ['choices' => null])
                        @unless ($readonly)
                            <div class="actions">
                                <button class="btn btn-dark" type="submit">Speichern</button>
                                <button class="btn" type="submit" name="items[{{ $n }}][delete]" value="1" style="color:var(--danger)" data-confirm="Menüpunkt «{{ $r['label'] ?? '' }}» entfernen? Das Menü wird dabei gespeichert.">Entfernen</button>
                            </div>
                        @endunless
                    </div>
                </dialog>
            @endforeach
            @unless ($readonly)
                <dialog class="news-modal ev-modal menu-new" id="section-dlg" aria-labelledby="section-dlg-title"{{ ! empty($newSec['label']) ? ' data-open' : '' }}>
                    <div class="news-modal-head"><h3 id="section-dlg-title">Neuer Abschnitt</h3><button type="button" class="btn" data-dlg-close>Schliessen</button></div>
                    @php $n = count($board); @endphp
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
    <p class="hint" style="margin-top:14px">Eigene Menüpunkte zeigen Seiten ausserhalb von easychurch. Die Seite muss das Einbetten erlauben; Seiten auf demselben Server (Adresse mit /) gehen in der Regel ohne Weiteres.</p>
    <script src="{{ asset('js/menu-board.js') }}?v={{ filemtime(public_path('js/menu-board.js')) }}" defer></script>
@endsection
