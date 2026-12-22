<div class="form-grid">
    <div class="form-row"><label for="a-name">Name wie im Schliesssystem *</label><input id="a-name" name="name" value="{{ old('name', $access?->name) }}" maxlength="190" required placeholder="z. B. 10_Technik"></div>
    <div class="form-row"><label for="a-desc">Beschreibung</label><input id="a-desc" name="description" value="{{ old('description', $access?->description) }}" maxlength="500" placeholder="z. B. Haupteingang und Technikraum"></div>
</div>
