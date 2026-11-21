@extends('layouts.app')
@php use App\Support\Icon; @endphp

@section('title', 'iCal-Links')

@section('content')
    <div class="page-head">
        <div>
            <h1>iCal-Links <small>Dienstplan</small></h1>
            <p class="muted">Mit dem persönlichen Link können Mitarbeitende ihre Einsätze in Kalender-Apps abonnieren (iPhone, Android, Outlook …). Der Link ist geheim – wer ihn kennt, sieht die Einsätze. «Erneuern» macht den alten Link ungültig.</p>
        </div>
    </div>
    <p class="muted small">{{ $total }} Personen mit Diensten · Link zeigen erzeugt ihn beim ersten Mal.</p>

    @foreach ($groups as $letter => $people)
        <details class="card pad ical-group" @if ($loop->first) open @endif>
            <summary><b>{{ $letter }}</b> <small class="muted">{{ $people->count() }}</small></summary>
            <ul class="ical-list">
                @foreach ($people as $p)
                    <li data-ical="{{ route('rota.ical.link', $p->id) }}">
                        <span class="ical-name">{{ $p->first_name }} {{ $p->last_name }}</span>
                        <input class="ical-url" readonly hidden aria-label="Link" value="{{ $p->token ? $feed($p->token) : '' }}">
                        <button type="button" class="btn btn-light btn-xs" data-ical-show>{{ $p->token ? 'Link kopieren' : 'Link erzeugen' }}</button>
                        <button type="button" class="btn-link" data-ical-renew @if (! $p->token) hidden @endif>Erneuern</button>
                    </li>
                @endforeach
            </ul>
        </details>
    @endforeach

    <script>
        (() => {
            const csrf = document.querySelector('input[name=_token]')?.value || document.querySelector('meta[name=csrf-token]')?.content;
            document.querySelectorAll('[data-ical]').forEach((li) => {
                const input = li.querySelector('.ical-url'), show = li.querySelector('[data-ical-show]'), renew = li.querySelector('[data-ical-renew]');
                async function get(r) {
                    const res = await fetch(li.dataset.ical + (r ? '?renew=1' : ''), { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf } });
                    if (!res.ok) { alert('Das hat nicht geklappt.'); return null; }
                    return (await res.json()).url;
                }
                async function copy(url) {
                    input.value = url; input.hidden = false; input.select();
                    try { await navigator.clipboard.writeText(url); show.textContent = 'Kopiert ✓'; } catch (e) { show.textContent = 'Markiert – Strg+C'; }
                    renew.hidden = false;
                }
                show.addEventListener('click', async () => { const u = input.value || await get(false); if (u) copy(u); });
                renew.addEventListener('click', async () => { if (!confirm('Link erneuern? Der bisherige Link funktioniert dann nicht mehr.')) return; const u = await get(true); if (u) copy(u); });
            });
        })();
    </script>
@endsection
