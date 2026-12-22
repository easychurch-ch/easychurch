{{-- Mitglieder einer Gruppe oder Kleingruppe: links Leitung, rechts Mitglieder. Erwartet $g, $members, $edit (verwalten) und $r (Routennamen: add, role, remove). $full: darf auch Leiter bestimmen (sonst nur Vorschläge und Mitglied ↔ Stellvertreter); $pending: offene Aufnahme-Vorschläge; $leadTitle: Titel über der Leitung. --}}
@php
    use App\Support\Icon;
    $full ??= true;
    $pending ??= collect();
    $leadTitle ??= 'Leitung';
    $hints ??= null;   // nur Gruppe «Kleingruppen-Leiter»: Empfehlungen aufnehmen (+) und entfernen (−)
    $leaders = $members->filter(fn ($m) => in_array($m->role, ['leader', 'deputy'], true));
    $others = $members->reject(fn ($m) => in_array($m->role, ['leader', 'deputy'], true));
    $roleForm = fn ($m, string $role, string $icon, string $tip) => '<form method="post" action="'.route($r['role'], [$g->id, $m->id]).'">'.csrf_field().method_field('put')
        .'<input type="hidden" name="role" value="'.$role.'"><button class="chip-x" title="'.e($tip).'" aria-label="'.e($tip).'">'.Icon::svg($icon, 13).'</button></form>';
@endphp
<section class="card pf-section">
    <div class="mem-head">
        <h2><span class="pf-ic">{!! Icon::svg('person', 16) !!}</span>Mitglieder <small class="muted">{{ $members->count() }}</small></h2>
        @if ($members->isNotEmpty() && \App\Support\GroupEmails::allowed($edit))
            <x-row-menu :items="[['label' => 'Alle E-Mail-Adressen kopieren', 'url' => route($r['emails'], $g->id)]]" name="Mitglieder" />
        @endif
    </div>
    @if ($edit)
        <form method="post" action="{{ route($r['add'], $g->id) }}" class="add-row">
            @csrf
            <div class="picker" data-person-picker data-url="{{ route('people.lookup') }}">
                <input type="search" placeholder="Person suchen und hinzufügen …" aria-label="Person suchen" autocomplete="off">
                <input type="hidden" name="person_id">
                <ul class="picker-list" hidden></ul>
            </div>
            @if ($full)<select name="role" aria-label="Rolle"><option value="member">Mitglied</option><option value="leader">Leiter</option><option value="deputy">Stellvertreter</option></select>@endif
            <button class="btn btn-dark">{{ $full ? 'Hinzufügen' : 'Aufnahme vorschlagen' }}</button>
        </form>
        @unless ($full)<p class="muted small">Neue Personen schlägst du vor; das Sekretariat bestätigt. Erst dann gehört die Person zur Gruppe und du siehst ihre Daten.</p>@endunless
    @endif
    <div class="mem-split">
        <div class="mem-lead">
            <div class="side-title">{{ $leadTitle }}</div>
            <div class="chips mem-chips">
                @forelse ($leaders as $m)
                    <span class="chip leader has-av">
                        <span class="role-ic" title="{{ $m->role === 'leader' ? 'Leiter' : 'Stellvertreter' }}">{!! Icon::svg($m->role === 'leader' ? 'shield' : 'user', 13) !!}</span>
                        {{ \App\Support\Avatar::forPerson($m->id, $m->first_name.' '.$m->last_name, 22) }}<a href="{{ route('people.show', $m->id) }}">{{ $m->first_name }} {{ $m->last_name }}</a>
                        <small class="muted">{{ $m->role === 'leader' ? 'Leiter' : 'Stellvertreter' }}</small>
                        @if ($edit && ($full || $m->role === 'deputy'))
                            @if ($m->role === 'deputy' && $full){!! $roleForm($m, 'leader', 'arrow-up', 'Zum Leiter machen') !!}@endif
                            {!! $roleForm($m, 'member', 'arrow-down', 'Zum Mitglied machen') !!}
                            <form method="post" action="{{ route($r['remove'], [$g->id, $m->id]) }}">@csrf @method('delete')<button class="chip-x" aria-label="Entfernen" title="Aus der Gruppe entfernen">×</button></form>
                        @endif
                    </span>
                @empty
                    <span class="muted small">Keine Leitung festgelegt.</span>
                @endforelse
            </div>
        </div>
        <div class="mem-rest">
            <div class="side-title">Mitglieder</div>
            <div class="chips mem-chips">
                @forelse ($others as $m)
                    <span class="chip has-av">
                        {{ \App\Support\Avatar::forPerson($m->id, $m->first_name.' '.$m->last_name, 22) }}<a href="{{ route('people.show', $m->id) }}">{{ $m->first_name }} {{ $m->last_name }}</a>
                        @if ($edit)
                            @if ($full){!! $roleForm($m, 'leader', 'arrow-up', 'Zum Leiter machen') !!}@endif
                            <form method="post" action="{{ route($r['role'], [$g->id, $m->id]) }}">@csrf @method('put')<input type="hidden" name="role" value="deputy"><button class="chip-x chip-txt" title="Zum Stellvertreter machen" aria-label="Zum Stellvertreter machen">Stv.</button></form>
                            @if ($hints && in_array($m->id, $hints['remove'], true))
                                <form method="post" action="{{ route($r['remove'], [$g->id, $m->id]) }}">@csrf @method('delete')<button class="chip-x chip-minus" aria-label="Empfehlung: entfernen" title="Leitet derzeit keine Kleingruppe – Empfehlung: aus der Gruppe entfernen.">−</button></form>
                            @else
                                <form method="post" action="{{ route($r['remove'], [$g->id, $m->id]) }}">@csrf @method('delete')<button class="chip-x" aria-label="Entfernen" title="Aus der Gruppe entfernen">×</button></form>
                            @endif
                        @endif
                    </span>
                @empty
                    <span class="muted">Noch keine Mitglieder.</span>
                @endforelse
                @if ($hints && $edit)
                    @foreach ($hints['add'] as $s)
                        <span class="chip chip-suggest has-av" title="Leitet derzeit eine Kleingruppe und sollte hier aufgenommen werden.">
                            {{ \App\Support\Avatar::forPerson($s->id, $s->first_name.' '.$s->last_name, 22) }}<a href="{{ route('people.show', $s->id) }}">{{ $s->first_name }} {{ $s->last_name }}</a>
                            <form method="post" action="{{ route($r['add'], $g->id) }}">@csrf <input type="hidden" name="person_id" value="{{ $s->id }}"><input type="hidden" name="role" value="member"><button class="chip-x chip-plus" aria-label="Empfehlung: aufnehmen" title="Leitet derzeit eine Kleingruppe und sollte hier aufgenommen werden.">+</button></form>
                        </span>
                    @endforeach
                @endif
            </div>
            @if ($pending->count() && $edit)
                <div class="side-title" style="margin-top:12px">Wartet auf Bestätigung durch das Sekretariat</div>
                <div class="chips mem-chips">@foreach ($pending as $q)<span class="chip">{{ $q->first_name }} {{ $q->last_name }}</span>@endforeach</div>
            @endif
        </div>
    </div>
</section>
