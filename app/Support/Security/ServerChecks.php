<?php

namespace App\Support\Security;

use App\Http\Controllers\Admin\AuthSettingsController;
use App\Models\User;
use App\Support\Backup;
use App\Support\MailTestMode;
use App\Support\Oidc;
use App\Support\Plugins\Plugins;
use App\Support\TwoFactor;
use App\Support\UpdateCheck;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Prüfungen, die der Webserver an sich selbst macht: PHP, easychurch, Datenbank. Ohne Netzzugriff. */
class ServerChecks
{
    /** Ende der Sicherheitsupdates je PHP-Version (https://www.php.net/supported-versions.php, Stand 24.12.2026) */
    public const PHP_END = ['8.2' => '2026-12-31', '8.3' => '2027-12-31', '8.4' => '2028-12-31', '8.5' => '2029-12-31', '8.6' => '2030-12-31'];

    private const LEFTOVERS = ['easychurch-installer.php', 'easychurch-installer.key.php', 'easychurch-updater.php', 'easychurch-updater.key.php', 'easychurch-updater.auto.php',
        'easychurch-alt.cnf', 'phpinfo.php', 'info.php', 'test.php'];

    /** @return list<array> */
    public static function php(string $host): array
    {
        $out = [self::phpVersion(PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION, PHP_VERSION)];

        $missing = array_values(array_filter(PhpFunctions::EXTENSIONS, fn ($e) => ! extension_loaded($e)));
        $out[] = Finding::make('php.extensions', 'Nötige Erweiterungen', $missing ? 'fail' : 'ok', $missing ? 'Es fehlen: '.implode(', ', $missing) : 'alle vorhanden', 'Im PHP-Profil einschalten.');

        $lost = PhpFunctions::missing();
        $out[] = Finding::make('php.required', 'Nötige PHP-Funktionen', $lost ? 'fail' : 'ok', $lost ? 'Gesperrt sind: '.implode(', ', $lost) : 'alle vorhanden', 'Aus «disable_functions» entfernen, easychurch braucht sie.');

        $open = PhpFunctions::stillOpen();
        $commands = array_intersect(PhpFunctions::COMMANDS, $open);
        $out[] = Finding::make('php.disabled', 'Unnötige PHP-Funktionen gesperrt', ! $open ? 'ok' : ($host === 'provider' || ! $commands ? 'info' : 'warn'),
            $open ? 'Noch eingeschaltet: '.implode(', ', $open) : 'gesperrt',
            $host === 'provider' ? 'Bei vielen Providern lässt sich das nicht einstellen. Dann ist hier nichts zu tun.' : 'Zeile unten bei «PHP-Funktionen» kopieren und im PHP-Profil bei «disable_functions» eintragen.');

        $on = fn (string $k) => filter_var(ini_get($k), FILTER_VALIDATE_BOOL);
        $display = ! in_array(strtolower((string) ini_get('display_errors')), ['', '0', 'off', 'no', 'stderr'], true);
        $out[] = Finding::make('php.display_errors', 'Fehlermeldungen versteckt', $display ? 'warn' : 'ok', $display ? 'display_errors ist ein' : 'display_errors ist aus', 'Im PHP-Profil «display_errors» ausschalten. Fehlermeldungen verraten Pfade und Aufbau.');
        $out[] = Finding::make('php.expose', 'PHP-Version versteckt', $on('expose_php') ? 'warn' : 'ok', $on('expose_php') ? 'expose_php ist ein' : 'expose_php ist aus', 'Im PHP-Profil «expose_php» ausschalten.');
        $out[] = Finding::make('php.include', 'Kein Code von fremden Adressen', $on('allow_url_include') ? 'fail' : 'ok', $on('allow_url_include') ? 'allow_url_include ist ein' : 'allow_url_include ist aus', 'Im PHP-Profil «allow_url_include» ausschalten.');
        $basedir = trim((string) ini_get('open_basedir'));
        $out[] = Finding::make('php.basedir', 'PHP auf eigene Ordner beschränkt', $basedir === '' ? 'info' : 'ok', $basedir === '' ? 'open_basedir ist leer' : 'open_basedir ist gesetzt',
            'Empfohlen, wenn auf dem Server noch anderes liegt: «open_basedir» auf den Ordner von easychurch und den Ordner für temporäre Dateien setzen, danach Anmeldung, Hochladen und Update testen.');

        return $out;
    }

