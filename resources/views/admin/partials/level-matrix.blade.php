@php
    /** @var array $themes @var array<string,string> $lowest Schlüssel → niedrigste Stufe @var list<string> $levels @var bool $isAdmin */
    $rank = array_flip($levels);
    $cols = array_merge($levels, ['admin']);
    $head = '<tr><th></th>'.collect($cols)->map(fn ($lv) => '<th class="mx-c">'.e($lv === 'admin' ? __('tier.admin') : __("tier.level.$lv")).'</th>')->implode('').'</tr>';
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
        Rollen erhalten Personen über Gruppen oder Teams, die unter <a href="{{ route('admin.roles', ['tab' => 'special']) }}">Spezialrechte</a> als Rolle markiert sind.</p>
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
