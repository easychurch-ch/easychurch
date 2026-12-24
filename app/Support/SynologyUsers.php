<?php

namespace App\Support;

use App\Http\Controllers\Admin\AuthSettingsController;
use App\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Benutzer der Synology mit letztem Login (Administration → Benutzer → «Synology-Benutzer»): einlesen und, nur durch Administratoren, löschen.
 * Quelle ist die DSM-Web-API mit einem eigenen DSM-Konto (Anmeldung & SSO): SYNO.Core.User für die Liste. DSM führt dort kein
 * letztes Login; dieses kommt aus dem Verbindungsprotokoll (SYNO.Core.SyslogClient.Log, braucht ein Administratorkonto).
 * Fehlt es dort, zählt das jüngste Dateidatum im persönlichen Ordner (SynologyHomes).
 * Das Passwort liegt verschlüsselt in core_settings und wird nie protokolliert.
 */
class SynologyUsers
{
    private const PAGE = 1000;

    /** Fehlercode von DSM: Sitzung unbekannt oder Token (X-SYNO-TOKEN) fehlt */
    private const SESSION_LOST = 119;

    /** Höchstens so viele Seiten des Protokolls pro Abgleich lesen */
    private const MAX_PAGES = 100;

    /** Ordner ohne erfasstes Login nach so vielen Tagen neu durchsuchen */
    private const HOME_DAYS = 7;

    /** Höchstens so viele Sekunden im Ordner eines einzelnen Benutzers suchen */
    private const HOME_SECONDS = 300;

    /** Läuft das SSO über eine Synology? Nur dann gibt es den Tab. */
    public static function available(): bool
    {
        return Synology::ssoActive()
            && (str_contains((string) AuthSettingsController::get('oidc_issuer'), '/webman/sso') || trim((string) AuthSettingsController::get('synology_url')) !== '');
    }

    /**
     * Adresse von DSM: alles vor «/webman/sso» im OIDC Issuer. DSM kann unter einem Unterpfad laufen (z. B. https://…/login),
     * während auf der Hauptadresse eine Website antwortet. Ohne diesen Teil gilt die Adresse der Synology-Dienste.
     */
    private static function dsmUrl(): string
    {
        $issuer = trim((string) AuthSettingsController::get('oidc_issuer'));
        $pos = strpos($issuer, '/webman/sso');

        return rtrim($pos ? substr($issuer, 0, $pos) : (string) Synology::baseUrl(), '/');
    }

    /** Ist ein DSM-Konto zum Auslesen eingetragen? */
    public static function configured(): bool
    {
        return self::available() && self::account() !== '' && self::password() !== null;
    }

    private static function account(): string
    {
        return trim((string) AuthSettingsController::get('synology_api_user'));
    }

    private static function password(): ?string
    {
        try {
            return ($v = AuthSettingsController::get('synology_api_password')) ? Crypt::decryptString($v) : null;
        } catch (DecryptException) {
            return null;
        }
    }

    /**
     * Stand des letzten Abgleichs. log_since: So weit zurück reicht das ausgewertete Protokoll; log_until: neuster ausgewerteter Eintrag.
     *
     * @return array{synced_at: ?string, error: ?string, log_error: ?string, log_since: ?string, log_until: ?string, home_error: ?string, home_at: ?string, home_open: int}
     */
    public static function state(): array
    {
        return array_merge(['synced_at' => null, 'error' => null, 'log_error' => null, 'log_since' => null, 'log_until' => null, 'home_error' => null, 'home_at' => null, 'home_open' => 0], (array) Settings::get('auth', 'synology_users_state', []));
    }