    /** @return array */
    public static function phpVersion(string $branch, string $version): array
    {
        $help = 'Auf eine neuere PHP-Version wechseln, im Webserver und in der geplanten Aufgabe.';
        if (! isset(self::PHP_END[$branch])) {
            return version_compare($branch, array_key_first(self::PHP_END), '<')
                ? Finding::make('php.version', 'PHP-Version', 'fail', "PHP {$version} erhält keine Sicherheitsupdates mehr", $help)
                : Finding::make('php.version', 'PHP-Version', 'unknown', "PHP {$version}: Ende der Sicherheitsupdates nicht bekannt", 'Auf php.net nachsehen.');
        }
        $end = Carbon::parse(self::PHP_END[$branch])->endOfDay();
        $date = $end->format('d.m.Y');
        if ($end->isPast()) {
            return Finding::make('php.version', 'PHP-Version', 'fail', "PHP {$version} erhält seit dem {$date} keine Sicherheitsupdates mehr", $help);
        }

        return Finding::make('php.version', 'PHP-Version', now()->diffInDays($end) < 120 ? 'warn' : 'ok', "PHP {$version}, Sicherheitsupdates bis {$date}", $help);
    }

    /** @return list<array> */
    public static function app(): array
    {
        $https = str_starts_with((string) config('app.url'), 'https://');
        $secure = request()->isSecure();
        $hidden = request()->headers->has('X-Forwarded-For') && ! request()->isFromTrustedProxy();
        $u = UpdateCheck::state();
        $new = UpdateCheck::available();
        $fresh = $u['checked_at'] && Carbon::parse($u['checked_at'])->gt(now()->subDays(3));
        $plugins = Plugins::all()->filter(fn ($p) => Plugins::updateAvailable($p))->pluck('name')->all();
        $left = array_values(array_filter(self::LEFTOVERS, fn ($f) => is_file(base_path($f))));
        if (is_file(base_path('index.php')) && str_contains((string) @file_get_contents(base_path('index.php')), 'EC_TOKEN')) {
            $left[] = 'index.php';
        }
        $admins = DB::table('users')->where('tier', 'admin')->count();
        $single = User::whereNull('locked_at')->where(fn ($q) => $q->where('is_local', true)->orWhere(fn ($q) => $q->where('tier', 'admin')->whereNotNull('password')))
            ->orderBy('username')->get()->reject(fn (User $u) => TwoFactor::active($u))->pluck('username')->all();
        $sso = Oidc::enabled();
        $registration = (bool) AuthSettingsController::get('registration_open');

        return [
            Finding::make('app.version', 'easychurch aktuell', $new ? 'fail' : ($fresh ? 'ok' : 'unknown'), $new ? "Version {$new['version']} ist verfügbar, installiert ist ".UpdateCheck::installed() : ($fresh ? 'Version '.UpdateCheck::installed() : 'In den letzten 3 Tagen wurde nicht nach Updates gesucht'),
                $new ? 'Unter «Übersicht» auf «Jetzt aktualisieren».' : 'Unter «Übersicht» auf «Jetzt prüfen». Täglich geschieht das über die geplante Aufgabe.'),
            Finding::make('app.plugins', 'Plugins aktuell', $plugins ? 'warn' : 'ok', $plugins ? 'Neue Version für: '.implode(', ', $plugins) : 'keine neuere Version bekannt', 'Unter «Plugins» aktualisieren.'),
            Finding::make('app.debug', 'Entwicklermodus aus', config('app.debug') ? 'fail' : 'ok', config('app.debug') ? 'APP_DEBUG ist ein: Fehlerseiten zeigen Code und Einstellungen' : 'APP_DEBUG ist aus', 'In der .env «APP_DEBUG=false» setzen.'),
            Finding::make('app.env', 'Betriebsart', app()->isProduction() ? 'ok' : 'warn', 'APP_ENV='.app()->environment(), 'In der .env «APP_ENV=production» setzen.'),
            Finding::make('app.https', 'Verschlüsselte Verbindung', $https && $secure ? 'ok' : 'fail', $https ? ($secure ? 'HTTPS' : 'Die Adresse beginnt mit https, easychurch erkennt die Verbindung aber nicht als verschlüsselt') : 'APP_URL beginnt nicht mit https://',
                $https ? 'easychurch über genau die Adresse aus APP_URL aufrufen und erneut prüfen.' : 'Zertifikat einrichten und in der .env bei APP_URL die Adresse mit https:// eintragen.'),
            Finding::make('app.proxy', 'Adresse der Besucher erkannt', $hidden ? 'warn' : 'ok', $hidden ? 'Ein Reverse Proxy steht davor, dem easychurch nicht vertraut. Alle Besucher haben darum dieselbe Adresse.' : 'ja',
                'Sonst zählen Fehlversuche bei der Anmeldung für alle gemeinsam. Die IP-Adresse des Reverse Proxys in der .env bei «TRUSTED_PROXIES» eintragen.'),
            Finding::make('app.cookie', 'Sitzungs-Cookie nur über HTTPS', config('session.secure') || $secure ? 'ok' : 'fail', config('session.secure') ? 'SESSION_SECURE_COOKIE ist ein' : ($secure ? 'folgt der verschlüsselten Verbindung' : 'Das Cookie geht auch unverschlüsselt über die Leitung'), 'Zuerst HTTPS einrichten, danach in der .env «SESSION_SECURE_COOKIE=true» setzen.'),
            Finding::make('app.sso', 'Anmeldung über SSO', $sso ? 'ok' : 'warn', $sso ? 'eingerichtet' : 'nicht eingerichtet', 'Beim SSO prüft der Anbieter den zweiten Faktor. Einrichten unter Danger Zone → Anmeldung & SSO.'),
            Finding::make('app.2fa', 'Zweiter Faktor bei Administratoren mit Passwort', $single ? 'warn' : 'ok', $single ? 'Fehlt bei: '.implode(', ', array_slice($single, 0, 5)).(count($single) > 5 ? ' und '.(count($single) - 5).' weiteren' : '') : 'überall eingerichtet',
                'Jede Person richtet ihn selbst ein: im eigenen Profil, mit einer Authenticator-App.'),
            Finding::make('app.registration', 'Selbst-Registrierung', $registration ? (AuthSettingsController::emailConfirmation() ? 'info' : 'warn') : 'ok', $registration ? (AuthSettingsController::emailConfirmation() ? 'offen, E-Mail wird bestätigt' : 'offen, ohne Bestätigung der E-Mail') : 'geschlossen', 'Ausschalten, wenn ihr sie nicht braucht, sonst die E-Mail bestätigen lassen (Danger Zone → Anmeldung & SSO).'),
            Finding::make('app.admins', 'Wenige Administratoren', $admins > 5 ? 'warn' : 'ok', $admins === 1 ? '1 Konto' : "{$admins} Konten", 'Unter «Benutzer» durchgehen, wer die Stufe Administrator wirklich braucht.'),
            Finding::make('app.leftovers', 'Keine Reste der Installation', $left ? 'fail' : 'ok', $left ? 'Liegt noch im Projektordner: '.implode(', ', $left) : 'aufgeräumt', 'Diese Dateien löschen. Läuft gerade ein Update, danach erneut prüfen.'),
            Finding::make('app.adminpw', 'Kein Passwort in der .env', config('easychurch.admin_password') ? 'warn' : 'ok', config('easychurch.admin_password') ? 'EASYCHURCH_ADMIN_PASSWORD ist noch ausgefüllt' : 'leer', 'Einmal mit dem lokalen Administrator anmelden, dann leert easychurch den Eintrag. Oder von Hand leeren.'),
            Finding::make('app.reset', 'Kein automatisches Leeren', config('easychurch.reset_on_deploy') ? 'fail' : 'ok', config('easychurch.reset_on_deploy') ? 'EASYCHURCH_RESET_ON_DEPLOY ist ein: Fachdaten werden gelöscht' : 'aus', 'In der .env «EASYCHURCH_RESET_ON_DEPLOY=0» setzen.'),
            Finding::make('app.mailtest', 'E-Mail-Testmodus aus', MailTestMode::active() ? 'warn' : 'ok', MailTestMode::active() ? 'ein: Mails landen bei der Testadresse und als Datei auf dem Server' : 'aus', 'Vor dem echten Betrieb unter Einstellungen ausschalten.'),
            self::backup(),
            self::owner(),
        ];
    }

