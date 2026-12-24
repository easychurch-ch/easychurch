{{-- Ergebnisse der Sicherheitsprüfung, dringendste zuerst. $findings: list<Finding> --}}
<ul class="sec-list">
    @foreach ($findings as $f)
        <li class="sec-item sec-{{ $f['status'] }}">
            <span class="sec-mark" aria-hidden="true"></span>
            <div>
                <div class="sec-head"><b>{{ $f['label'] }}</b> <span class="sec-state">{{ \App\Support\Security\Finding::STATUS[$f['status']] }}</span></div>
                <div class="small">{{ $f['info'] }}</div>
                @if ($f['help'] !== '')<div class="hint">{{ $f['help'] }}</div>@endif
            </div>
        </li>
    @endforeach
</ul>
