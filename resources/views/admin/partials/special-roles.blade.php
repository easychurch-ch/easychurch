@php /** @var iterable $roles @var array $rights @var bool $isAdmin */ @endphp
<div class="rc-bar">
    <p class="muted">Spezialrollen vergeben zusätzliche Rechte an einzelne Benutzer oder an Plattform-Gruppen (Synology) – über die Standardrollen hinaus. Sie sind optional.</p>
    <button type="button" class="btn btn-primary" id="role-new" aria-haspopup="dialog">+ {{ __('admin.roles.new') }}</button>
</div>
<div class="rc-grid">
    @forelse ($roles as $r)
        <section class="card rc" id="role-{{ $r->id }}">
            <div class="rc-head">
                <h2>{{ $r->name }}</h2>
                <span class="tag">{{ $r->members }} Benutzer</span>
            </div>
            @if ($r->description)<p class="muted small rc-text">{{ $r->description }}</p>@endif
            @if ($r->groups)<p class="small rc-text">Plattform-Gruppen: @foreach ($r->groups as $pg)<span class="tag">{{ $pg }}</span> @endforeach</p>@endif
            @include('admin.partials.role-form', ['role' => $r])
            <div class="rc-foot">
                <button class="btn btn-dark" type="submit" form="role-form-{{ $r->id }}">{{ __('admin.roles.save') }}</button>
                @unless ($r->system)
                    <form method="post" action="{{ route('admin.roles.destroy', $r->id) }}" data-confirm="Rolle «{{ $r->name }}» löschen?" onsubmit="return confirm(this.dataset.confirm)">
                        @csrf @method('delete')
                        <button class="btn-link rc-del" type="submit">{{ __('admin.roles.delete') }}</button>
                    </form>
                @endunless
            </div>
        </section>
    @empty
        <p class="muted">Noch keine Spezialrolle angelegt.</p>
    @endforelse
</div>

<dialog class="news-modal ev-modal" id="role-dlg" aria-labelledby="role-dlg-title"{{ old('_role') === 'new' ? ' data-open' : '' }}>
    <div class="news-modal-head">
        <h3 id="role-dlg-title">{{ __('admin.roles.new') }}</h3>
        <button type="button" class="btn" id="role-dlg-close">Schliessen</button>
    </div>
    @if (old('_role') === 'new' && $errors->any())
        <div class="alert alert-danger" role="alert" style="margin-bottom:16px">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif
    @include('admin.partials.role-form', ['role' => null])
</dialog>
<script>
    (() => {
        const dlg = document.getElementById('role-dlg');
        document.getElementById('role-new').addEventListener('click', () => dlg.showModal());
        document.getElementById('role-dlg-close').addEventListener('click', () => dlg.close());
        if (dlg.hasAttribute('data-open')) dlg.showModal();   // Eingabefehler: Fenster mit den Angaben wieder zeigen
    })();
</script>