    /** Das nächtliche Backup zeigt zugleich, ob die geplante Aufgabe wirklich läuft. */
    private static function backup(): array
    {
        $b = collect(Backup::list())->first(fn ($b) => str_starts_with($b['name'], 'nightly-'));
        $ok = $b && $b['time'] > now()->subHours(30)->timestamp;
        $when = $b ? Carbon::createFromTimestamp($b['time'], config('app.timezone'))->format('d.m.Y H:i') : null;

        return Finding::make('app.backup', 'Nächtliches Backup', $ok ? 'ok' : 'fail', $when ? "zuletzt {$when}" : 'noch keines vorhanden',
            'Die geplante Aufgabe läuft nicht oder schlägt fehl. Im Aufgabenplaner «php artisan schedule:run» jede Minute ausführen. Ist dort «proc_open» gesperrt, meldet die Aufgabe trotzdem Erfolg.');
    }

    /** Läuft die geplante Aufgabe als root, gehören ihre Dateien root. */
    private static function owner(): array
    {
        $b = collect(Backup::list())->first(fn ($b) => str_starts_with($b['name'], 'nightly-'));
        $owner = $b && DIRECTORY_SEPARATOR === '/' ? @fileowner(Backup::dir().'/'.$b['name']) : false;
        if ($owner === false) {
            return Finding::make('app.owner', 'Geplante Aufgabe nicht als root', 'unknown', 'noch kein nächtliches Backup oder kein Linux-Server', 'Im Aufgabenplaner nachsehen: Benutzer «http» bzw. der Web-Benutzer, nie «root».');
        }

        return Finding::make('app.owner', 'Geplante Aufgabe nicht als root', $owner === 0 ? 'fail' : 'ok', $owner === 0 ? 'Das letzte nächtliche Backup gehört root' : 'läuft mit eigenem Benutzer', 'Im Aufgabenplaner den Benutzer auf «http» bzw. den Web-Benutzer ändern.');
    }

