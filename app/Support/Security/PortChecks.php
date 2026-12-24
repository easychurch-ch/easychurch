<?php

namespace App\Support\Security;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Blick von aussen: Zwei fremde Dienste sagen, welche Ports der eigenen Adresse offen sind. Läuft nur auf Knopfdruck, und nur für die Adresse
 * aus APP_URL (nie eine Eingabe), weil die Dienste dabei die Adresse des Servers erfahren.
 *  - portchecker.io versucht, die Ports zu erreichen (nur IPv4, 1 Sekunde je Port). https://github.com/dsgnr/portchecker.io
 *  - Shodan InternetDB nennt, was Shodan bei seinen wöchentlichen Durchläufen gefunden hat (kostenlos für nicht-kommerzielle Nutzung).
 */
class PortChecks
{
    public const SERVICES = ['portchecker.io' => 'https://portchecker.io', 'Shodan InternetDB' => 'https://internetdb.shodan.io'];

    /** Port => [Dienst, beim Provider üblich] */
    public const PORTS = [
        21 => ['FTP', true], 22 => ['SSH', true], 23 => ['Telnet', false], 139 => ['Dateifreigabe (NetBIOS)', false], 445 => ['Dateifreigabe (SMB)', false], 548 => ['Dateifreigabe (AFP)', false],
        873 => ['rsync', false], 2049 => ['NFS', false], 3306 => ['Datenbank (MariaDB)', false], 3307 => ['Datenbank (MariaDB)', false], 3389 => ['Fernsteuerung (RDP)', false],
        5000 => ['DSM ohne Verschlüsselung', false], 5001 => ['DSM', false], 5005 => ['WebDAV ohne Verschlüsselung', false], 5006 => ['WebDAV', false], 6690 => ['Synology Drive', false],
        8080 => ['Verwaltung von Geräten', false], 8443 => ['Verwaltung von Geräten', false],
    ];

    /** Rechnername aus APP_URL, wenn er aus dem Internet erreichbar sein kann, sonst null. */
    public static function host(): ?string
    {
        $host = strtolower(trim((string) parse_url((string) config('app.url'), PHP_URL_HOST), '[]'));
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return self::isPublic($host) ? $host : null;
        }

