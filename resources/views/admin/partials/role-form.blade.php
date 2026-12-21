@php
    /** @var object|null $role @var array $rights Rechte nach Thema @var bool $isAdmin */
    // Nach einem Eingabefehler die Angaben im betroffenen Formular wiederherstellen
    $key = $role?->id ?? 'new';
    $failed = old('_role') === $key;
    $val = fn (string $f, string $current) => $failed ? (string) old($f) : $current;
    $checked = $failed ? array_filter((array) old('permissions', []), 'is_string') : ($role->keys ?? []);
@endphp
<form method="post" action="{{ $role ? route('admin.roles.update', $role->id) : route('admin.roles.store') }}" id="role-form-{{ $key }}">
    @csrf
    @if ($role) @method('put') @endif
    <input type="hidden" name="_role" value="{{ $key }}">
    @if ($role)
        <details class="rx" @if ($failed) open @endif>
            <summary><span class="rx-title">Name und Angaben</span></summary>
            <div class="rx-fields">
    @endif
    <label class="field">{{ __('admin.roles.name') }}
        <input type="text" name="name" value="{{ $val('name', $role->name ?? '') }}" required minlength="2" maxlength="60">
    </label>
    <label class="field">Beschreibung
        <input type="text" name="description" value="{{ $val('description', $role->description ?? '') }}" maxlength="300">
    </label>
    <label class="field">Plattform-Gruppen (kommagetrennt), die diese Rolle automatisch erhalten
        <input type="text" name="platform_groups" value="{{ $val('platform_groups', implode(', ', $role->groups ?? [])) }}" placeholder="z. B. gt-sekretariat">
    </label>
    @if ($role)
            </div>
        </details>
    @endif
    @include('admin.partials.rights-picker', [
        'themes' => $rights, 'name' => 'permissions[]', 'checked' => $checked, 'title' => __('admin.roles.permissions'), 'word' => 'zugewiesen',
        'empty' => 'Noch keine Rechte zugewiesen. Mit «Alle einblenden» kannst du welche auswählen.', 'lockSensitive' => ! $isAdmin, 'all' => ! $role,
    ])
    @unless ($role)
        <div class="actions"><button class="btn btn-primary" type="submit">{{ __('admin.roles.save') }}</button></div>
    @endunless
</form>
