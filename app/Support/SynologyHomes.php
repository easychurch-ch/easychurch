<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Sleep;
use RuntimeException;

/**
 * Persönliche Ordner der Synology-Benutzer («homes») über die File Station von DSM auswerten: Gibt es den Ordner, wann
 * wurde er erstellt, und wann zuletzt darin etwas geändert? Nur Zeitpunkte verlassen diese Klasse, keine Dateinamen.
 */
final class SynologyHomes
{
    private const ROOT = '/homes';

    private const PAGE = 1000;

    /** Fehlercode der File Station: Datei oder Ordner gibt es nicht */
    private const NOT_FOUND = 408;

    /** @param Closure(string, string, int, array, ?callable): array $call Aufruf der DSM-Web-API mit der offenen Sitzung */
    public function __construct(private Closure $call) {}

    /**
     * Ordner der Benutzer. false = es gibt sicher keinen; fehlt der Benutzer im Ergebnis, ist es unklar (z. B. keine Berechtigung).
     *
     * @param  list<string>  $names
     * @return array<string, false|array{path: string, created: ?int, modified: ?int}> Schlüssel = Benutzername klein
     */
    public function folders(array $names): array
    {
        $explain = fn (int $code) => match ($code) {
            105, 407 => 'Das DSM-Konto darf den Ordner «homes» nicht lesen. Es braucht die Berechtigung für die File Station und den gemeinsamen Ordner «homes».',
            self::NOT_FOUND => 'Den gemeinsamen Ordner «homes» gibt es nicht. Ist auf der Synology der Benutzer-Home-Dienst eingeschaltet?',
            default => null,
        };
        $found = [];
        $offset = 0;
        do {
            $d = ($this->call)('SYNO.FileStation.List', 'list', 2, ['folder_path' => self::ROOT, 'filetype' => 'dir', 'offset' => $offset, 'limit' => self::PAGE, 'additional' => ['time']], $explain);
            $page = (array) ($d['files'] ?? []);
            foreach ($page as $f) {
                $found[mb_strtolower((string) ($f['name'] ?? ''))] = $this->folder($f);
            }
            $offset += count($page);
        } while ($page && $offset < (int) ($d['total'] ?? 0));

        $out = $missing = [];
        foreach ($names as $name) {
            $key = mb_strtolower($name);
            isset($found[$key]) ? $out[$key] = $found[$key] : $missing[] = $name;
        }
        if (! $out) {
            throw new RuntimeException('Im Ordner «homes» wurde kein Ordner eines Benutzers gefunden. Zur Sicherheit wird nichts zum Löschen empfohlen.');
        }
        // Nicht aufgelistet heisst noch nicht «gibt es nicht»: DSM blendet Ordner ohne Berechtigung aus. Darum einzeln nachfragen.
        foreach (array_chunk($missing, 100) as $chunk) {
            $d = ($this->call)('SYNO.FileStation.List', 'getinfo', 2, ['path' => array_map(fn ($n) => self::ROOT.'/'.$n, $chunk), 'additional' => ['time']], $explain);
            foreach ((array) ($d['files'] ?? []) as $f) {
                $key = mb_strtolower(substr((string) ($f['path'] ?? ''), strlen(self::ROOT) + 1));
                if ((int) ($f['code'] ?? 0) === self::NOT_FOUND) {
                    $out[$key] = false;
                } elseif (empty($f['code']) && ! empty($f['isdir'])) {
                    $out[$key] = $this->folder($f);
                }
            }
        }

        return $out;
    }

    /** @return array{path: string, created: ?int, modified: ?int} */
    private function folder(array $f): array
    {
        $time = $f['additional']['time'] ?? [];

        return ['path' => (string) ($f['path'] ?? ''), 'created' => ((int) ($time['crtime'] ?? 0)) ?: null, 'modified' => ((int) ($time['mtime'] ?? 0)) ?: null];
    }

    /**
     * Jüngstes Änderungsdatum aller Dateien und Ordner im Ordner, samt Unterordnern. Die Suche läuft auf der Synology;
     * übertragen werden nur die neusten Treffer. Zeitpunkte in der Zukunft (falsche Uhr einer Kamera) zählen nicht.
     *
     * Das Erstellungsdatum der Dateien zählt bewusst nicht: Nach einem Umzug auf eine andere Synology wäre es überall gleich.
     *
     * @param  float  $until  spätester Zeitpunkt (microtime)
     * @return array{0: ?int, 1: bool} Zeitpunkt, fertig durchsucht?
     */
    public function newest(string $path, float $until): array
    {
        $task = (string) (($this->call)('SYNO.FileStation.Search', 'start', 2, ['folder_path' => $path, 'recursive' => true, 'pattern' => '*', 'filetype' => 'all'], null)['taskid'] ?? '');
        if ($task === '') {
            throw new RuntimeException('Die Synology hat die Suche in «homes» nicht gestartet.');
        }
        try {
            do {
                $d = ($this->call)('SYNO.FileStation.Search', 'list', 2, ['taskid' => $task, 'offset' => 0, 'limit' => 100, 'sort_by' => 'mtime', 'sort_direction' => 'desc', 'additional' => ['time']], null);
                if (! isset($d['files'])) {
                    throw new RuntimeException('Die Synology hat die Suche in «homes» abgebrochen.');
                }
                $done = (bool) ($d['finished'] ?? false);
                if (! $done) {
                    Sleep::for(300)->milliseconds();
                }
            } while (! $done && microtime(true) < $until);
        } finally {
            foreach (['stop', 'clean'] as $method) {
                try {
                    ($this->call)('SYNO.FileStation.Search', $method, 2, ['taskid' => $task], null);
                } catch (RuntimeException) {
                    // DSM räumt die Suche sonst selbst auf
                }
            }
        }
        $times = array_filter(array_map(fn ($f) => preg_match('#/(@eaDir|\#recycle)(/|$)#', (string) ($f['path'] ?? '')) ? 0 : (int) ($f['additional']['time']['mtime'] ?? 0), $d['files']),
            fn (int $t) => $t > 0 && $t <= now()->timestamp);

        return [$times ? max($times) : null, $done];
    }
}
