<?php

namespace App\Support\Security;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Carbon;

/**
 * Punkte, die easychurch nicht selbst prüfen kann und die jemand von Hand bestätigt («gemacht» oder «trifft nicht zu»), mit Datum und Name.
 * Wiederkehrende Punkte («months») werden nach Ablauf wieder fällig. Punkte mit «auto» stehen nur hier, solange die automatische
 * Prüfung gleichen Namens nichts herausfinden konnte. Schlüssel nie umbenennen: Die Bestätigungen hängen daran.
 */
class SecurityChecklist
{
    public const HOSTING = ['synology' => 'eigene Synology', 'provider' => 'Provider (z. B. Hostpoint)', 'other' => 'eigener Server'];

    /**
     * Gruppe => Punkte: [Schlüssel, Text, Hinweis, betrifft (null = alle), Monate bis zur Wiederholung (null = einmalig), automatische Prüfung (null = keine)]
     */
    private static function groups(): array
    {
        $own = ['synology', 'other'];
        $syno = ['synology'];

        return [
            'Internet und Router' => [
                ['net.ports', 'Nur Port 443 ist weitergeleitet', 'Port 80 nur, wenn das Zertifikat ihn zur Erneuerung braucht. Alte Portweiterleitungen im Router löschen.', $own, 3, null],
                ['net.upnp', 'UPnP ist im Router ausgeschaltet', 'Sonst öffnen Geräte im Netz selbst Ports.', $own, null, null],
                ['net.ipv6', 'Die Firewall-Regeln gelten auch für IPv6', 'Mit IPv6 ist jedes Gerät direkt adressierbar, ohne Portweiterleitung.', $own, null, null],
                ['net.vpn', 'Verwaltung von unterwegs nur über VPN', 'DSM, Router und Datenbank nie direkt ins Internet stellen.', $own, null, null],
                ['net.router', 'Der Router ist aktuell und hat ein eigenes Passwort', 'Automatische Updates einschalten, Fernzugriff ausschalten.', $own, 3, null],
                ['net.segment', 'Der Server steht in einem eigenen Netz', 'Er darf nicht von sich aus auf andere Geräte im internen Netz zugreifen.', $own, null, null],
                ['net.ips', 'Die Angriffserkennung blockiert', 'Falls der Router das kann: nicht nur melden («Notify»), sondern sperren («Notify and Block»).', $own, null, null],
            ],
            'Synology' => [
                ['syno.update', 'DSM ist aktuell, automatische Updates sind ein', 'Systemsteuerung → Aktualisieren & Wiederherstellen.', $syno, 1, 'syno.update'],
                ['syno.packages', 'Die Pakete aktualisieren sich automatisch', 'Paket-Zentrum → Einstellungen. Wichtig sind PHP, Web Station, Apache, MariaDB, SSO Server und Secure SignIn.', $syno, 3, null],
                ['syno.firewall', 'Die Firewall ist ein', 'Systemsteuerung → Sicherheit → Firewall. Zuerst die eigene Adresse erlauben.', $syno, null, 'syno.firewall'],
                ['syno.firewallrules', 'Die letzte Firewall-Regel verweigert alles', 'Auch für IPv6. Erlaubt sind 443 für alle und die Verwaltung nur für die Computer der Administratoren.', $syno, 3, null],
                ['syno.autoblock', 'Die automatische Blockierung ist ein', 'Systemsteuerung → Sicherheit → Schutz, zum Beispiel 5 Fehlversuche in 10 Minuten.', $syno, null, 'syno.autoblock'],
                ['syno.protection', 'Der Kontoschutz ist ein', 'Systemsteuerung → Sicherheit → Konto.', $syno, null, null],
                ['syno.ssh', 'SSH und Telnet sind aus', 'Systemsteuerung → Terminal & SNMP. SNMP ebenfalls ausschalten.', $syno, null, 'syno.ssh'],
                ['syno.ftp', 'FTP ist aus', 'Ebenso rsync, NFS, AFP und WebDAV, wenn sie niemand braucht.', $syno, null, 'syno.ftp'],
                ['syno.smb', 'SMB 1 ist aus', 'Systemsteuerung → Dateidienste → SMB → Erweiterte Einstellungen.', $syno, null, 'syno.smb'],
                ['syno.quickconnect', 'QuickConnect ist aus', 'Systemsteuerung → Externer Zugriff.', $syno, null, 'syno.quickconnect'],
                ['syno.accounts', 'Die Konten «admin» und «guest» sind deaktiviert', 'Systemsteuerung → Benutzer & Gruppe.', $syno, null, 'syno.accounts'],
                ['syno.unused', 'Nicht benötigte Pakete sind entfernt', 'Zum Beispiel phpMyAdmin, wenn es niemand braucht.', $syno, 12, null],
                ['syno.apiuser', 'Das DSM-Konto von easychurch ist eingeschränkt', 'Es hat keinen zweiten Faktor. Langes Zufallspasswort, nur DSM erlauben und das Konto in DSM ausschalten, solange du es nicht brauchst.', $syno, 3, null],
                ['syno.advisor', 'Der Sicherheitsberater läuft wöchentlich', 'Hauptmenü → Sicherheitsberater, Bericht per E-Mail.', $syno, 3, null],
            ],
            'Provider' => [
                ['host.2fa', 'Das Kundenkonto beim Provider hat einen zweiten Faktor', 'Wer dieses Konto hat, hat die ganze Installation.', ['provider'], null, null],
                ['host.sftp', 'Dateien nur über SFTP, alte FTP-Konten sind gelöscht', 'FTP überträgt Passwörter unverschlüsselt.', ['provider'], 12, null],
                ['host.db', 'Die Datenbank erlaubt keine fremden Adressen', 'Nie «%» als erlaubte Adresse eintragen.', ['provider'], null, null],
                ['host.separate', 'easychurch teilt das Hosting nicht mit einer anderen Webseite', 'Wird zum Beispiel ein WordPress im selben Hosting gehackt, sind auch die Dateien von easychurch offen.', ['provider'], null, null],
            ],
            'Webserver' => [
                ['web.apache', 'easychurch läuft mit Apache', 'Nginx beachtet die Datei .htaccess nicht. Dann können Konfiguration und Passwörter abrufbar sein.', $own, null, null],
                ['web.updates', 'Betriebssystem, Webserver und Datenbank werden automatisch aktualisiert', '', ['other'], 3, null],
                ['web.tls', 'Nur TLS 1.2 und 1.3 sind erlaubt', 'Mit dem Test von SSL Labs prüfen. Synology: Systemsteuerung → Sicherheit → Erweitert, Profil «modern» oder «mittel».', null, 12, null],
                ['web.dbroot', 'Der Datenbank-Benutzer «root» hat ein langes, eigenes Passwort', 'Er dient nur der Verwaltung.', $own, null, null],
            ],
            'Backup' => [
                ['backup.offsite', 'Eine verschlüsselte Kopie liegt ausser Haus', 'Die Datenbank-Backups von easychurch sind nicht verschlüsselt. Synology: Hyper Backup mit Verschlüsselung und Versionen.', null, 3, null],
                ['backup.offline', 'Eine Kopie ist nicht dauernd verbunden', 'Zum Beispiel eine USB-Festplatte, die du danach ausziehst. Schützt vor Erpressungssoftware.', null, 1, null],
                ['backup.snapshot', 'Unveränderbare Schnappschüsse laufen täglich', 'Snapshot Replication, falls das Modell es kann.', $syno, null, null],
                ['backup.restore', 'Das Zurückspielen ist geübt', 'Ein Backup auf einer Testumgebung einspielen und easychurch öffnen.', null, 12, null],
                ['backup.key', 'Die .env und der Schlüssel der Backups sind getrennt aufbewahrt', 'Ohne APP_KEY aus der .env lassen sich gespeicherte Geheimnisse nicht mehr lesen.', null, 12, null],
            ],
            'Konten und zweiter Faktor' => [
                ['acc.2fa.admin', 'Alle Administratoren haben einen zweiten Faktor', 'Am besten ein Sicherheitsschlüssel oder Passkey, dazu ein Ersatz im Tresor.', null, 3, null],
                ['acc.2fa.staff', 'Alle mit Zugriff auf Personendaten haben einen zweiten Faktor', 'Nur Anmeldungen bestätigen, die man selbst ausgelöst hat.', null, 3, null],
                ['acc.local', 'Der lokale Administrator hat ein langes, einmaliges Passwort', 'Nur für den Notfall brauchen und im Tresor aufbewahren.', null, 12, null],
                ['acc.leavers', 'Ausgetretene haben kein Konto mehr', 'Die Benutzerliste durchgehen, in easychurch und beim SSO-Anbieter.', null, 3, null],
                ['acc.domain', 'Domain, GitHub und Router-Konto haben einen zweiten Faktor', 'Wer die Domain umleiten kann, braucht keinen Einbruch mehr.', null, 12, null],
            ],
            'Betrieb und Notfall' => [
                ['ops.owner', 'Eine Person ist verantwortlich, eine zweite vertritt sie', '', null, 12, null],
                ['ops.news', 'Sicherheitsmeldungen sind abonniert', 'Zum Beispiel von Synology, vom Hersteller des Routers und Releases von easychurch auf GitHub.', null, null, null],
                ['ops.alerts', 'Meldungen bei Anmeldungen und Backup-Fehlern kommen an', 'An zwei Personen schicken und einmal testen.', null, 12, null],
                ['ops.log', 'Das Protokoll wird regelmässig angesehen', 'Unter «Protokoll» nach fehlgeschlagenen Anmeldungen und Exporten schauen.', null, 1, null],
                ['ops.plan', 'Der Notfallplan ist geschrieben und liegt auch auf Papier bereit', 'Wen anrufen, was abschalten, wem melden (BACS, bei hohem Risiko EDÖB).', null, 12, null],
            ],
        ];
    }

