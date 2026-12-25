{{-- Felder eines eigenen Menüpunkts: $n = Nummer im Formular, $r = Werte, $choices = Abschnitte (nur bei neuen; sonst gilt der Platz im Aufbau) --}}
<input type="hidden" name="items[{{ $n }}][id]" value="{{ $r['id'] ?? '' }}">
<label for="m-{{ $n }}-label">Name</label>
<input id="m-{{ $n }}-label" name="items[{{ $n }}][label]" maxlength="40" value="{{ $r['label'] ?? '' }}" placeholder="z. B. Infrastruktur" @if ($required ?? false) data-required @endif>
<div class="form-row two">
    <div>
        <label for="m-{{ $n }}-icon">Symbol</label>
        <select id="m-{{ $n }}-icon" name="items[{{ $n }}][icon]">
            @foreach (\App\Support\CustomMenu::ICONS as $ic)<option value="{{ $ic }}" @selected(($r['icon'] ?? 'grid') === $ic)>{{ $ic }}</option>@endforeach
        </select>
    </div>
    <div>
        <label for="m-{{ $n }}-level">Sichtbar ab</label>
        <select id="m-{{ $n }}-level" name="items[{{ $n }}][level]">
            @foreach (\App\Support\CustomMenu::LEVELS as $lv)<option value="{{ $lv }}" @selected(($r['level'] ?? 'staff') === $lv)>{{ __('tier.level.'.$lv) }}</option>@endforeach
        </select>
    </div>
</div>
@isset ($choices)
<label for="m-{{ $n }}-section">Abschnitt</label>
<select id="m-{{ $n }}-section" name="items[{{ $n }}][section]">
    @foreach ($choices as $sid => $slabel)<option value="{{ $sid }}" @selected(($r['section'] ?? '') === (string) $sid)>{{ $slabel }}</option>@endforeach
</select>
@endisset
<label for="m-{{ $n }}-tabs">Tabs <small class="muted">(je Zeile «Name | Adresse», Adresse mit https:// oder / für diesen Server)</small></label>
<textarea id="m-{{ $n }}-tabs" name="items[{{ $n }}][tabs]" rows="3" placeholder="Projektoren/Beamer | /beamer" @if ($required ?? false) data-required @endif>{{ $r['tabs'] ?? '' }}</textarea>
