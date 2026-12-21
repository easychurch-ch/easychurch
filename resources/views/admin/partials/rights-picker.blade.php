@php
    /**
     * Eingeklappte Rechteliste: Aufgeklappt sind zuerst nur die zugewiesenen Rechte zu sehen, «Alle einblenden» zeigt den Rest.
     *
     * @var array $themes wie LevelMatrix::catalog() @var string $name Feldname @var list<string> $checked @var string $title @var string $empty
     * @var array<string, true>|null $inherited geerbte Schlüssel @var string|null $baseName @var string $word «zusätzlich»/«zugewiesen»
     * @var bool $readonly nur ansehen @var bool $lockSensitive sensible Rechte sind nicht vergebbar (Bestehende bleiben) @var bool $all von Anfang an alle zeigen
     */
    $inherited ??= [];
    $baseName ??= null;
    $readonly ??= false;
    $lockSensitive ??= false;
    $all ??= false;
    // Seite nur zum Ansehen (Layout sperrt alle Eingaben): ohne Umschalter, nur die vergebenen Rechte
    $viewOnly = (bool) request()->attributes->get('admin.readonly');
    $on = array_flip($checked);
    $count = 0;
    foreach ($themes as $t) {
        foreach ($t['rows'] as $row) {
            $count += isset($on[$row['key']]) && ! isset($inherited[$row['key']]) ? 1 : 0;
        }
    }
@endphp
<details class="rx" data-rights>
    <summary><span class="rx-title">{{ $title }}</span>
        <span class="tag"><span data-rx-count>{{ $count }}</span> {{ $word }}</span>
        @if ($inherited)<span class="tag">{{ count($inherited) }} geerbt</span>@endif
    </summary>
    @unless ($viewOnly)<label class="rx-toggle"><input type="checkbox" data-rx-all @checked($all)> Alle einblenden</label>@endunless
    <div @class(['rx-list', 'rx-all' => $all])>
        <p class="rx-empty muted small">{{ $viewOnly ? 'Keine Rechte zugewiesen.' : $empty }}</p>
        @foreach ($themes as $t)
            @continue(! count($t['rows']))
            <div class="rx-group">
                <div class="rx-head">{{ $t['title'] }}</div>
                @foreach ($t['rows'] as $row)
                    @php
                        $isInherited = isset($inherited[$row['key']]);
                        $isOn = ! $isInherited && isset($on[$row['key']]);
                        $locked = $lockSensitive && $row['sensitive'];
                    @endphp
                    <label @class(['rx-row', 'rx-on' => $isOn, 'rx-inh' => $isInherited]) @isset($row['hint']) title="{{ $row['hint'] }}" @endisset>
                        @if ($isInherited)
                            <input type="checkbox" checked disabled>
                        @else
                            <input type="checkbox" name="{{ $name }}" value="{{ $row['key'] }}" @checked($isOn) @disabled($readonly || $locked)>
                        @endif
                        <span>{{ $row['label'] }}
                            @if ($row['sensitive'])<span class="small rx-sens">sensibel</span>@endif
                            @if ($isInherited)<span class="small muted">geerbt von «{{ $baseName }}»</span>@endif
                        </span>
                    </label>
                    @if ($locked && $isOn)
                        {{-- Bestehendes sensibles Recht behalten, auch wenn der Bearbeiter es nicht vergeben darf --}}
                        <input type="hidden" name="{{ $name }}" value="{{ $row['key'] }}">
                    @endif
                @endforeach
            </div>
        @endforeach
    </div>
</details>
