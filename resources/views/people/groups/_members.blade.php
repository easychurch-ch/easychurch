{{-- Mitglieder einer Gruppe oder Kleingruppe: links Leitung, rechts Mitglieder. Erwartet $g, $members, $edit und $r (Routennamen: add, role, remove). --}}
@php
    use App\Support\Icon;
    $leaders = $members->filter(fn ($m) => in_array($m->role, ['leader', 'deputy'], true));
    $others = $members->reject(fn ($m) => in_array($m->role, ['leader', 'deputy'], true));
    $roleForm = fn ($m, string $role, string $icon, string $tip) => '<form method="post" action="'.route($r['role'], [$g->id, $m->id]).'">'.csrf_field().method_field('put')
        .'<input type="hidden" name="role" value="'.$role.'"><button class="chip-x" title="'.e($tip).'" aria-label="'.e($tip).'">'.Icon::svg($icon, 13).'</button></form>';
@endphp
<section class="card pf-section">
    <h2><span class="pf-ic">{!! Icon::svg('person', 16) !!}</span>Mitglieder <small class="muted">{{ $members->count() }}</small></h2>
    @if ($edit)
        <form method="post" action="{{ route($r['add'], $g->id) }}" class="add-row">
            @csrf
            <div class="picker" data-person-picker data-url="{{ route('people.lookup') }}">
                <input type="search" placeholder="Person suchen und hinzufügen …" aria-label="Person suchen" autocomplete="off">
                <input type="hidden" name="person_id">
                <ul class="picker-list" hidden></ul>
            </div>
            <select name="role" aria-label="Rolle"><option value="member">Mitglied</option><option value="leader">Leiter</option><option value="deputy">Stellvertreter</option></select>
            <button class="btn btn-dark">Hinzufügen</button>
        </form>
    @endif
    <div class="mem-split">
        <div class="mem-lead">
            <div class="side-title">Leitung</div>
            <div class="chips mem-chips">
                @forelse ($leaders as $m)
                    <span class="chip leader">
                        <span class="role-ic" title="{{ $m->role === 'leader' ? 'Leiter' : 'Stellvertreter' }}">{!! Icon::svg($m->role === 'leader' ? 'shield' : 'user', 13) !!}</span>
                        <a href="{{ route('people.show', $m->id) }}">{{ $m->first_name }} {{ $m->last_name }}</a>
                        <small class="muted">{{ $m->role === 'leader' ? 'Leiter' : 'Stellvertreter' }}</small>
                        @if ($edit)
                            @if ($m->role === 'deputy'){!! $roleForm($m, 'leader', 'arrow-up', 'Zum Leiter machen') !!}@endif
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
                    <span class="chip">
                        <a href="{{ route('people.show', $m->id) }}">{{ $m->first_name }} {{ $m->last_name }}</a>
                        @if ($edit)
                            {!! $roleForm($m, 'leader', 'arrow-up', 'Zum Leiter machen') !!}
                            <form method="post" action="{{ route($r['role'], [$g->id, $m->id]) }}">@csrf @method('put')<input type="hidden" name="role" value="deputy"><button class="chip-x chip-txt" title="Zum Stellvertreter machen" aria-label="Zum Stellvertreter machen">Stv.</button></form>
                            <form method="post" action="{{ route($r['remove'], [$g->id, $m->id]) }}">@csrf @method('delete')<button class="chip-x" aria-label="Entfernen" title="Aus der Gruppe entfernen">×</button></form>
                        @endif
                    </span>
                @empty
                    <span class="muted">Noch keine Mitglieder.</span>
                @endforelse
            </div>
        </div>
    </div>
</section>
