{{-- Box «Mitarbeiter» über dem Gruppenfilter: Mitarbeiter und Leitung der Teams, Kleingruppenleiter. Gilt zusätzlich zur Gruppenauswahl. Erwartet $picks und $staffCounts. --}}
<div class="gbar gbar-staff">
    <div class="side-title">Mitarbeiter</div>
    <div class="gbar-sub">Teams<x-help topic="people-staff" /></div>
    <ul class="gtree gtree-root">
        @foreach (\App\Modules\People\StaffRoles::OPTIONS as $key => $label)
            @php $on = in_array($key, $picks->staff, true); @endphp
            <li>
                <div class="g-row g-leaf{{ $on ? ' on' : '' }}">
                    <a class="g-pick g-go" href="{{ $picks->toggleStaff($key) }}" @if ($on) aria-current="true" @endif aria-label="{{ $on ? 'Aus dem Filter nehmen: ' : 'Filtern: ' }}{{ $label }}" title="{{ $on ? 'Aus dem Filter nehmen' : 'Nur diese Personen anzeigen' }}"><span class="g-box">@if ($on){!! \App\Support\Icon::svg('check', 12) !!}@endif</span></a>
                    <span class="g-name">{{ $label }}</span>
                    <small class="g-count" title="{{ $staffCounts[$key] === 1 ? 'Person' : 'Personen' }}">{{ $staffCounts[$key] }}</small>
                </div>
            </li>
        @endforeach
    </ul>
</div>
