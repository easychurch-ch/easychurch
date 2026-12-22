@extends('layouts.app')

@section('title', 'Termingruppen')

@section('content')
    <h1>Termingruppen</h1>
    <p class="muted" style="margin-bottom:16px">Gruppen färben Termine im Kalender und steuern den Filter. Der Dienstplan wird unter Dienstplan → Einteilen pro Gruppe eingeschaltet. Die Grundfarbe bleibt, wie sie gewählt oder migriert wurde; angezeigt werden die daraus berechneten, gut lesbaren Töne für das helle und das dunkle Design.</p>
    @if ($errors->any())<div class="flash flash-err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <div class="admin-grid">
        <section class="card table-wrap">
            <table class="table compact">
                <thead><tr><th>Gruppe</th><th>Termine</th><th>Publizieren</th><th></th></tr></thead>
                <tbody>
                @foreach ($groups as $g)
                    <tr>
                        <td colspan="4">
                            <form method="post" action="{{ route('admin.event-groups.save') }}" class="inline" style="width:100%">
                                @csrf<input type="hidden" name="id" value="{{ $g->id }}">
                                @include('admin.partials.color-tones', ['color' => $g->color, 'name' => $g->name])
                                <input name="name" value="{{ $g->name }}" required style="flex:1;min-width:140px" aria-label="Name">
                                <input type="number" name="sort_order" value="{{ $g->sort_order }}" style="width:70px" aria-label="Reihenfolge">
                                <label class="check-inline" title="Vorbelegung des Hakens „Auf der Webseite publizieren“ beim Erfassen eines Termins"><input type="checkbox" name="publish_default" value="1" @checked($g->publish_default)> publizieren</label>
                                <label class="check-inline" title="Bei Terminen dieser Gruppe sind Dienste standardmässig vorgesehen (am Termin übersteuerbar)"><input type="checkbox" name="has_rota" value="1" @checked($g->has_rota)> Dienste</label>
                                <span class="muted small">{{ $g->n }} Termine</span>
                                <button class="btn btn-light btn-xs">Speichern</button>
                            </form>
                            <form method="post" action="{{ route('admin.event-groups.destroy', $g->id) }}" class="inline">@csrf @method('delete')<button class="btn-link" data-confirm="Gruppe «{{ $g->name }}» löschen? Termine bleiben ohne Gruppe.">Löschen</button></form>
                        </td>
                    </tr>
                @endforeach
                @if ($groups->isEmpty())<tr><td colspan="4" class="empty">Noch keine Termingruppen.</td></tr>@endif
                </tbody>
            </table>
        </section>
        <section class="card pad">
            <h2 class="h2">Neue Termingruppe</h2>
            <form method="post" action="{{ route('admin.event-groups.save') }}">
                @csrf
                <div class="form-grid">
                    <div class="form-row"><label>Name *</label><input name="name" required></div>
                    <div class="form-row"><label>Farbe</label>@include('admin.partials.color-tones', ['color' => '#3281be', 'name' => 'Beispiel'])</div>
                </div>
                <label class="check-inline"><input type="checkbox" name="publish_default" value="1"> Termine dieser Gruppe standardmässig auf der Webseite publizieren <small class="muted">(am einzelnen Termin übersteuerbar)</small></label>
                <label class="check-inline"><input type="checkbox" name="has_rota" value="1"> Termine dieser Gruppe brauchen standardmässig Dienste <small class="muted">(erscheinen in der Planungsansicht; am einzelnen Termin übersteuerbar)</small></label>
                <div class="form-actions start"><button class="btn btn-dark">Anlegen</button></div>
            </form>
        </section>
    </div>

    <script>
        // Vorschau der berechneten Farben schon beim Wählen, vor dem Speichern
        document.querySelectorAll('[data-tones]').forEach((box) => {
            const input = box.querySelector('input[type=color]'), name = box.closest('form').querySelector('[name=name]');
            let timer, latest = 0;
            input.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(async () => {
                    const run = ++latest;
                    try {
                        const r = await fetch(@json(route('admin.event-groups.tones')) + '?color=' + encodeURIComponent(input.value), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                        if (!r.ok || run !== latest) return;
                        const tones = await r.json();
                        box.querySelectorAll('[data-tone]').forEach((el) => { el.style.setProperty('--c', tones[el.dataset.tone]); el.title = tones[el.dataset.tone]; });
                    } catch (e) { /* ohne Vorschau weiter, gespeichert wird die Grundfarbe */ }
                }, 120);
            });
            name.addEventListener('input', () => box.querySelectorAll('.ev-badge').forEach((el) => { el.textContent = name.value || 'Beispiel'; }));
        });
    </script>
@endsection
