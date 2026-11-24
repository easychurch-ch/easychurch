@php
    /** @var array $matrix @var array $grants @var list<string> $levels @var bool $isAdmin */
    $cols = array_merge($levels, ['admin']);
    $has = fn (string $level, string $key) => $level === 'admin' || isset($grants[$level][$key]);
    $cell = function (string $key, ?string $label = null) use ($cols, $has, $isAdmin) {
        $out = '';
        foreach ($cols as $lv) {
            $on = $has($lv, $key);
            $fixed = $lv === 'admin' || ! $isAdmin;
            $out .= '<td class="mx-c">'.($fixed
                ? ($on ? '<span class="mx-x" aria-label="ja">✕</span>' : '<span class="mx-o" aria-label="nein"></span>')
                : '<input type="checkbox" name="grant['.$lv.'][]" value="'.e($key).'"'.($on ? ' checked' : '').' aria-label="'.e(($label ?? $key).' – '.__("tier.level.$lv")).'">').'</td>';
        }

        return $out;
    };
    $head = '<tr><th></th>'.collect($cols)->map(fn ($lv) => '<th class="mx-c">'.e($lv === 'admin' ? __('tier.admin') : __("tier.level.$lv")).'</th>')->implode('').'</tr>';
    $moduleNames = ['core' => 'Verwaltung', 'people' => 'Personen & Gruppen', 'events' => 'Termine', 'reservations' => 'Reservationen', 'rota' => 'Dienstplan', 'portal' => 'Portal'];
@endphp
<section class="card pad" id="matrix">
    <h2>Master-Matrix der Freischaltstufen</h2>
    <p class="muted">Ein ✕ bedeutet: Die Stufe hat das Recht, sieht den Menüpunkt oder darf das Feld sehen bzw. ändern.
        @if ($isAdmin) Du kannst die Häkchen setzen und unten speichern. @else Nur ein Administrator darf die Matrix ändern. @endif
        Menüpunkte blenden nur aus – ob jemand eine Seite öffnen darf, bestimmen die Rechte. Rollen (unten) vergeben zusätzliche Rechte darüber hinaus.
        Sensible Felder sind weiterhin zusätzlich über das Recht «Sensible Felder» freigegeben.</p>
    <h3>Wer erhält welche Rolle?</h3>
    <p class="muted"><b>Registriert</b> ist das Grundrecht nach der Registrierung. Die übrigen Rollen erhalten Personen über Gruppen oder Teams, die eine Rolle erteilen
        (@if ($isAdmin)in der Gruppe unter «Erteilt die Rolle» einstellen@else nur ein Administrator stellt das in der Gruppe ein @endif). Rechte aus mehreren Rollen addieren sich.</p>
    <table class="data" style="margin-bottom:8px">
        @foreach (array_slice($levels, 1) as $lv)
            <tr><td style="width:180px"><b>{{ __("tier.level.$lv") }}</b></td><td>
                @forelse ($levelGroups[$lv] ?? [] as $g)
                    <a class="tag" href="{{ route('people.groups.show', $g->id) }}">{{ $g->name }}@if ($g->is_team) · Team @endif @unless ($g->is_active) · inaktiv @endunless</a>
                @empty
                    <span class="muted">noch keine Gruppe – Rolle wird nur über die Person vergeben</span>
                @endforelse
            </td></tr>
        @endforeach
    </table>
    <form method="post" action="{{ route('admin.roles.matrix') }}">
        @csrf
        <div class="mx-wrap">
            <h3>Rechte</h3>
            <table class="data mx">
                @foreach ($matrix['permissions'] as $module => $items)
                    <tbody>
                        <tr class="mx-group"><th colspan="{{ count($cols) + 1 }}">{{ $moduleNames[$module] ?? $module }}</th></tr>
                        {!! $head !!}
                        @foreach ($items as $d)
                            <tr><td>{{ $d['label'] }}@if ($d['sensitive']) <span class="small" style="color:var(--danger)">sensibel</span>@endif <code class="small muted">{{ $d['key'] }}</code></td>{!! $cell($d['key'], $d['label']) !!}</tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>

            <h3>Menüpunkte</h3>
            <table class="data mx">
                @foreach ($matrix['menu'] as $group => $items)
                    <tbody>
                        <tr class="mx-group"><th colspan="{{ count($cols) + 1 }}">{{ $group }}</th></tr>
                        {!! $head !!}
                        @foreach ($items as $m)
                            <tr><td>{{ $m['label'] }}</td>{!! $cell($m['key'], $m['label']) !!}</tr>
                        @endforeach
                    </tbody>
                @endforeach
            </table>

            <h3>Felder</h3>
            <table class="data mx">
                @foreach ($matrix['fields'] as $group => $rows)
                    <tbody>
                        <tr class="mx-group"><th colspan="{{ count($cols) + 1 }}">{{ $group }}</th></tr>
                        {!! $head !!}
                        @foreach ($rows as $f)
                            <tr><td>{{ $f['label'] }} – sehen @if ($f['sensitive']) <span class="small" style="color:var(--danger)">sensibel</span>@endif</td>{!! $cell($f['read'], $f['label'].' sehen') !!}</tr>
                            <tr><td>{{ $f['label'] }} – ändern</td>{!! $cell($f['write'], $f['label'].' ändern') !!}</tr>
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