    /**
     * Liste für die Art des Betriebs mit dem Stand jedes Punktes.
     *
     * @param  array<string, array>  $findings  automatische Ergebnisse nach Schlüssel
     * @return array<string, list<array{key: string, text: string, hint: string, state: string, at: ?string, by: ?string, months: ?int, overdue: bool}>> state: open, done, na
     */
    public static function for(string $hosting, array $findings): array
    {
        $saved = (array) SecurityCheck::value('security_confirmed', []);
        $out = [];
        foreach (self::groups() as $title => $items) {
            foreach ($items as [$key, $text, $hint, $where, $months, $auto]) {
                if (($where && ! in_array($hosting, $where, true)) || ($auto && in_array($findings[$auto]['status'] ?? 'unknown', ['ok', 'warn', 'fail'], true))) {
                    continue;
                }
                $s = $saved[$key] ?? null;
                $overdue = $s && $s['state'] === 'done' && $months && Carbon::parse($s['at'])->addMonths($months)->isPast();
                $out[$title][] = ['key' => $key, 'text' => $text, 'hint' => $hint, 'state' => $overdue ? 'open' : ($s['state'] ?? 'open'), 'at' => $s['at'] ?? null, 'by' => $s['by'] ?? null, 'months' => $months, 'overdue' => (bool) $overdue];
            }
        }

        return $out;
    }

