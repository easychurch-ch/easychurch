@php
    /** @var array $themes @var array<string,string> $lowest @var list<object> $roleGroups @var iterable $otherGroups @var bool $isAdmin @var list<object> $kept @var iterable $allGroups */
    $rank = array_flip($levels);
@endphp
<section class="card pad">
    <h2>Spezialrechte</h2>
    <p class="muted">Hier erscheinen die Gruppen und Teams, die du als Rolle markiert hast. Jeder Gruppe weist du zuerst eine <b>Basisrolle</b> zu – das ist die Ausgangslage:
        alle Rechte dieser Standardrolle (und der Rollen links davon) gelten für die Mitglieder automatisch und sind unten als geerbt markiert.
        Dazu kannst du einzelne <b>Zusatzrechte</b> buchen. Gehört jemand zu mehreren Rollen-Gruppen, addieren sich die Rechte.</p>
    @if ($isAdmin)
        <form method="post" action="{{ route('admin.roles.special.add') }}" class="add-row">
            @csrf
            <select name="group_id" required aria-label="Gruppe oder Team als Rolle markieren">
                <option value="">– Gruppe oder Team als Rolle hinzufügen –</option>
                @foreach ($otherGroups as $g)<option value="{{ $g->id }}">{{ $g->name }}@if ($g->is_team) (Team)@endif</option>@endforeach
            </select>
            <button class="btn btn-dark" type="submit">Hinzufügen</button>
        </form>
    @else
        <p class="muted small">Nur ein Administrator kann Rollen-Gruppen festlegen und ändern.</p>
    @endif
</section>

@if ($kept)
    <section class="card pad todo-card todo-orange" id="kept">
        <h2>Spezialrechte ohne Gruppe</h2>
        <p class="muted">Diese Spezialrechte stammen aus einer Migration mit Leeren. Ihre Gruppe gab es danach nicht mehr (weder über die kOOL-ID noch über den Namen eindeutig zu finden).
            Sie gehen nicht verloren: Weise sie einer Gruppe zu oder verwirf sie. Bei der nächsten Migration wird die Zuordnung erneut versucht.</p>
        <table class="data">
            <thead><tr><th>Frühere Gruppe</th><th>Basisrolle</th><th>Zusatzrechte</th><th></th></tr></thead>
            <tbody>
            @foreach ($kept as $k)
                <tr>
                    <td><b>{{ $k->group_name }}</b>@if ($k->is_team) <span class="tag">Team</span>@endif
                        @if ($k->group_path && $k->group_path !== $k->group_name)<div class="muted small">{{ $k->group_path }}</div>@endif</td>
                    <td>{{ $k->grants_level ? __("tier.level.{$k->grants_level}") : '–' }}</td>
                    <td>{{ count($k->grant_keys) }}</td>
                    <td>
                        @if ($isAdmin)
                            <form method="post" action="{{ route('admin.roles.kept.assign', $k->id) }}" class="add-row" style="margin:0">
                                @csrf
                                <select name="group_id" required aria-label="Gruppe für «{{ $k->group_name }}»">
                                    <option value="">– Gruppe wählen –</option>
                                    @foreach ($allGroups as $g)<option value="{{ $g->id }}">{{ $g->name }}@if ($g->is_team) (Team)@endif</option>@endforeach
                                </select>
                                <button class="btn btn-dark" type="submit">Zuweisen</button>
                            </form>
                            <form method="post" action="{{ route('admin.roles.kept.discard', $k->id) }}" onsubmit="return confirm('Diese Spezialrechte endgültig verwerfen?')" style="margin-top:4px">
                                @csrf @method('delete')
                                <button class="btn-link" type="submit" style="color:var(--danger)">Verwerfen</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>
@endif

@forelse ($roleGroups as $g)
    @php
        $inherited = $g->grants_level ? \App\Support\LevelMatrix::inheritedKeys($g->grants_level) : [];
        $extra = array_flip($g->extra);
        $baseName = $g->grants_level ? __("tier.level.{$g->grants_level}") : null;
    @endphp
    <section class="card pad" id="g-{{ $g->id }}">
        <form method="post" action="{{ route('admin.roles.special.save', $g->id) }}">
            @csrf @method('put')
            <div class="page-head" style="margin-bottom:8px">
                <h2 style="margin:0"><a href="{{ route('people.groups.show', $g->id) }}">{{ $g->name }}</a>
                    @if ($g->is_team)<span class="tag">Team</span>@endif
                    @unless ($g->is_active)<span class="tag">inaktiv</span>@endunless
                    <span class="tag">{{ $g->members }} {{ $g->members === 1 ? 'Mitglied' : 'Mitglieder' }}</span></h2>
            </div>
            <label class="field" style="max-width:320px">Basisrolle (Ausgangslage)
                <select name="base" @disabled(! $isAdmin)>
                    <option value="">– keine –</option>
                    @foreach (\App\Support\LevelMatrix::baseRoles() as $lv)
                        <option value="{{ $lv }}" @selected($g->grants_level === $lv)>{{ __("tier.level.$lv") }}</option>
                    @endforeach
                </select>
            </label>
            <p class="muted small">Geerbt: {{ count($inherited) }} Einträge aus «{{ $baseName ?? 'keine Basisrolle' }}»@if ($g->grants_level) – Änderst du die Basisrolle, speichere zuerst, danach siehst du die geerbten Rechte.@endif</p>
            <details @if ($g->extra) open @endif>
                <summary style="cursor:pointer;font-weight:600;margin:6px 0">Rechte, Menüpunkte und Felder ({{ count($g->extra) }} zusätzlich)</summary>
                <div class="mx-wrap">
                    <table class="data mx">
                        @foreach ($themes as $id => $t)
                            @continue(! count($t['rows']))
                            <tbody>
                                <tr class="mx-group"><th colspan="2">{{ $t['title'] }}</th></tr>
                                @foreach ($t['rows'] as $row)
                                    <tr @class(['mx-sens' => $row['sensitive']])>
                                        <td>{{ $row['label'] }}@if ($row['sensitive']) <span class="small" style="color:var(--danger)">sensibel</span>@endif</td>
                                        <td class="mx-c" style="width:150px">
                                            @if (isset($inherited[$row['key']]))
                                                <span class="mx-x" title="geerbt von «{{ $baseName }}»">✕ geerbt</span>
                                            @elseif ($isAdmin)
                                                <label class="check" style="margin:0"><input type="checkbox" name="keys[]" value="{{ $row['key'] }}" @checked(isset($extra[$row['key']]))> zusätzlich</label>
                                            @else
                                                {!! isset($extra[$row['key']]) ? '<span class="mx-x">✕ zusätzlich</span>' : '<span class="mx-o"></span>' !!}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
            </details>
            @if ($isAdmin)
                <div class="actions"><button class="btn btn-dark" type="submit">Speichern</button></div>
            @endif
        </form>
        @if ($isAdmin)
            <form method="post" action="{{ route('admin.roles.special.remove', $g->id) }}" onsubmit="return confirm('Die Gruppe ist danach keine Rolle mehr; Basisrolle und Zusatzrechte entfallen.')" style="margin-top:8px">
                @csrf @method('delete')
                <button class="btn-link" type="submit" style="color:var(--danger)">Nicht mehr als Rolle verwenden</button>
            </form>
        @endif
    </section>
@empty
    <p class="muted">Noch keine Gruppe als Rolle markiert.</p>
@endforelse
