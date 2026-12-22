@extends('layouts.app')
@php
    use App\Support\Icon;
    $myNames = $myNames ?? [];
    $titles = ['public' => 'Öffentlicher Dienstplan', 'edit' => 'Einteilen', 'mine' => 'Meine Dienste', 'overview' => 'Planungsübersicht'];
    $subs = ['public' => 'Wer hat wann Dienst? Die kommenden Anlässe', 'edit' => 'Termine mit Diensten – Personen per Drag & Drop zuteilen', 'mine' => 'Deine nächsten Einsätze', 'overview' => 'Alle Termine und Personen auf einen Blick'];
@endphp

@section('title', 'Dienstplan')

@section('content')
    <div class="page-head">
        <h1>{{ $titles[$view] }} <small>{{ $subs[$view] }}</small></h1>
        <div class="page-actions">@auth<a class="btn btn-light" href="{{ route('rota.list') }}">{!! Icon::svg('list', 15) !!}Liste</a>@endauth
            @can('rota.write')<a class="btn btn-light" href="{{ route('rota.duties') }}">{!! Icon::svg('settings', 15) !!}Dienste</a>@endcan
            @if ($view === 'public' && $events)<button type="button" class="btn btn-light" data-duty-all aria-expanded="false">{!! Icon::svg('chev-down', 15) !!}<span>Alle aufklappen</span></button>@endif
            <button type="button" class="btn btn-light" onclick="window.print()">{!! Icon::svg('printer', 15) !!}Drucken</button></div>
    </div>

    @if ($view === 'mine')
        <section class="card table-wrap">
            <table class="table rota">
                <thead><tr><th>Datum</th><th>Anlass</th><th>Dienst</th><th><span class="sr-only">Ersatz suchen</span></th></tr></thead>
                <tbody>
                @foreach ($mine as $r)
                    <tr><td class="nowrap"><b>{{ date_short($r->starts_at) }}</b></td><td>{{ dt($r->starts_at)->format('H:i') }} · {{ $r->title }}</td><td>{{ $r->duty }}</td>
                        <td class="nowrap" style="text-align:right">
                            @if (isset($swapBySlot[$r->id]))<a class="tag tag-open" href="{{ route('rota.swaps') }}">Ersatz gesucht</a>
                            @elseif ($ownPerson && $r->person_id === $ownPerson && dt($r->starts_at)->isFuture())<a class="btn btn-light btn-sm" href="{{ route('rota.swaps.create', $r->id) }}">Ersatz suchen</a>@endif
                        </td></tr>
                @endforeach
                @if ($mine->isEmpty())
                    <tr><td colspan="4" class="empty">Keine Dienste eingeteilt{{ $myNames ? ' für «'.implode('» / «', $myNames).'»' : '' }}.</td></tr>
                @endif
                </tbody>
            </table>
        </section>
        @if (! empty($ownPerson))
            <section class="card pad" style="margin-top:16px" data-ical="{{ route('rota.ical.link', $ownPerson) }}">
                <h3 style="margin-top:0">Einsätze im eigenen Kalender <x-help topic="rota-ical-own" /></h3>
                <p class="muted small">Mit deinem persönlichen Link siehst du deine Dienste automatisch in Kalender-Apps (iPhone, Android, Outlook). Der Link ist geheim.</p>
                <div class="inline" style="gap:8px"><input class="ical-url" readonly hidden aria-label="Link" style="flex:1"><button type="button" class="btn btn-light" data-ical-show>Link anzeigen und kopieren</button><button type="button" class="btn-link" data-ical-renew hidden>Erneuern</button></div>
            </section>
            <script>
                (() => {
                    const li = document.querySelector('[data-ical]'); if (!li) return;
                    const csrf = document.querySelector('input[name=_token]')?.value, input = li.querySelector('.ical-url'), show = li.querySelector('[data-ical-show]'), renew = li.querySelector('[data-ical-renew]');
                    const get = async (r) => { const res = await fetch(li.dataset.ical + (r ? '?renew=1' : ''), { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } }); return res.ok ? (await res.json()).url : null; };
                    const copy = async (u) => { input.value = u; input.hidden = false; input.select(); try { await navigator.clipboard.writeText(u); show.textContent = 'Kopiert ✓'; } catch (e) {} renew.hidden = false; };
                    show.addEventListener('click', async () => { const u = input.value || await get(false); if (u) copy(u); });
                    renew.addEventListener('click', async () => { if (confirm('Link erneuern? Der bisherige funktioniert dann nicht mehr.')) { const u = await get(true); if (u) copy(u); } });
                })();
            </script>
        @endif
    @elseif ($view === 'overview')
        @include('rota.overview')
    @elseif ($view === 'edit')
        @include('rota.plan')
    @else
        @include('rota.public')
    @endif
@endsection
