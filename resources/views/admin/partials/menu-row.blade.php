{{-- Zeile im Aufbau des Menüs: $i = Eintrag aus CustomMenu::board(), $nested = dem Punkt darüber untergeordnet --}}
@php use App\Support\Icon; $pinned = $i['key'] === \App\Support\CustomMenu::PINNED; @endphp
<li class="mb-row{{ $nested ? ' nested' : '' }}{{ $pinned ? ' pinned' : '' }}" data-key="{{ $i['key'] }}">
    <input type="hidden" name="layout[]" value="{{ $nested ? '>' : '' }}{{ $i['key'] }}">
    @if ($pinned || $readonly)
        <span class="mb-grip" @if ($pinned) title="Bleibt immer zuoberst" @endif>{!! Icon::svg($pinned ? 'lock' : 'grip', 14) !!}</span>
    @else
        <button type="button" class="mb-grip" data-grip="row" title="Verschieben (ziehen oder Pfeiltasten; links und rechts zum Aus- und Einrücken)" aria-label="{{ $i['label'] }} verschieben">{!! Icon::svg('grip', 16) !!}</button>
    @endif
    {!! Icon::svg($i['icon'], 16) !!}
    <span class="mb-name">{{ $i['label'] }}</span>
    @if (! empty($i['off']))<small class="muted">ausgeschaltet</small>@endif
    @if ($kinds[$i['kind']])<span class="mb-kind">{{ $kinds[$i['kind']] }}</span>@endif
    @if ($i['kind'] === 'custom')<button type="button" class="mb-btn" data-dlg="item-{{ $i['id'] }}" title="Bearbeiten" aria-label="{{ $i['label'] }} bearbeiten">{!! Icon::svg('edit', 15) !!}</button>@endif
    @unless ($pinned || $readonly)<button type="button" class="mb-btn mb-indent" data-indent aria-label="{{ $i['label'] }} ein- oder ausrücken" title="Einrücken: dem Punkt darüber unterordnen">{!! Icon::svg('chev-right', 15) !!}</button>@endunless
</li>