    /** Ohne Eintrag im Protokoll (läuft täglich). */
    private static function store(array $changes): array
    {
        $state = array_merge(self::state(), $changes);
        DB::table('core_settings')->updateOrInsert(
            ['namespace' => 'auth', 'key' => 'synology_users_state'],
            ['value' => json_encode($state, JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'created_at' => now()],
        );
        Settings::flush();

        return $state;
    }

    /**
     * Anmelden, $work mit der Sitzung ausführen, abmelden. Fehler kommen als RuntimeException mit verständlichem Text.
     *
     * @param  bool  $full  volle Sitzung wie auf der Anmeldeseite von DSM, nötig für Änderungen an Konten (siehe SynologyHandshake)
     */
    private static function withSession(callable $work, bool $full = false): mixed
    {
        if (! self::configured()) {
            throw new RuntimeException('Es ist kein DSM-Konto zum Auslesen eingetragen (Anmeldung & SSO).');
        }
        if (! str_starts_with(self::dsmUrl(), 'https://')) {
            throw new RuntimeException('Die Adresse der Synology muss mit https:// beginnen, damit das Passwort nicht unverschlüsselt übertragen wird.');
        }
        for ($attempt = 1; ; $attempt++) {
            $session = self::login($full);
            try {
                return $work($session);
            } catch (RuntimeException $e) {
                // DSM verliert eine neue Sitzung gelegentlich: einmal neu anmelden und wiederholen
                if ($e->getCode() !== self::SESSION_LOST || $attempt > 1) {
                    throw $e;
                }
            } finally {
                self::logout($session);
            }
        }
    }

    /**
     * Benutzer, letzte Logins und persönliche Ordner einlesen. Bei einem Fehler bleibt die bisherige Liste stehen.
     *
     * @param  int  $seconds  so lange höchstens persönliche Ordner durchsuchen; der Rest folgt beim nächsten Mal
     * @return array der neue Stand
     */
    public static function sync(int $seconds = 20): array
    {
        try {
            [$users, $logins, $log] = self::withSession(function (array $session) {
                $users = self::users($session);
                $state = self::state();
                try {
                    [$logins, $since, $until] = self::logins($session, $state['log_until']);

                    return [$users, $logins, ['log_error' => null, 'log_since' => collect([$state['log_since'], $since])->filter()->min(), 'log_until' => max($state['log_until'], $until)]];
                } catch (RuntimeException $e) {
                    return [$users, [], ['log_error' => $e->getMessage()]];
                }
            });
            self::save($users, $logins);

            return self::store(['synced_at' => now()->toDateTimeString(), 'error' => null] + $log + self::syncHomes($seconds));
        } catch (RuntimeException $e) {
            return self::store(['error' => $e->getMessage()]);
        }
    }

    /** Persönliche Ordner auswerten: vorhanden, seit wann, und bei Benutzern ohne erfasstes Login das jüngste Dateidatum. */
    private static function syncHomes(int $seconds): array
    {
        try {
            self::withSession(function (array $session) use ($seconds) {
                $homes = new SynologyHomes(fn (string $api, string $method, int $version, array $params, ?callable $explain) => self::call($api, $method, $version, $session + $params, $explain));
                $protected = array_merge(self::administrators($session), ['admin', 'guest', mb_strtolower(self::account())]);
                $rows = DB::table('core_synology_users')->get(['id', 'username']);
                $folders = $homes->folders($rows->pluck('username')->all());
                DB::transaction(function () use ($rows, $folders, $protected) {
                    foreach ($rows as $r) {
                        $key = mb_strtolower($r->username);
                        $f = $folders[$key] ?? null;
                        DB::table('core_synology_users')->where('id', $r->id)->update([
                            'is_protected' => in_array($key, $protected, true),
                            'home_exists' => $f === null ? null : $f !== false,
                            'home_created_at' => $f ? self::fromUnix($f['created']) : null,
                        ] + ($f === false ? ['home_active_at' => null, 'home_checked_at' => null] : []));
                    }
                });
                self::searchHomes($homes, $folders, microtime(true) + $seconds);
            });

            return ['home_error' => null, 'home_at' => now()->toDateTimeString(), 'home_open' => self::homesToSearch()->whereNull('home_checked_at')->count()];
        } catch (RuntimeException $e) {
            return ['home_error' => $e->getMessage()];
        }
    }

    /** Benutzer mit persönlichem Ordner, aber ohne erfasstes Login (weder im Protokoll der Synology noch in easychurch) */
    private static function homesToSearch(): \Illuminate\Database\Query\Builder
    {
        return DB::table('core_synology_users as s')->where('home_exists', true)->whereNull('s.last_login_at')
            ->whereNotExists(fn ($q) => $q->from('users as u')->whereColumn('u.username', 's.username')->whereNotNull('u.oidc_sub')->whereNotNull('u.last_login_at'));
    }

    /** @param array<string, false|array{path: string, created: ?int, modified: ?int}> $folders */
    private static function searchHomes(SynologyHomes $homes, array $folders, float $until): void
    {
        $rows = self::homesToSearch()->where(fn ($q) => $q->whereNull('home_checked_at')->orWhere('home_checked_at', '<', now()->subDays(self::HOME_DAYS)))
            ->orderBy('home_checked_at')->orderBy('s.id')->get(['s.id', 's.username']);
        foreach ($rows as $r) {
            if (microtime(true) >= $until) {
                return;
            }
            $f = $folders[mb_strtolower($r->username)] ?? null;
            if (! $f) {
                continue;
            }
            $limit = microtime(true) + self::HOME_SECONDS;
            try {
                [$newest, $done] = $homes->newest($f['path'], min($until, $limit));
            } catch (RuntimeException $e) {
                if ($e->getCode() === self::SESSION_LOST) {
                    throw $e;
                }

                continue;   // dieser Ordner bleibt offen, die anderen gehen weiter
            }
            if (! $done && $until < $limit) {
                return;   // Zeit für diesen Lauf aufgebraucht, nächstes Mal nochmals
            }
            // Auch der Ordner selbst zählt, wenn er nach dem Erstellen verändert wurde (z. B. alles darin gelöscht)
            if ($f['modified'] && $f['created'] && $f['modified'] > $f['created'] + 3600 && $f['modified'] <= now()->timestamp) {
                $newest = max($newest, $f['modified']);
            }
            DB::table('core_synology_users')->where('id', $r->id)->update(['home_active_at' => self::fromUnix($newest), 'home_checked_at' => now()]);
        }
    }

    private static function fromUnix(?int $time): ?string
    {
        return $time ? Carbon::createFromTimestamp($time, config('app.timezone'))->toDateTimeString() : null;
    }

    /**
     * Warum darf dieses Synology-Konto nicht gelöscht werden? null = darf.
     *
     * @param  list<string>  $admins  Mitglieder der Gruppe «administrators» (klein)
     */
    private static function deleteBlock(string $username, User $actor, array $admins): ?string
    {
        $name = mb_strtolower($username);

        return match (true) {
            in_array($name, ['admin', 'guest'], true) => 'Systemkonto der Synology',
            $name === mb_strtolower(self::account()) => 'mit diesem Konto liest easychurch die Synology',
            $name === mb_strtolower((string) $actor->username) => 'das eigene Konto',
            in_array($name, $admins, true) => 'Administrator der Synology',
            default => null,
        };
    }

    /**
     * Geschützte Konten unter den gewählten, für die Rückfrage vor dem Löschen.
     *
     * @param  list<string>  $usernames
     * @return array<string, string> Benutzername => Grund
     */
    public static function deleteBlocks(array $usernames, User $actor): array
    {
        $admins = self::withSession(fn (array $session) => self::administrators($session));

        return array_filter(array_combine($usernames, array_map(fn ($u) => self::deleteBlock($u, $actor, $admins), $usernames)));
    }

    /**
     * Konten auf der Synology löschen (endgültig). Geschützte Konten werden übersprungen. Als gelöscht gilt nur,
     * was danach wirklich nicht mehr in der Benutzerliste der Synology steht.
     *
     * @param  list<string>  $usernames
     * @return array{deleted: list<string>, failed: array<string, string>} failed: Benutzername => Grund
     */
    public static function delete(array $usernames, User $actor): array
    {
        return self::withSession(function (array $session) use ($usernames, $actor) {
            $admins = self::administrators($session);
            $confirm = self::confirmPassword($session);
            $failed = $tried = [];
            foreach ($usernames as $name) {
                if ($reason = self::deleteBlock($name, $actor, $admins)) {
                    $failed[$name] = $reason;
                    continue;
                }
                $tried[] = $name;
                try {
                    self::call('SYNO.Core.User', 'delete', 1, $session + $confirm + ['name' => $name],
                        fn (int $code) => $code === 105 ? 'die Synology erlaubt es dem DSM-Konto nicht (Fehler 105'.(isset($session['handshake']) ? '' : ', eingeschränkte Sitzung').')' : null);
                } catch (RuntimeException $e) {
                    $failed[$name] = $e->getMessage();
                }
            }
            $left = $tried ? self::users($session) : [];
            $deleted = [];
            foreach ($tried as $name) {
                if (isset($left[mb_strtolower($name)])) {
                    $failed[$name] ??= 'steht weiterhin auf der Synology';
                    continue;
                }
                unset($failed[$name]);
                $deleted[] = $name;
                DB::table('core_synology_users')->where('username', $name)->delete();
                Audit::log('synology_user', $name, 'deleted');
            }

            return ['deleted' => $deleted, 'failed' => $failed];
        }, full: true);
    }

    /** Mitglieder der Gruppe «administrators» (klein geschrieben). Ohne diese Angabe wird nie gelöscht. @return list<string> */
    private static function administrators(array $session): array
    {
        $d = self::call('SYNO.Core.Group.Member', 'list', 1, $session + ['group' => 'administrators', 'ingroup' => true, 'offset' => 0, 'limit' => -1]);
        $names = array_values(array_filter(array_map(fn ($u) => mb_strtolower(trim((string) (is_array($u) ? ($u['name'] ?? '') : $u))), (array) ($d['users'] ?? []))));
        if (! $names) {
            throw new RuntimeException('Die Administratoren der Synology liessen sich nicht bestimmen. Zur Sicherheit wird nichts gelöscht.');
        }

        return $names;
    }

    /**
     * Einstellungen der Synology lesen (Sicherheitsprüfung), dazu Benutzer und Administratoren. Nur Lese-Aufrufe übergeben.
     * Kennt DSM einen Aufruf nicht oder verweigert ihn, fehlt sein Schlüssel; scheitert die Anmeldung, kommt eine RuntimeException.
     *
     * @param  array<string, array{0: string, 1: string, 2: list<int>, 3: array}>  $calls  Schlüssel => [API, Methode, Versionen (neuste zuerst), Angaben]
     * @return array{data: array<string, array>, users: ?array, admins: ?list<string>}
     */
    public static function inspect(array $calls): array
    {
        return self::withSession(function (array $session) use ($calls) {
            $read = function (callable $call) {
                try {
                    return $call();
                } catch (RuntimeException $e) {
                    if ($e->getCode() === self::SESSION_LOST) {
                        throw $e;   // withSession() meldet neu an und wiederholt
                    }

                    return null;
                }
            };
            $data = [];
            foreach ($calls as $key => [$api, $method, $versions, $params]) {
                foreach ($versions as $version) {
                    if (($d = $read(fn () => self::call($api, $method, $version, $session + $params))) !== null) {
                        $data[$key] = $d;
                        break;
                    }
                }
            }

            return ['data' => $data, 'users' => $read(fn () => self::users($session)), 'admins' => $read(fn () => self::administrators($session))];
        });
    }

    /** Neuere DSM-Versionen verlangen vor Änderungen an Konten eine Bestätigung des Passworts; ältere kennen sie nicht. @return array<string, string> */
    private static function confirmPassword(array $session): array
    {
        try {
            $d = self::call('SYNO.Core.User.PasswordConfirm', 'auth', 2, $session + ['password' => self::password()]);

            return empty($d['SynoConfirmPWToken']) ? [] : ['SynoConfirmPWToken' => (string) $d['SynoConfirmPWToken']];
        } catch (RuntimeException) {
            return [];
        }
    }

    /** @param array<string, array> $users @param array<string, string> $logins Benutzername (klein) => Zeitpunkt */
    private static function save(array $users, array $logins): void
    {
        DB::transaction(function () use ($users, $logins) {
            $known = DB::table('core_synology_users')->get(['id', 'username', 'last_login_at'])->keyBy(fn ($r) => mb_strtolower($r->username));
            foreach ($users as $key => $u) {
                $old = $known->get($key);
                $row = $u + ['last_login_at' => max($old?->last_login_at, $logins[$key] ?? null), 'updated_at' => now()];
                $old ? DB::table('core_synology_users')->where('id', $old->id)->update($row)
                    : DB::table('core_synology_users')->insert($row + ['created_at' => now()]);
            }
            DB::table('core_synology_users')->whereIn('id', $known->diffKeys($users)->pluck('id'))->delete();   // auf der Synology gelöscht
        });
    }

    /** @return array{_sid: string, SynoToken?: string, handshake?: SynologyHandshake} */
    private static function login(bool $full = false): array
    {
        $handshake = $full ? self::handshake() : null;
        $d = self::call('SYNO.API.Auth', 'login', $handshake ? 7 : 6, ($handshake ? ['client' => 'browser', 'ik_message' => SynologyHandshake::encode($handshake->message)] : []) + [
            'account' => self::account(), 'passwd' => self::password(), 'session' => 'easychurch', 'format' => 'sid', 'enable_syno_token' => 'yes',
        ], fn (int $code) => match ($code) {
            400 => 'Benutzername oder Passwort des DSM-Kontos stimmt nicht.',
            401 => 'Das DSM-Konto ist deaktiviert.',
            402 => 'Das DSM-Konto darf sich nicht anmelden (fehlende Berechtigung).',
            403, 404, 406 => 'Das DSM-Konto verlangt eine Bestätigung in zwei Schritten (2FA). Bitte ein eigenes Konto ohne 2FA verwenden.',
            407 => 'Die Synology hat die Adresse von easychurch gesperrt (Systemsteuerung → Sicherheit → Automatische Blockierung).',
            408, 409, 410 => 'Das Passwort des DSM-Kontos ist abgelaufen oder muss geändert werden.',
            default => null,
        });
        if (empty($d['sid'])) {
            throw new RuntimeException('Die Synology hat die Anmeldung nicht bestätigt.');
        }

        try {
            $handshake?->finish(SynologyHandshake::decode((string) ($d['ik_message'] ?? '')));
        } catch (RuntimeException) {
            $handshake = null;   // die Sitzung gilt trotzdem, aber eingeschränkt
        }

        return array_filter(['_sid' => (string) $d['sid'], 'SynoToken' => $d['synotoken'] ?? null, 'handshake' => $handshake]);
    }

    /** Handschlag mit dem Schlüssel der Synology vorbereiten; null, wenn sie keinen anbietet (DSM 6) oder der Server ihn nicht kann. */
    private static function handshake(): ?SynologyHandshake
    {
        try {
            $r = Http::timeout(30)->connectTimeout(5)->withoutRedirecting()->asForm()
                ->post(self::dsmUrl().'/webapi/entry.cgi', ['api' => 'SYNO.API.Auth.UIConfig', 'method' => 'get', 'version' => 1]);
            foreach ($r->toPsrResponse()->getHeader('Set-Cookie') as $cookie) {
                if (preg_match('/^_SSID=([\w-]+)/', $cookie, $m)) {
                    return app()->make(SynologyHandshake::class, ['responder' => SynologyHandshake::decode($m[1]), 'payload' => json_encode(['time' => now()->timestamp])]);
                }
            }
        } catch (Throwable) {
            // weiter mit der einfachen Anmeldung
        }

        return null;
    }

    private static function logout(array $session): void
    {
        try {
            self::call('SYNO.API.Auth', 'logout', 6, $session + ['session' => 'easychurch']);
        } catch (Throwable) {
            // Die Sitzung läuft sonst von selbst ab
        }
    }

    /** @return array<string, array{username: string, name: ?string, email: ?string, is_active: bool}> Schlüssel = Benutzername klein */
    private static function users(array $session): array
    {
        $out = [];
        $offset = 0;
        do {
            $d = self::call('SYNO.Core.User', 'list', 1, $session + [
                'type' => 'local', 'offset' => $offset, 'limit' => self::PAGE, 'additional' => ['description', 'email', 'expired'],
            ], fn (int $code) => $code === 105 ? 'Das DSM-Konto darf die Benutzer nicht lesen. Es muss auf der Synology zur Gruppe «administrators» gehören.' : null);
            $page = (array) ($d['users'] ?? []);
            foreach ($page as $u) {
                $name = trim((string) ($u['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                $out[mb_strtolower($name)] = [
                    'username' => mb_substr($name, 0, 190),
                    'name' => mb_substr(trim((string) ($u['description'] ?? '')), 0, 255) ?: null,
                    'email' => mb_substr(trim((string) ($u['email'] ?? '')), 0, 190) ?: null,
                    'is_active' => self::isActive((string) ($u['expired'] ?? 'normal')),
                ];
            }
            $offset += count($page);
        } while ($page && $offset < (int) ($d['total'] ?? 0));
        if (! $out) {
            throw new RuntimeException('Die Synology hat keine Benutzer geliefert.');
        }

        return $out;
    }

    /** DSM: «normal» = aktiv, «now» = deaktiviert, sonst Ablaufdatum (JJJJ/MM/TT). */
    private static function isActive(string $expired): bool
    {
        if ($expired === 'now') {
            return false;
        }
        $date = self::time($expired);

        return $date === null || $date > now()->toDateTimeString();
    }

    /**
     * Neuste erfolgreiche Anmeldung je Benutzer aus dem Verbindungsprotokoll (neuste Einträge zuerst), bis zum zuletzt gelesenen Eintrag.
     *
     * @return array{0: array<string, string>, 1: ?string, 2: ?string} Logins, ältester und neuster gelesener Eintrag
     */
    private static function logins(array $session, ?string $until): array
    {
        $out = [];
        $oldest = $newest = null;
        $offset = 0;
        for ($i = 0; $i < self::MAX_PAGES; $i++) {
            // Je nach DSM-Version heisst der Versatz «start» oder «offset»
            $d = self::call('SYNO.Core.SyslogClient.Log', 'list', 1, $session + [
                'logtype' => 'connection', 'start' => $offset, 'offset' => $offset, 'limit' => self::PAGE,
            ], fn (int $code) => $code === 105 ? 'Das DSM-Konto darf das Verbindungsprotokoll nicht lesen. Es muss auf der Synology zur Gruppe «administrators» gehören.' : null);
            $page = (array) ($d['items'] ?? []);
            $before = $oldest;
            foreach ($page as $item) {
                $time = self::time((string) ($item['time'] ?? ''));
                if ($time === null) {
                    continue;
                }
                $oldest = $oldest === null ? $time : min($oldest, $time);
                $newest = max($newest, $time);
                $who = mb_strtolower(trim((string) ($item['who'] ?? '')));
                if ($who !== '' && self::isLogin($item)) {
                    $out[$who] = max($out[$who] ?? null, $time);
                }
            }
            $offset += count($page);
            // fertig: letzte Seite, schon bekannter Teil erreicht, oder die Synology liefert immer dieselbe Seite
            if (! $page || $offset >= (int) ($d['total'] ?? 0) || ($until && $oldest < $until) || ($before !== null && $oldest === $before)) {
                break;
            }
        }

        return [$out, $oldest, $newest];
    }

    /** Erfolgreiche Anmeldung oder Verbindung? Fehlversuche (Stufe warn/err) und Abmeldungen zählen nicht. */
    private static function isLogin(array $item): bool
    {
        return ($item['level'] ?? '') === 'info'
            && ! preg_match('/fail|fehlgeschlagen|(signed|logged|log) ?out|disconnect|abgemeldet|getrennt/i', (string) ($item['descr'] ?? ''));
    }

    /** «2026/12/01 18:56:08» (Ortszeit der Synology) → Datenbankformat. */
    private static function time(string $value): ?string
    {
        try {
            return preg_match('#^\d{4}[/-]\d{1,2}[/-]\d{1,2}#', $value) ? Carbon::parse(str_replace('/', '-', $value))->toDateTimeString() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Aufruf der DSM-Web-API, immer als POST (Passwort und Sitzung stehen so nie in einer Adresse oder einem Server-Protokoll).
     *
     * @param  (callable(int): ?string)|null  $explain  verständlicher Text zu einem Fehlercode
     */
    private static function call(string $api, string $method, int $version, array $params, ?callable $explain = null): array
    {
        // Das Token gehört in den Kopf der Anfrage: Im Inhalt eines POST liest DSM es nicht und meldet Fehler 119
        $headers = isset($params['SynoToken']) ? ['X-SYNO-TOKEN' => $params['SynoToken']] : [];
        if (isset($params['handshake'])) {
            $headers['X-SYNO-HASH'] = $params['handshake']->requestHash();
        }
        unset($params['SynoToken'], $params['handshake']);
        if ($api !== 'SYNO.API.Auth') {
            // DSM erwartet hier alle Angaben als JSON (requestFormat «JSON»), Texte also in Anführungszeichen; nur die Sitzung nicht
            foreach ($params as $k => $v) {
                $params[$k] = $k === '_sid' ? $v : json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        try {
            $r = Http::timeout(30)->connectTimeout(5)->withoutRedirecting()->withHeaders($headers)->asForm()->post(self::dsmUrl().'/webapi/entry.cgi', ['api' => $api, 'method' => $method, 'version' => $version] + $params);
        } catch (Throwable) {
            throw new RuntimeException('Die Synology ist nicht erreichbar.');
        }
        if ($r->status() === 404) {
            throw new RuntimeException('Unter '.self::dsmUrl().' antwortet kein DSM (HTTP 404). Bitte den OIDC Issuer unter Anmeldung & SSO prüfen.');
        }
        if (! $r->ok() || ! is_array($r->json())) {
            throw new RuntimeException('Die Synology hat nicht wie erwartet geantwortet (HTTP '.$r->status().').');
        }
        if (! $r->json('success')) {
            $code = (int) $r->json('error.code');
            $text = $code === self::SESSION_LOST ? 'Die Synology nimmt die Sitzung nach der Anmeldung nicht an (Fehler 119).' : ($explain ? $explain($code) : null);
            throw new RuntimeException($text ?? "Die Synology meldet Fehler {$code} ({$api}).", $code);
        }

        return (array) $r->json('data');
    }
}
