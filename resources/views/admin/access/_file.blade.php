{{-- Zuordnung «Team → Schliessgruppe» hinterlegen: auf der Seite Schliessgruppen und bei der Migration --}}
@php $file = \App\Modules\Access\AccessGroups::file(); @endphp
<section class="card pad" id="access-file" aria-labelledby="access-file-title">
    <h2 id="access-file-title">Zuordnung hinterlegen: Team → Schliessgruppe</h2>
    @if ($r = session('accessFile'))
        <div class="alert alert-success" role="status">Zuordnung gespeichert.
            Schliessgruppen neu angelegt: {{ $r['created'] }}. Berechtigungen neu: {{ $r['linked'] }}, schon vorhanden: {{ $r['known'] }}, warten auf ihre Gruppe: {{ $r['open'] }}.</div>
    @endif
    @error('file')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
    <p class="muted">Einmal hochladen genügt. Die Schliessgruppen entstehen sofort. Gibt es ein Team noch nicht, wird es nach der nächsten Migration aus kOOL berechtigt, sobald sein Name passt. Was du später von Hand änderst, bleibt.</p>
    @if ($file)<p><span class="status ok">Hinterlegt</span> {{ $file['name'] }}, {{ $file['rows'] }} {{ $file['rows'] === 1 ? 'Zuordnung' : 'Zuordnungen' }}, {{ dt($file['at'])->format('d.m.Y H:i') }}</p>@endif
    <form class="mt" method="post" action="{{ route('admin.access-groups.file') }}" enctype="multipart/form-data">
        @csrf
        <label class="field">CSV-Datei mit «Team;Schliessgruppe» oder PowerShell-Datei mit <code>$teams["Team"] = "Schliessgruppe"</code>
            <input type="file" name="file" accept=".csv,.txt,.ps1,text/csv,text/plain" required style="display:block;margin-top:6px">
        </label>
        <div class="actions"><button class="btn btn-primary" type="submit">{{ $file ? 'Neue Zuordnung hinterlegen' : 'Zuordnung hinterlegen' }}</button>
            <a class="btn" href="{{ route('admin.access-groups.example') }}">Beispieldatei</a></div>
    </form>
</section>
