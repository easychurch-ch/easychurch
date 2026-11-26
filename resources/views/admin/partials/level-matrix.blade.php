@php
    /** @var array $rules @var \Illuminate\Support\Collection $groupNames @var array $themes @var array<string,string> $lowest Schlüssel → niedrigste Stufe @var list<string> $levels @var bool $isAdmin */
    $rank = array_flip($levels);
    $cols = array_merge($levels, ['admin']);
    $head = '<tr><th></th>'.collect($cols)->map(function ($lv) use ($rules) {
        $name = e($lv === 'admin' ? __('tier.admin') : __("tier.level.$lv"));

        return '<th class="mx-c">'.(isset($rules[$lv]) ? '<button type="button" class="mx-h" data-rule="'.$lv.'" title="Regel anzeigen/bearbeiten: wer bekommt diese Rolle automatisch?">'.$name.' ✎</button>' : $name).'</th>';
    })->implode('').'</tr>';
    $cell = function (string $key, string $label) use ($cols, $rank, $lowest, $isAdmin) {
        $min = $lowest[$key] ?? null;
        $out = '';
        foreach ($cols as $lv) {
            $on = $lv === 'admin' || ($min !== null && $rank[$lv] >= $rank[$min]);
            if ($lv === 'admin' || ! $isAdmin) {
                $out .= '<td class="mx-c">'.($on ? '<span class="mx-x" aria-label="ja">✕</span>' : '<span class="mx-o" aria-label="nein"></span>').'</td>';
            } else {
                $out .= '<td class="mx-c"><input type="checkbox" data-mx="'.$rank[$lv].'" name="grant['.$lv.'][]" value="'.e($key).'"'.($on ? ' checked' : '').' aria-label="'.e($label.' – '.__("tier.level.$lv")).'"></td>';
            }
        }

        return $out;
    };
@endphp
<section class="card pad" id="matrix">
    <h2>Standardrollen</h2>
    <p class="muted">Die Rechte werden nach rechts vererbt: Setzt du ein Recht bei <b>Mitglied</b>, haben es auch Mitarbeiter, Leiter, Angestellte und Gemeindeleitung.
        <b>Registriert</b> ist das Grundrecht nach der Registrierung. Je Thema stehen oben die schwachen, unten die sensiblen Rechte.
        @if ($isAdmin) Haken setzen genügt, die Rollen rechts davon werden automatisch mitgesetzt. @else Nur ein Administrator darf die Matrix ändern. @endif
        Menüpunkte blenden nur aus – ob jemand eine Seite öffnen darf, bestimmen die Rechte. Sensible Felder sind zusätzlich über das Recht «Sensible Felder» freigegeben.
        Wer eine Rolle bekommt, bestimmt eine <b>Regel</b>: Klicke auf den Rollennamen in der Kopfzeile (✎). Die Regeln werden bei jeder Änderung an Person oder Gruppe geprüft; trifft keine zu, gilt «Registriert». Gruppen und Teams mit Zusatzrechten findest du unter <a href="{{ route('admin.roles', ['tab' => 'special']) }}">Spezialrechte</a>.</p>
    <form method="post" action="{{ route('admin.roles.matrix') }}" id="mx-form">
        @csrf
        <div class="mx-wrap">
            <table class="data mx">
                @foreach ($themes as $id => $t)
                    @continue(! count($t['rows']))
                    <tbody>
                        <tr class="mx-group"><th colspan="{{ count($cols) + 1 }}" id="theme-{{ $id }}">{{ $t['title'] }}</th></tr>
                        {!! $head !!}
                        @foreach ($t['rows'] as $row)
                            <tr @class(['mx-sens' => $row['sensitive']])><td>{{ $row['label'] }}@if ($row['sensitive']) <span class="small" style="color:var(--danger)">sensibel</span>@endif @isset($row['hint'])<code class="small muted">{{ $row['hint'] }}</code>@endisset</td>{!! $cell($row['key'], $row['label']) !!}</tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>
            <p class="muted small">Weitere Felder (Kontakte, Adressen, Zusatzfelder) folgen; bis dahin gilt dort das bisherige Recht «Sensible Felder».</p>
        </div>
        @if ($isAdmin)
            <div class="actions"><button class="btn btn-dark" type="submit">Matrix speichern</button></div>
        @endif
    </form>
</section>
@if ($isAdmin)
<script>
    // Vererbung nach rechts: Anhaken setzt alle Zellen rechts mit; Abhaken entfernt diese und alle links davon
    document.getElementById('mx-form').addEventListener('change', (e) => {
        const box = e.target;
        if (box.dataset.mx === undefined) return;
        const at = Number(box.dataset.mx);
        box.closest('tr').querySelectorAll('input[data-mx]').forEach((b) => {
            const i = Number(b.dataset.mx);
            if (box.checked && i > at) b.checked = true;
            if (! box.checked && i < at) b.checked = false;
        });
    });
</script>
@endif

