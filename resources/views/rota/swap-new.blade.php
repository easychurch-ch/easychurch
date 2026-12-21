@extends('layouts.app')
@php
    use App\Support\Icon;
    $ask = $people['ask'];
    $none = $people['noAccount'];
@endphp

@section('title', 'Ersatz suchen')

@section('content')
    <div class="page-head"><h1>Ersatz suchen <small>{{ $slot->duty }}, {{ date_short($slot->starts_at) }}</small></h1></div>
    @if ($errors->any())<div class="flash flash-err" role="alert">{{ $errors->first() }}</div>@endif

    <form method="post" action="{{ route('rota.swaps.store', $slot->id) }}" class="card swap-card swap-new">
        @csrf
        <div class="swap-date"><b>{{ date_long($slot->starts_at) }}</b> <span class="muted">{{ dt($slot->starts_at)->format('H:i') }} · {{ $slot->title }}</span></div>
        @if (! $ask)
            <p class="swap-what">Im Moment ist niemand aus dem Team verfügbar. Bitte melde dich bei der Person, die den Dienstplan macht.</p>
            <div class="swap-actions"><a class="btn btn-light" href="{{ route('rota.index', ['view' => 'mine']) }}">Zurück</a></div>
        @else
            <p class="swap-what">Dein Team bekommt eine kurze Mail. Wer zuerst übernimmt, steht automatisch im Plan. Bis dahin bleibst du eingeteilt.</p>
            <details class="swap-people"><summary>{{ count($ask) === 1 ? '1 Person wird angefragt' : count($ask).' Personen werden angefragt' }}</summary>
                <p class="small">{{ implode(', ', $ask) }}</p>
                @if ($none)<p class="muted small">Ohne Konto, darum nicht angefragt: {{ implode(', ', $none) }}</p>@endif
            </details>
            <label class="field">Hinweis ans Team <small class="muted">(freiwillig)</small>
                <textarea name="note" rows="2" maxlength="300" placeholder="Zum Beispiel: Ich muss an diesem Sonntag arbeiten.">{{ old('note') }}</textarea>
            </label>
            @if ($swapDates->isNotEmpty())
                <label class="chk"><input type="checkbox" name="swap" value="1" checked data-swap-on> <span>Ich tausche auch ab und übernehme dafür einen anderen Dienst</span></label>
                <fieldset class="swap-dates" data-swap-dates>
                    <legend>An diesen Terminen könnte ich einspringen <button type="button" class="btn-link" data-swap-none>Alle abwählen</button></legend>
                    <div class="swap-dates-list">
                        @foreach ($swapDates as $d)
                            <label class="chk"><input type="checkbox" name="events[]" value="{{ $d->event_id }}" checked> <span>{{ date_short($d->starts_at) }}, {{ dt($d->starts_at)->format('H:i') }} <small class="muted">{{ $d->title }}</small></span></label>
                        @endforeach
                    </div>
                    <p class="muted small" style="margin:8px 0 0">Bitte nimm die Termine weg, an denen du nicht kannst. Ein Tausch gilt sofort, ohne Rückfrage.</p>
                </fieldset>
            @endif
            <div class="swap-actions"><button class="btn btn-dark">{!! Icon::svg('mail', 15) !!}Team anfragen</button><a class="btn btn-light" href="{{ route('rota.index', ['view' => 'mine']) }}">Abbrechen</a></div>
        @endif
    </form>
    <script>
        (() => {
            const on = document.querySelector('[data-swap-on]'); if (!on) return;
            const box = document.querySelector('[data-swap-dates]'), none = box.querySelector('[data-swap-none]'), boxes = [...box.querySelectorAll('input')];
            const sync = () => { box.hidden = !on.checked; none.textContent = boxes.some((b) => b.checked) ? 'Alle abwählen' : 'Alle wählen'; };
            none.addEventListener('click', () => { const v = !boxes.some((b) => b.checked); boxes.forEach((b) => (b.checked = v)); sync(); });
            on.addEventListener('change', sync); boxes.forEach((b) => b.addEventListener('change', sync)); sync();
        })();
    </script>
@endsection
