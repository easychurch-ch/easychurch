@php $p = $role?->id ?? 'new'; @endphp
<form method="post" action="{{ $role ? route('admin.roles.update', $role->id) : route('admin.roles.store') }}">
    @csrf
    @if ($role) @method('put') @endif
    <label class="field">{{ __('admin.roles.name') }}
        <input type="text" name="name" value="{{ $role->name ?? '' }}" required minlength="2" maxlength="60">
    </label>
    <label class="field">Beschreibung
        <input type="text" name="description" value="{{ $role->description ?? '' }}" maxlength="300">
    </label>
    <label class="field">Plattform-Gruppen (kommagetrennt), die diese Rolle automatisch erhalten
        <input type="text" name="platform_groups" value="{{ implode(', ', $role->groups ?? []) }}" placeholder="z. B. gt-sekretariat">
    </label>
    <div class="field" style="margin-bottom:6px">{{ __('admin.roles.permissions') }}</div>
    @foreach ($defs as $module => $items)
        <div style="margin-bottom:8px">
            <span class="pill">{{ $module }}</span>
            @foreach ($items as $d)
                @php $locked = ($d['sensitive'] ?? false) && ! $isAdmin; @endphp
                <label class="check" style="font-weight:400;margin:4px 0">
                    <input type="checkbox" name="permissions[]" value="{{ $d['key'] }}" @checked(in_array($d['key'], $role->keys ?? [], true)) @disabled($locked)>
                    <span>{{ $d['label'] }} <code class="small muted">{{ $d['key'] }}</code>
                        @if ($d['sensitive'] ?? false)<span class="small" style="color:var(--danger)">sensibel</span>@endif
                    </span>
                </label>
                @if ($locked && in_array($d['key'], $role->keys ?? [], true))
                    {{-- Bestehendes sensibles Recht behalten, auch wenn der Bearbeiter es nicht vergeben darf --}}
                    <input type="hidden" name="permissions[]" value="{{ $d['key'] }}">
                @endif
            @endforeach
        </div>
    @endforeach
    <div class="actions"><button class="btn btn-primary" type="submit">{{ __('admin.roles.save') }}</button></div>
</form>