    /** Anzahl offener Punkte. @param array<string, list<array>> $list */
    public static function open(array $list): int
    {
        return count(array_filter(array_merge(...array_values($list)), fn ($i) => $i['state'] === 'open'));
    }

    /**
     * Kästchen speichern. Es zählen nur Punkte, die auf der Seite standen; wieder Fälliges ohne Häkchen behält sein letztes Datum.
     *
     * @param  array<string, list<array>>  $list  Liste, wie sie angezeigt wurde
     * @param  list<string>  $done
     * @param  list<string>  $na
     */
    public static function save(array $list, array $done, array $na, User $user): int
    {
        $saved = (array) SecurityCheck::value('security_confirmed', []);
        $changed = 0;
        foreach (array_merge(...array_values($list)) as $i) {
            $to = in_array($i['key'], $na, true) ? 'na' : (in_array($i['key'], $done, true) ? 'done' : 'open');
            if ($to === $i['state']) {
                continue;
            }
            $changed++;
            if ($to === 'open') {
                unset($saved[$i['key']]);
            } else {
                $saved[$i['key']] = ['state' => $to, 'at' => now()->toDateTimeString(), 'by' => $user->name];
            }
            Audit::log('security_check', $i['key'], $to === 'open' ? 'reopened' : 'confirmed', null, $user->id);
        }
        if ($changed) {
            SecurityCheck::store('security_confirmed', $saved);
        }

        return $changed;
    }
}
