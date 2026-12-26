{{-- Eine geplante Aufgabe. $t: Zeile aus ScheduledTasks::all(), dazu $lights, $time, $trigger, $edit aus der Seite --}}
<section class="card pad task sec-{{ $lights[$t['light']][0] }}">
    <div class="sec-head"><h3>{{ $t['title'] }}@if ($t['plugin'])<small>{{ $t['plugin'] }}</small>@endif</h3><span class="sec-state"><span class="sec-mark" aria-hidden="true"></span>{{ $lights[$t['light']][1] }}</span></div>
    @if ($t['text'])<p class="small">{{ $t['text'] }}</p>@endif
    <dl class="facts small">
        <dt>Zeitplan</dt><dd>{{ $t['rhythm'] }}</dd>
        <dt>Zuletzt</dt><dd>{{ $t['started'] ? $time($t['started']).($t['source'] === 'manual' ? ' (von Hand)' : '') : '–' }}</dd>
        @if (in_array($t['state'], ['failed', 'aborted'], true))<dt>Zuletzt gelungen</dt><dd>{{ $time($t['last_ok']) ?? 'noch nie' }}</dd>@endif
        <dt>Nächstes Mal</dt><dd>{{ in_array($trigger['state'], ['never', 'lost'], true) ? 'sobald der Anstoss kommt' : $time($t['next']) }}</dd>
        @if ($edit && $t['message'])<dt>Meldung</dt><dd>{{ $t['message'] }}</dd>@endif
    </dl>
    @if ($edit && ! $t['on_time_only'])
        <form method="post" action="{{ route('admin.schedule.run', $t['key']) }}" data-busy>
            @csrf
            <button class="btn" type="submit" @disabled($t['state'] === 'running')>Jetzt ausführen</button>
            <span class="busy" role="status"><span class="spinner"></span> läuft …</span>
        </form>
    @endif
</section>
