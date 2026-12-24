<?php

namespace App\Support\Security;

use App\Support\SynologyUsers;
use RuntimeException;

/**
 * Liest Sicherheitseinstellungen der Synology über die DSM-Web-API, mit dem DSM-Konto aus «Anmeldung & SSO». Es wird nur gelesen.
 * Die Schnittstellen sind von Synology nicht dokumentiert und je nach DSM-Version verschieden: Jede unerwartete Antwort ergibt
 * «nicht prüfbar», und der Punkt lässt sich dann von Hand bestätigen (SecurityChecklist, Feld «auto»).
 */
class SynologyChecks
{
    /** Aufrufe: Schlüssel => [API, Methode, Versionen (neuste zuerst), Angaben] */
    private const CALLS = [
        'info' => ['SYNO.DSM.Info', 'getinfo', [2, 1], []],
        'upgrade' => ['SYNO.Core.Upgrade.Server', 'check', [3, 2, 1], ['user_reading' => true, 'need_auto_smallupdate' => true, 'need_promotion' => true]],
        'terminal' => ['SYNO.Core.Terminal', 'get', [3, 2, 1], []],
        'ftp' => ['SYNO.Core.FileServ.FTP', 'get', [3, 2, 1], []],
        'smb' => ['SYNO.Core.FileServ.SMB', 'get', [3], []],
        'autoblock' => ['SYNO.Core.Security.AutoBlock', 'get', [1], []],
        'firewall' => ['SYNO.Core.Security.Firewall', 'get', [1], []],
        'quickconnect' => ['SYNO.Core.QuickConnect', 'get', [2, 1], []],
        'upnp' => ['SYNO.Core.QuickConnect.Upnp', 'get', [1], []],
    ];

