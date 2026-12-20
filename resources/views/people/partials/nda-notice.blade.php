{{-- Datenschutzhinweis über Personendaten: Warnzeile nach der Bestätigung, vorher die Sperre; dazu der Dialog mit dem Text. Erwartet $locked, $ndaRequired. --}}
@php use App\Support\Icon; @endphp
<style>
    .ps-warn{display:flex;gap:10px;align-items:flex-start;margin:0 0 16px;padding:10px 14px;border:1px solid #d9a441;border-left-width:4px;border-radius:10px;font-size:14px;line-height:1.45}
    .ps-warn .ic{flex:none;margin-top:2px;color:#d9a441}
    .ps-locked{margin-bottom:16px}
</style>
@if ($ndaRequired && ! $locked)
    <div class="ps-warn" role="note"><span class="ic">{!! Icon::svg('shield', 16) !!}</span><span>Daten streng vertraulich behandeln. <a href="#nda" data-nda-open>Weitere Infos</a></span></div>
@endif
@if ($locked)
    <section class="card pad ps-locked">
        <h2>Zuerst bestätigen <x-help topic="nda" /></h2>
        @if (\App\Support\Impersonation::active())
            <p>Dieser Benutzer hat den Hinweis zum Schutz von Personendaten noch nicht bestätigt. Das kann nur er selbst; bestätige ihn in deinem eigenen Konto, um die Personen beim Support zu sehen.</p>
            <button class="btn" type="button" data-nda-open>Hinweis ansehen</button>
        @else
            <p>Die Personen enthalten geschützte Daten. Bitte lies den Hinweis bis zum Ende und bestätige ihn einmal.</p>
            <button class="btn btn-primary" type="button" data-nda-open>Hinweis zum Datenschutz lesen</button>
        @endif
    </section>
@endif
@if ($ndaRequired)
    @include('people.partials.nda-dialog', ['accept' => $locked && ! \App\Support\Impersonation::active()])
@endif