        return preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $host) && ! preg_match('/\.(local|localhost|test|lan|home|internal|intranet)$/', $host) ? $host : null;
    }

    /** Port von easychurch selbst; er darf und muss offen sein. */
    private static function ownPort(): int
    {
        return (int) (parse_url((string) config('app.url'), PHP_URL_PORT) ?: (str_starts_with((string) config('app.url'), 'https://') ? 443 : 80));
    }

    /** @return list<array> */
    public static function run(string $hosting): array
    {
        $host = self::host();
        if (! $host) {
            return [Finding::make('ext.ports', 'Offene Ports', 'unknown', 'Die Adresse in APP_URL ist nur im internen Netz gültig', 'Mit dem Handy ohne WLAN testen, ob etwas erreichbar ist.')];
        }
        $ip = self::ip($host);

        return array_merge(self::probe($ip ?? $host, $hosting), [self::shodan($ip, $hosting)]);
    }

    /** Öffentliche IPv4-Adresse des Servers. Im eigenen Netz kann der Name auf eine interne Adresse zeigen, dann null. */
    private static function ip(string $host): ?string
    {
        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : app(self::class)->resolve($host);

        return $ip && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && self::isPublic($ip) ? $ip : null;
    }

    /** In Tests ersetzbar. */
    public function resolve(string $host): ?string
    {
        $ip = gethostbyname($host);

        return $ip === $host ? null : $ip;
    }

    private static function isPublic(string $ip): bool
    {
        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) && ! preg_match('/^100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\./', $ip);
    }

    /** @return list<array> */
    private static function probe(string $target, string $hosting): array
    {
        $own = self::ownPort();
        $ports = array_values(array_unique([$own, 80, ...array_keys(self::PORTS)]));
        $label = 'Offene Ports (portchecker.io)';
        $manual = 'Später nochmals versuchen. Oder mit dem Handy ohne WLAN testen: easychurch muss laufen, DSM (Port 5000 und 5001) und der Router dürfen nicht antworten.';
        try {
            $r = Http::timeout(40)->connectTimeout(5)->acceptJson()->withHeaders(['User-Agent' => 'easychurch'])->post('https://portchecker.io/api/query', ['host' => $target, 'ports' => $ports]);
            $check = $r->ok() && $r->json('error') === false ? $r->json('check') : null;
        } catch (Throwable) {
            $check = null;
        }
        $state = [];
        foreach (is_array($check) ? $check : [] as $c) {
            if (is_int($c['port'] ?? null) && is_bool($c['status'] ?? null)) {
                $state[$c['port']] = $c['status'];
            }
        }
        if (array_diff($ports, array_keys($state))) {
            return [Finding::make('ext.ports', $label, 'unknown', 'Der Dienst hat nicht wie erwartet geantwortet', $manual)];
        }
        if (! $state[$own]) {   // Gegenprobe: easychurch selbst muss erreichbar sein, sonst sagt «geschlossen» nichts aus
            return [Finding::make('ext.ports', $label, 'unknown', "Auch easychurch selbst (Port {$own}) war von aussen nicht erreichbar. Darum ist nicht sicher, dass die anderen Ports geschlossen sind.",
                'Ist easychurch nur im internen Netz oder über VPN erreichbar, ist das in Ordnung. '.$manual)];
        }

        return [self::judge('ext.ports', $label, array_keys(array_filter($state)), $own, $hosting, 'geprüft: '.count($ports).' übliche Ports, nur IPv4')];
    }

    private static function shodan(?string $ip, string $hosting): array
    {
        $label = 'Was Suchmaschinen für Server sehen (Shodan)';
        if (! $ip) {
            return Finding::make('ext.shodan', $label, 'unknown', 'Der Server kennt seine öffentliche IPv4-Adresse nicht', 'Die öffentliche Adresse auf shodan.io von Hand suchen.');
        }
        try {
            $r = Http::timeout(15)->connectTimeout(5)->acceptJson()->withHeaders(['User-Agent' => 'easychurch'])->get('https://internetdb.shodan.io/'.$ip);
        } catch (Throwable) {
            $r = null;
        }
        if ($r?->status() === 404) {
            return Finding::make('ext.shodan', $label, 'ok', 'Shodan hat zu dieser Adresse nichts gespeichert');
        }
        if (! $r?->ok() || ! is_array($r->json('ports'))) {
            return Finding::make('ext.shodan', $label, 'unknown', 'Der Dienst hat nicht wie erwartet geantwortet', 'Später nochmals versuchen.');
        }
        $vulns = array_values(array_filter((array) $r->json('vulns'), fn ($v) => is_string($v) && preg_match('/^CVE-\d{4}-\d+$/', $v)));
        if ($vulns) {
            return Finding::make('ext.shodan', $label, 'warn', 'Shodan vermutet bekannte Lücken: '.implode(', ', array_slice($vulns, 0, 8)).(count($vulns) > 8 ? ' und '.(count($vulns) - 8).' weitere' : ''),
                'Shodan schliesst das aus der Versionsnummer, es kann ein Fehlalarm sein. Webserver, PHP und DSM aktualisieren und in zwei Wochen erneut prüfen.');
        }

        return self::judge('ext.shodan', $label, array_filter($r->json('ports'), 'is_int'), self::ownPort(), $hosting, 'Stand kann bis eine Woche alt sein');
    }

    /** @param list<int> $open */
    private static function judge(string $key, string $label, array $open, int $own, string $hosting, string $note): array
    {
        $provider = $hosting === 'provider';
        $bad = array_values(array_filter($open, fn ($p) => ! in_array($p, [$own, 80, 443], true) && ! ($provider && (self::PORTS[$p][1] ?? false))));
        if ($bad) {
            sort($bad);
            $names = array_map(fn ($p) => $p.(isset(self::PORTS[$p]) ? ' '.self::PORTS[$p][0] : ''), $bad);

            return Finding::make($key, $label, $provider ? 'info' : 'fail', 'Aus dem Internet offen: '.implode(', ', $names),
                $provider ? 'Beim Provider teilen sich viele Kunden einen Server. Nachfragen, ob die Ports gewollt sind.' : 'Portweiterleitung im Router löschen. Für die Verwaltung von unterwegs ein VPN benutzen.');
        }

        return Finding::make($key, $label, 'ok', 'Offen sind nur die Ports für die Webseite ('.$note.')');
    }
}
