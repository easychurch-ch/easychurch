{{-- Hinweis zum Schutz von Personendaten. $accept = mit Bestätigung (erst aktiv, wenn bis zum Ende gelesen), sonst nur zum Nachlesen. --}}
<style>
    .nda{width:min(560px,calc(100vw - 32px));padding:0;border:1px solid var(--line);border-radius:var(--r-lg);background:var(--bg);color:inherit;box-shadow:0 18px 50px rgba(0,0,0,.35)}
    .nda::backdrop{background:rgba(10,14,20,.55)}
    .nda h2{margin:0;padding:18px 22px 10px;font-size:18px}
    .nda-text{max-height:min(200px,45vh);overflow-y:auto;margin:0 22px;padding:12px 14px;border:1px solid var(--line);border-radius:10px;background:var(--soft);font-size:14px;line-height:1.55}
    .nda-text p{margin:0 0 10px}
    .nda-text ul{margin:0 0 10px;padding-left:20px}
    .nda-foot{display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:flex-end;padding:14px 22px 18px}
    .nda-foot .hint{margin:0 auto 0 0}
    .nda-foot button:disabled{opacity:.45;cursor:not-allowed}
</style>
<dialog class="nda" id="nda" aria-labelledby="nda-title">
    <h2 id="nda-title">Hinweis zum Schutz von Personendaten</h2>
    <div class="nda-text" id="nda-text" tabindex="0">
        <p>Mit dem Anzeigen der Kontaktdaten erhalten Sie Zugriff auf geschützte Personendaten. Sie verpflichten sich hiermit:</p>
        <ul>
            <li>die Daten streng vertraulich zu behandeln,</li>
            <li>sie nur für den vorgesehenen Zweck in dieser App zu nutzen,</li>
            <li>sie nicht weiterzugeben, zu kopieren oder für Werbung/Spam zu verwenden,</li>
            <li>die Daten nach Zweckerfüllung zu löschen.</li>
        </ul>
        <p>Bei Missbrauch behalten wir uns rechtliche Schritte sowie die Sperrung des Kontos vor. Es gilt Schweizer Recht.</p>
    </div>
    <div class="nda-foot">
        @if ($accept)
            <span class="hint" id="nda-hint">Bitte bis zum Ende lesen.</span>
            <button class="btn" type="button" data-nda-close>Abbrechen</button>
            <form method="post" action="{{ route('persons.nda') }}">
                @csrf
                <button class="btn btn-primary" type="submit" id="nda-accept" disabled>Akzeptieren &amp; Daten anzeigen</button>
            </form>
        @else
            <button class="btn" type="button" data-nda-close>Schliessen</button>
        @endif
    </div>
</dialog>
<script>
    (function () {
        const dialog = document.getElementById('nda'), text = document.getElementById('nda-text'), accept = document.getElementById('nda-accept');
        const check = () => {
            if (accept && dialog.open && text.scrollTop + text.clientHeight >= text.scrollHeight - 4) {
                accept.disabled = false;
                document.getElementById('nda-hint').textContent = '';
            }
        };
        document.querySelectorAll('[data-nda-open]').forEach(b => b.addEventListener('click', e => { e.preventDefault(); dialog.showModal(); text.scrollTop = 0; check(); }));
        dialog.querySelectorAll('[data-nda-close]').forEach(b => b.addEventListener('click', () => dialog.close()));
        text.addEventListener('scroll', check, { passive: true });
    })();
</script>