<dialog class="news-modal ev-modal" id="rule-dlg">
    {{-- Kopfzeile direkt im Dialog (nicht im Formular): nur dann sitzt sie bündig oben und das Innere bekommt den seitlichen Abstand --}}
    <div class="news-modal-head">
        <h3 id="rule-title">Regel</h3>
        <button type="button" class="btn" id="rule-close">Schliessen</button>
    </div>
    <form method="post" id="rule-form" action="">
        @csrf @method('put')
        <p class="muted small">Eine Person erhält diese Rolle, wenn die Regel zutrifft. Gruppen werden über den Namen angesprochen (alle Gruppen dieses Namens). Trifft keine Regel zu, bleibt die Person «Registriert»; fällt eine höhere Rolle weg, gilt die nächsttiefere zutreffende.</p>
        <label class="field">Verknüpfung
            <select name="match" id="rule-match" @disabled(! $isAdmin)>
                <option value="any">ODER – eine Bedingung genügt</option>
                <option value="all">UND – alle Bedingungen müssen zutreffen</option>
            </select>
        </label>
        <div id="rule-rows"></div>
        @if ($isAdmin)
            <div class="actions" style="margin-top:8px">
                <button type="button" class="btn" id="rule-add-group">+ Gruppenmitgliedschaft</button>
                <button type="button" class="btn" id="rule-add-small">+ Kleingruppe</button>
                <button type="button" class="btn" id="rule-add-field">+ Personenfeld</button>
            </div>
            <div class="actions" style="margin-top:12px"><button class="btn btn-dark" type="submit">Regel speichern und alle Personen neu berechnen</button></div>
        @else
            <p class="muted small">Nur ein Administrator darf Regeln ändern.</p>
        @endif
    </form>
    <datalist id="rule-groups">@foreach ($groupNames as $gn)<option value="{{ $gn }}">@endforeach</datalist>
</dialog>
<script>
    (() => {
        const RULES = @json($rules), FIELDS = @json(\App\Support\LevelRules::FIELDS), OPS = @json(\App\Support\LevelRules::OPS), ROLES = @json(\App\Support\LevelRules::ROLES);
        const NAMES = @json(collect($levels)->mapWithKeys(fn ($lv) => [$lv => __("tier.level.$lv")])), EDIT = @json($isAdmin), BASE = @json(url('/admin/roles/rule'));
        const dlg = document.getElementById('rule-dlg'), rows = document.getElementById('rule-rows');
        let n = 0;
        const opts = (map, cur) => Object.entries(map).map(([k, v]) => `<option value="${k}"${k === cur ? ' selected' : ''}>${v}</option>`).join('');
        const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
        const dis = EDIT ? '' : ' disabled';
        function addRow(c) {
            const i = n++, d = document.createElement('div');
            d.className = 'actions'; d.style.cssText = 'align-items:center;margin:6px 0;gap:8px;flex-wrap:wrap';
            if (c.type === 'small_group') {
                d.innerHTML = `<b>Kleingruppe</b><input type="hidden" name="conditions[${i}][type]" value="small_group"><input name="conditions[${i}][group]" value="${esc(c.group)}" placeholder="Name (leer = irgendeine Kleingruppe)" style="min-width:230px"${dis}><select name="conditions[${i}][role]"${dis}>${opts(ROLES, c.role)}</select>`;
            } else if (c.type === 'field') {
                d.innerHTML = `<b>Person</b><input type="hidden" name="conditions[${i}][type]" value="field"><select name="conditions[${i}][field]"${dis}>${opts(FIELDS, c.field)}</select>`
                    + `<select name="conditions[${i}][op]"${dis}>${opts(OPS, c.op)}</select><input name="conditions[${i}][value]" value="${esc(c.value)}" placeholder="Wert"${dis}>`;
            } else {
                d.innerHTML = `<b>Gruppe</b><input type="hidden" name="conditions[${i}][type]" value="group"><input name="conditions[${i}][group]" list="rule-groups" value="${esc(c.group)}" placeholder="Gruppenname (leer = irgendeine Gruppe)" style="min-width:230px"${dis}>`
                    + `<label class="check-inline"><input type="checkbox" name="conditions[${i}][children]" value="1"${c.children ? ' checked' : ''}${dis}> inkl. Untergruppen</label><select name="conditions[${i}][role]"${dis}>${opts(ROLES, c.role)}</select>`;
            }
            if (EDIT) { const x = document.createElement('button'); x.type = 'button'; x.className = 'btn'; x.textContent = '✕'; x.title = 'Bedingung entfernen'; x.onclick = () => d.remove(); d.append(x); }
            rows.append(d);
        }
        document.querySelectorAll('[data-rule]').forEach((b) => b.addEventListener('click', () => {
            const lv = b.dataset.rule, r = RULES[lv] || { match: 'any', conditions: [] };
            document.getElementById('rule-title').textContent = 'Regel für «' + NAMES[lv] + '»';
            document.getElementById('rule-form').action = BASE + '/' + lv;
            document.getElementById('rule-match').value = r.match;
            rows.innerHTML = ''; n = 0;
            r.conditions.forEach(addRow);
            if (! r.conditions.length) rows.innerHTML = '<p class="muted small">Noch keine Bedingung – niemand bekommt diese Rolle automatisch.</p>';
            dlg.showModal();
        }));
        const add = (c) => { if (rows.querySelector('p')) rows.innerHTML = ''; addRow(c); };
        document.getElementById('rule-add-group')?.addEventListener('click', () => add({ type: 'group', group: '', children: false, role: 'any' }));
        document.getElementById('rule-add-small')?.addEventListener('click', () => add({ type: 'small_group', group: '', role: 'lead' }));
        document.getElementById('rule-add-field')?.addEventListener('click', () => add({ type: 'field', field: 'status', op: '=', value: '' }));
        document.getElementById('rule-close').addEventListener('click', () => dlg.close());
    })();
</script>