    /** @return list<array> */
    public static function run(): array
    {
        if (! SynologyUsers::configured()) {
            return [Finding::make('syno.access', 'Zugang zur Synology', 'unknown', 'Es ist kein DSM-Konto zum Auslesen eingetragen',
                'Die Punkte zur Synology unten von Hand bestätigen. Wer sie automatisch prüfen will, trägt unter Danger Zone → Anmeldung & SSO ein DSM-Konto ein und schaltet es danach in DSM wieder aus.')];
        }
        try {
            $r = SynologyUsers::inspect(self::CALLS);
        } catch (RuntimeException $e) {
            return [Finding::make('syno.access', 'Zugang zur Synology', 'unknown', $e->getMessage(), 'Die Punkte zur Synology unten von Hand bestätigen. Ist das DSM-Konto absichtlich ausgeschaltet, ist das in Ordnung.')];
        }
        $d = $r['data'];
        $version = is_string($d['info']['version_string'] ?? null) ? $d['info']['version_string'] : 'DSM';
        $update = self::bool($d['upgrade']['update']['available'] ?? $d['upgrade']['available'] ?? null);

        $out = [
            self::toggle('syno.update', 'DSM aktuell', $update, false, "{$version} ist aktuell", "{$version}: Ein Update ist verfügbar", 'Systemsteuerung → Aktualisieren & Wiederherstellen.', 'fail'),
            self::toggle('syno.firewall', 'Firewall', self::bool($d['firewall']['enable_firewall'] ?? null), true, 'eingeschaltet', 'ausgeschaltet', 'Systemsteuerung → Sicherheit → Firewall. Zuerst die eigene Adresse erlauben, sonst sperrst du dich aus.', 'fail'),
            self::toggle('syno.autoblock', 'Automatische Blockierung', self::bool($d['autoblock']['enable'] ?? null), true, 'eingeschaltet'.self::attempts($d['autoblock'] ?? []), 'ausgeschaltet', 'Systemsteuerung → Sicherheit → Schutz, zum Beispiel 5 Fehlversuche in 10 Minuten.', 'fail'),
            self::toggle('syno.ssh', 'SSH ausgeschaltet', self::bool($d['terminal']['enable_ssh'] ?? null), false, 'aus', 'SSH ist ein', 'Systemsteuerung → Terminal & SNMP. Nur einschalten, solange es jemand braucht.'),
            self::toggle('syno.telnet', 'Telnet ausgeschaltet', self::bool($d['terminal']['enable_telnet'] ?? null), false, 'aus', 'Telnet ist ein und überträgt Passwörter unverschlüsselt', 'Systemsteuerung → Terminal & SNMP.', 'fail'),
            self::toggle('syno.ftp', 'FTP ausgeschaltet', self::bool($d['ftp']['enable_ftp'] ?? null), false, 'aus', 'FTP ist ein und überträgt Passwörter unverschlüsselt', 'Systemsteuerung → Dateidienste → FTP.', 'fail'),
            self::smb($d['smb']['smb_min_protocol'] ?? null),
            self::toggle('syno.quickconnect', 'QuickConnect ausgeschaltet', self::bool($d['quickconnect']['enabled'] ?? null), false, 'aus', 'QuickConnect ist ein', 'Systemsteuerung → Externer Zugriff → QuickConnect. Braucht es niemand, ausschalten.'),
            self::toggle('syno.upnp', 'Keine automatischen Portfreigaben', self::bool($d['upnp']['enabled'] ?? null), false, 'aus', 'QuickConnect darf im Router selbst Ports öffnen', 'Systemsteuerung → Externer Zugriff → QuickConnect → Erweitert.', 'fail'),
        ];

        $on = null;
        if ($r['users'] !== null) {
            $on = array_values(array_filter(['admin', 'guest'], fn ($n) => $r['users'][$n]['is_active'] ?? false));
        }
        $out[] = $on === null ? Finding::make('syno.accounts', 'Konten «admin» und «guest» deaktiviert', 'unknown', 'Benutzerliste nicht lesbar', 'Systemsteuerung → Benutzer & Gruppe.')
            : Finding::make('syno.accounts', 'Konten «admin» und «guest» deaktiviert', $on ? 'fail' : 'ok', $on ? 'Aktiv: '.implode(', ', $on) : 'deaktiviert', 'Systemsteuerung → Benutzer & Gruppe → Konto deaktivieren. Vorher prüfen, dass ein anderes Administratorkonto funktioniert.');
        $n = $r['admins'] === null ? null : count($r['admins']);
        $out[] = $n === null ? Finding::make('syno.admins', 'Wenige Administratoren auf der Synology', 'unknown', 'Gruppe «administrators» nicht lesbar', 'Systemsteuerung → Benutzer & Gruppe.')
            : Finding::make('syno.admins', 'Wenige Administratoren auf der Synology', $n > 4 ? 'warn' : 'ok', "{$n} in der Gruppe «administrators»", 'Wer in dieser Gruppe ist, wird auch in easychurch Administrator. Nur behalten, wer es braucht.');

        return $out;
    }

    /** DSM antwortet je nach Version mit true/false, 0/1 oder Text; alles andere ist unbekannt. */
    private static function bool(mixed $v): ?bool
    {
        return is_scalar($v) ? filter_var($v, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) : null;
    }

    private static function toggle(string $key, string $label, ?bool $value, bool $want, string $good, string $bad, string $help, string $level = 'warn'): array
    {
        return $value === null ? Finding::make($key, $label, 'unknown', 'Die Synology hat nicht wie erwartet geantwortet', 'Von Hand nachsehen: '.$help)
            : Finding::make($key, $label, $value === $want ? 'ok' : $level, $value === $want ? $good : $bad, $help);
    }

    private static function attempts(array $d): string
    {
        return is_numeric($d['attempts'] ?? null) && is_numeric($d['within_mins'] ?? null) ? " ({$d['attempts']} Versuche in {$d['within_mins']} Minuten)" : '';
    }

    /** 0 = SMB 1, 1 = SMB 2, 2 = SMB 2 mit Large MTU, 3 = SMB 3 */
    private static function smb(mixed $min): array
    {
        return self::toggle('syno.smb', 'Alte Dateifreigabe (SMB 1) ausgeschaltet', is_numeric($min) ? (int) $min === 0 : null, false, 'aus', 'SMB 1 ist erlaubt', 'Systemsteuerung → Dateidienste → SMB → Erweiterte Einstellungen: Mindestprotokoll SMB 2.', 'fail');
    }
}
