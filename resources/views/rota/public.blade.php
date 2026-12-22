@php
    use App\Support\Icon;
    $days = fn ($d) => (int) today()->diffInDays(dt($d)->startOfDay());
    $when = fn ($d) => match ($days($d)) { 0 => 'heute', 1 => 'morgen', default => 'in '.$days($d).' Tagen' };
@endphp
<div class="duty-cards">
    @foreach ($events as $ev)
        @php $start = dt($ev->starts_at); $isNext = $ev->id === $nextId; @endphp
        <details class="card duty-card{{ $isNext ? ' is-next' : '' }}" @if ($isNext) open @endif>
            <summary>
                <span class="duty-date" aria-hidden="true"><b>{{ $start->format('d') }}</b><small>{{ EC_WEEKDAYS_SHORT[$start->dayOfWeek] }} · {{ mb_substr(EC_MONTHS[$start->month], 0, 3) }}</small></span>
                <span class="duty-what">
                    @if ($isNext)<span class="duty-next">Als Nächstes · {{ $when($start) }}</span>@endif
                    <strong>{{ $ev->title }}</strong>
                    <span class="muted">{{ date_short($start) }} · {{ $ev->all_day ? 'ganztägig' : $start->format('H:i').' Uhr' }}</span>
                </span>
                <span class="duty-chev">{!! Icon::svg('chev-down', 20) !!}</span>
            </summary>
            <dl class="duty-crew">
                @foreach ($duties as $d)
                    @continue (! in_array($d->id, $ev->dutyIds, true))
                    <div><dt>{{ $d->name }}</dt><dd>{{ implode(', ', array_column($ev->slots[$d->id] ?? [], 'name')) ?: '–' }}</dd></div>
                @endforeach
            </dl>
        </details>
    @endforeach
    @if (! $events)<div class="card pad empty">Im Moment sind keine kommenden Anlässe mit Diensten geplant.</div>@endif
</div>
<script>
    (() => {
        const btn = document.querySelector('[data-duty-all]'), cards = [...document.querySelectorAll('.duty-card')]; if (!btn) return;
        const sync = () => { const all = cards.every((c) => c.open); btn.setAttribute('aria-expanded', all); btn.querySelector('span').textContent = all ? 'Alle zuklappen' : 'Alle aufklappen'; };
        btn.addEventListener('click', () => { const open = !cards.every((c) => c.open); cards.forEach((c) => { c.open = open; }); });
        cards.forEach((c) => c.addEventListener('toggle', sync));
        sync();
    })();
</script>