    /** @return list<array> */
    public static function database(): array
    {
        $c = config('database.connections.mysql');
        $out = [
            Finding::make('db.user', 'Eigener Datenbank-Benutzer', in_array(strtolower((string) $c['username']), ['root', 'admin'], true) ? 'fail' : 'ok', 'Benutzer «'.$c['username'].'»', 'Einen eigenen Benutzer anlegen, der nur die Datenbank von easychurch sieht, und in der .env eintragen.'),
            Finding::make('db.password', 'Datenbank mit Passwort', (string) $c['password'] === '' ? 'fail' : 'ok', (string) $c['password'] === '' ? 'kein Passwort' : 'gesetzt', 'Dem Datenbank-Benutzer ein langes Passwort geben.'),
        ];
        try {
            $grants = array_map(fn ($r) => (string) array_values((array) $r)[0], DB::select('SHOW GRANTS'));
            $wide = self::wideGrants($grants);
            $out[] = Finding::make('db.grants', 'Nur Rechte auf die eigene Datenbank', $wide ? 'fail' : 'ok', $wide ? 'Der Benutzer hat Rechte auf dem ganzen Datenbank-Server' : 'eingeschränkt', 'Rechte des Benutzers auf die Datenbank von easychurch beschränken.');
        } catch (Throwable) {
            $out[] = Finding::make('db.grants', 'Nur Rechte auf die eigene Datenbank', 'unknown', 'Rechte nicht lesbar', 'In der Datenbank-Verwaltung nachsehen.');
        }
        $socket = trim((string) ($c['unix_socket'] ?? '')) !== '';
        if (! $socket && ! in_array($c['host'], ['127.0.0.1', 'localhost', '::1'], true)) {
            $out[] = Finding::make('db.bind', 'Datenbank nicht übers Netz erreichbar', 'info', 'Die Datenbank läuft auf einem anderen Server', 'Beim Provider ist das üblich. Zugriffe von fremden Adressen dort nicht freigeben.');
        } else {
            try {
                $v = DB::selectOne('select @@bind_address b, @@skip_networking s');
                $local = (int) $v->s === 1 || in_array((string) $v->b, ['127.0.0.1', 'localhost', '::1'], true);
                $out[] = Finding::make('db.bind', 'Datenbank nicht übers Netz erreichbar', $local ? 'ok' : 'warn', $local ? 'nur auf diesem Gerät' : 'Sie nimmt auch Verbindungen aus dem Netz an', 'TCP/IP-Verbindung in MariaDB ausschalten oder auf 127.0.0.1 beschränken; Port 3306 in der Firewall sperren.');
            } catch (Throwable) {
                $out[] = Finding::make('db.bind', 'Datenbank nicht übers Netz erreichbar', 'unknown', 'Einstellung nicht lesbar', 'Port 3306 in der Firewall sperren.');
            }
        }

        return $out;
    }

    /** @param list<string> $grants */
    public static function wideGrants(array $grants): bool
    {
        return (bool) array_filter($grants, fn ($g) => preg_match('/ ON \*\.\* TO /i', $g) && ! preg_match('/^GRANT USAGE ON /i', $g));
    }
}
