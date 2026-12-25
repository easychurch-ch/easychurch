<?php

namespace App\Support\Plugins;

use App\Models\User;
use App\Support\Audit;
use App\Support\Permissions;
use App\Support\ScheduledTasks;
use App\Support\Settings;
use App\Support\Todos;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Installierte Plugins (core_plugins) und ihr Lebenslauf: installieren, aktualisieren, konfigurieren, deaktivieren, entfernen.
 *
 * Ein Plugin ist eine eigene kleine PHP-App in plugins/<id>/ (eigene Datenbank bzw. eigener Datenordner). easychurch bettet sie unter
 * /apps/<id> ein, meldet die Person mit einem Start-Ticket an (Ticket) und gibt Basisdaten nur über die Plugin-API v1 mit freigegebenen
 * Scopes heraus. Zugangsdaten (API-Schlüssel, Geheimnis) legt easychurch in plugins/<id>/easychurch.key.php ab; in der Datenbank
 * stehen nur der Hash des Schlüssels und das verschlüsselte Geheimnis. Hooks (install, update, uninstall) ruft easychurch per
 * signiertem HTTP-POST auf. Ausführlich: docs/plugins.md.
 */
final class Plugins
{
    public const KEY_FILE = 'easychurch.key.php';

    public const API_VERSION = '1';

    private static ?Collection $cache = null;

    private static ?string $error = null;

    /** @return Collection<int, object> */
    public static function all(): Collection
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        try {
            return self::$cache = DB::table('core_plugins')->orderBy('name')->get()->map(fn ($r) => self::hydrate($r));
        } catch (Throwable $e) {
            // Beim Start ohne Datenbank (Einrichtung) nicht abbrechen, aber den Grund festhalten (Systemadministration → Plugins zeigt ihn)
            self::$error = mb_substr($e->getMessage(), 0, 300);
            Log::warning('Plugins: core_plugins nicht lesbar', ['error' => self::$error]);

            return self::$cache = collect();
        }
    }

    /** Fehler beim Lesen der Plugins in diesem Request (z. B. Tabelle fehlt), sonst null. */
    public static function error(): ?string
    {
        self::all();

        return self::$error;
    }

    /** Tabellen der Plugins vorhanden? Sonst fehlt die Datenbank-Anpassung beim Update. */
    public static function ready(): bool
    {
        try {
            return Schema::hasTable('core_plugins') && Schema::hasTable('core_plugin_todos');
        } catch (Throwable) {
            return false;
        }
    }

    public static function assertReady(): void
    {
        if (! self::ready()) {
            throw new PluginException('Die Datenbank-Anpassung für Plugins fehlt (Tabelle core_plugins). Bitte das Update unter Administration → System erneut ausführen oder auf dem Server «php artisan migrate --force» aufrufen. Das Paket bleibt erhalten.');
        }
    }

    /** @return Collection<int, object> */
    public static function active(): Collection
    {
        return self::all()->where('active', true)->values();
    }

    public static function find(string $id): ?object
    {
        return self::all()->firstWhere('id', $id);
    }

    public static function flush(): void
    {
        self::$cache = null;
        self::$error = null;
        Permissions::flush();
        Todos::flush();
    }

    private static function hydrate(object $r): object
    {
        $r->manifest = json_decode((string) $r->manifest, true) ?: [];
        $r->scopes = json_decode((string) $r->scopes, true) ?: [];
        $r->active = (bool) $r->active;

        return $r;
    }

    // --- Rechte ------------------------------------------------------------------------------------------------------------

    public static function permissionKey(string $id, string $suffix): string
    {
        return "plugin.{$id}.{$suffix}";
    }

    /** Rechte aller installierten Plugins im Format von config/permissions.php (Block «Plugins» in der Matrix). @return array<string, array<string, mixed>> */
    public static function permissionDefs(): array
    {
        $out = [];
        foreach (self::all() as $p) {
            foreach ((array) ($p->manifest['permissions'] ?? []) as $suffix => $label) {
                $out[self::permissionKey($p->id, $suffix)] = ['module' => 'plugins', 'label' => "{$p->name}: {$label}", 'sensitive' => $suffix === 'admin', 'plugin' => $p->id];
            }
        }

        return $out;
    }

    /** Plugin-Rechte zu den festen Rechten hinzufügen (Gate, Matrix, Rollen). Beim Start und nach jeder Installation. */
    public static function registerPermissions(): void
    {
        self::$cache = self::$error = null;   // beim Start frisch lesen (in Tests bleibt die Klasse zwischen den Anwendungen bestehen)
        $base = array_filter((array) config('permissions'), fn ($k) => ! str_starts_with((string) $k, 'plugin.'), ARRAY_FILTER_USE_KEY);
        config(['permissions' => $base + self::permissionDefs()]);
    }

    /** Rechte (Kurzname wie «view», «admin»), die die Person im Plugin hat. @return list<string> */
    public static function userPermissions(object $p, User $user): array
    {
        return array_values(array_filter(array_keys((array) ($p->manifest['permissions'] ?? [])), fn ($s) => Permissions::can($user, self::permissionKey($p->id, $s))));
    }

    public static function canView(object $p, ?User $user): bool
    {
        return $user && $p->active && Permissions::can($user, self::permissionKey($p->id, $p->manifest['menu']['permission'] ?? 'view'));
    }

    // --- Adressen ----------------------------------------------------------------------------------------------------------

    public static function dir(string $id): string
    {
        return rtrim((string) config('easychurch.plugin_dir'), '/').'/'.$id;
    }

    public static function baseUrl(object $p): string
    {
        return rtrim($p->url ?: rtrim((string) (config('easychurch.plugin_url') ?: url('/plugins')), '/').'/'.$p->id, '/');
    }

    /** Einstiegspunkt mit Zusatzparametern (z. B. ec_ticket, ec_path). */
    public static function entryUrl(object $p, array $query = []): string
    {
        $url = self::baseUrl($p).'/'.ltrim((string) ($p->manifest['entry'] ?? ''), '/');
        $query = array_filter($query, fn ($v) => $v !== null && $v !== '');

        return $query ? $url.(str_contains($url, '?') ? '&' : '?').http_build_query($query) : $url;
    }

    public static function apiUrl(): string
    {
        return url('/api/plugin/v'.self::API_VERSION);
    }

    // --- Konfiguration -----------------------------------------------------------------------------------------------------

    private static function settingsNs(object $p): string
    {
        return 'plugin.'.$p->id;
    }

    /**
     * Werte der Konfig-Felder. Geheime Felder: entschlüsselt ($withSecrets) oder nur «gesetzt ja/nein» (true/null) für die Anzeige.
     *
     * @return array<string, mixed>
     */
    public static function config(object $p, bool $withSecrets = true): array
    {
        $stored = (array) Settings::get(self::settingsNs($p), 'config', []);
        $out = [];
        foreach ((array) ($p->manifest['config'] ?? []) as $f) {
            $v = $stored[$f['key']] ?? null;
            if ($f['type'] === 'secret') {
                $out[$f['key']] = $v === null || $v === '' ? null : ($withSecrets ? self::decrypt((string) $v) : true);

                continue;
            }
            $out[$f['key']] = $v ?? $f['default'];
        }

        return $out;
    }

    /**
     * Konfiguration aus dem Formular speichern. Geheime Felder: leer = unverändert, «Löschen» angekreuzt = entfernen.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string> Fehler je Feld
     */
    public static function saveConfig(object $p, array $input, User $by): array
    {
        $stored = (array) Settings::get(self::settingsNs($p), 'config', []);
        $new = $stored;
        $errors = [];
        $diff = [];
        foreach ((array) ($p->manifest['config'] ?? []) as $f) {
            $k = $f['key'];
            $raw = $input[$k] ?? null;
            if ($f['type'] === 'secret') {
                if (! empty($input[$k.'__clear'])) {
                    $new[$k] = null;
                } elseif (is_string($raw) && $raw !== '') {
                    $new[$k] = Crypt::encryptString($raw);
                }
                if (($new[$k] ?? null) !== ($stored[$k] ?? null)) {
                    $diff[$k] = ['from' => '***', 'to' => '***'];
                }
                if ($f['required'] && empty($new[$k])) {
                    $errors[$k] = 'Pflichtfeld.';
                }

                continue;
            }
            $v = match ($f['type']) {
                'bool' => ! empty($raw),
                'number' => is_numeric($raw) ? $raw + 0 : (trim((string) $raw) === '' ? null : 'NaN'),
                default => trim((string) $raw) === '' ? null : trim((string) $raw),
            };
            if ($v === 'NaN') {
                $errors[$k] = 'Bitte eine Zahl eingeben.';
            } elseif ($v !== null && $f['type'] === 'url' && ! filter_var($v, FILTER_VALIDATE_URL)) {
                $errors[$k] = 'Bitte eine gültige Adresse (https://…) eingeben.';
            } elseif ($v !== null && $f['type'] === 'email' && ! filter_var($v, FILTER_VALIDATE_EMAIL)) {
                $errors[$k] = 'Bitte eine gültige E-Mail-Adresse eingeben.';
            } elseif ($v !== null && $f['type'] === 'select' && ! in_array((string) $v, $f['options'], true)) {
                $errors[$k] = 'Ungültige Auswahl.';
            } elseif (is_string($v) && mb_strlen($v) > 5000) {
                $errors[$k] = 'Zu lang.';
            } elseif ($f['required'] && ($v === null || $v === '')) {
                $errors[$k] = 'Pflichtfeld.';
            }
            if (($stored[$k] ?? null) !== $v) {
                $diff[$k] = ['from' => $stored[$k] ?? null, 'to' => $v];
            }
            $new[$k] = $v;
        }
        if ($errors) {
            return $errors;
        }
        if ($diff) {
            DB::table('core_settings')->updateOrInsert(['namespace' => self::settingsNs($p), 'key' => 'config'],
                ['value' => json_encode($new, JSON_UNESCAPED_UNICODE), 'updated_by' => $by->id, 'updated_at' => now(), 'created_at' => now()]);
            Settings::flush();
            Audit::log('plugin', $p->id, 'configured', $diff, $by->id);
        }

        return [];
    }

    private static function decrypt(string $v): ?string
    {
        try {
            return Crypt::decryptString($v);
        } catch (Throwable) {
            return null;
        }
    }

    public static function secret(object $p): string
    {
        return (string) self::decrypt((string) $p->secret);
    }

    // --- Installieren, aktualisieren, entfernen ----------------------------------------------------------------------------

    /**
     * Vorbereitetes Paket installieren: Ordner an seinen Platz, Zugangsdaten erzeugen und ablegen, Hook «install» aufrufen.
     * Schlägt etwas fehl, wird alles zurückgenommen.
     *
     * @param  array{token: string, manifest: array<string, mixed>, source: array<string, ?string>, root: string}  $staged
     * @param  list<string>  $scopes  bestätigte Scopes
     */
    public static function install(array $staged, array $scopes, User $by): object
    {
        self::assertReady();
        $m = $staged['manifest'];
        $id = $m['id'];
        if (self::find($id)) {
            throw new PluginException("Ein Plugin mit der ID «{$id}» ist schon installiert. Neue Versionen auf der Seite des Plugins einspielen.");
        }
        $dir = self::dir($id);
        if (file_exists($dir)) {
            throw new PluginException("Der Ordner plugins/{$id} besteht schon. Bitte zuerst wegräumen.");
        }
        $scopes = array_values(array_intersect($m['scopes'], $scopes));
        [$key, $secret] = self::newCredentials();
        $moved = false;
        try {
            // Erst die Datenbank, dann die Dateien: Scheitert etwas, bleibt das vorbereitete Paket erhalten und lässt sich erneut installieren
            DB::table('core_plugins')->insert([
                'id' => $id, 'name' => $m['name'], 'version' => $m['version'], 'description' => $m['description'] ?: null,
                'manifest' => json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'source_type' => $staged['source']['type'], 'source_repo' => $staged['source']['repo'], 'source_ref' => $staged['source']['ref'],
                'active' => true, 'scopes' => json_encode($scopes), 'api_key_hash' => hash('sha256', $key), 'secret' => Crypt::encryptString($secret),
                'installed_by' => $by->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            PluginPackage::move($staged['root'], $dir);
            $moved = true;
            self::flush();
            $p = self::find($id);
            self::writeKeyFile($p, $key, $secret);
            self::callHook($p, 'install');
        } catch (Throwable $e) {
            DB::table('core_plugins')->where('id', $id)->delete();
            if ($moved) {
                @unlink($dir.'/'.self::KEY_FILE);
                self::forgetCached($dir.'/'.self::KEY_FILE);
                PluginPackage::move($dir, $staged['root']);
            }
            self::flush();
            report($e);
            throw $e instanceof PluginException ? $e : new PluginException('Installation fehlgeschlagen: '.mb_substr($e->getMessage(), 0, 200));
        }
        PluginPackage::discard($staged['token']);
        Audit::log('plugin', $id, 'installed', ['version' => $m['version'], 'source' => self::sourceLabel((object) ['source_type' => $staged['source']['type'], 'source_repo' => $staged['source']['repo'], 'source_ref' => $staged['source']['ref']]).($staged['source']['file'] ? ' ('.$staged['source']['file'].')' : ''), 'scopes' => $scopes], $by->id);
        self::registerPermissions();

        return $p;
    }

    /**
     * Neue Version einspielen: alte Dateien sichern (storage/app/plugin-backup), neue an ihren Platz, Zugangsdaten und «preserve»-Pfade
     * übernehmen, Hook «update» aufrufen. Bei einem Fehler kommt die alte Version zurück.
     *
     * @param  array{token: string, manifest: array<string, mixed>, source: array<string, ?string>, root: string}  $staged
     * @param  list<string>  $scopes  bestätigte Scopes der neuen Version
     */
    public static function update(object $p, array $staged, array $scopes, User $by): object
    {
        self::assertReady();
        $m = $staged['manifest'];
        if ($m['id'] !== $p->id) {
            throw new PluginException("Das Paket gehört zum Plugin «{$m['id']}», nicht zu «{$p->id}».");
        }
        $scopes = array_values(array_intersect($m['scopes'], $scopes));
        $dir = self::dir($p->id);
        $backup = storage_path('app/plugin-backup/'.$p->id.'-'.$p->version.'-'.now()->format('Ymd-His'));
        if (is_dir($dir)) {
            PluginPackage::move($dir, $backup);
        }
        $row = (array) DB::table('core_plugins')->where('id', $p->id)->first();
        try {
            PluginPackage::move($staged['root'], $dir);
            foreach (array_merge([self::KEY_FILE], $m['preserve'], (array) ($p->manifest['preserve'] ?? [])) as $keep) {
                if (file_exists($backup.'/'.$keep)) {
                    PluginPackage::rrmdir($dir.'/'.$keep);
                    if (is_dir($backup.'/'.$keep)) {
                        PluginPackage::copyDir($backup.'/'.$keep, $dir.'/'.$keep);
                    } else {
                        @mkdir(dirname($dir.'/'.$keep), 0775, true);
                        copy($backup.'/'.$keep, $dir.'/'.$keep);
                    }
                }
            }
            DB::table('core_plugins')->where('id', $p->id)->update([
                'name' => $m['name'], 'version' => $m['version'], 'description' => $m['description'] ?: null,
                'manifest' => json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'scopes' => json_encode($scopes),
                'source_type' => $staged['source']['type'], 'source_repo' => $staged['source']['repo'] ?? $p->source_repo, 'source_ref' => $staged['source']['ref'],
                'updated_at' => now(),
            ]);
            self::flush();
            $new = self::find($p->id);
            if (! is_file($dir.'/'.self::KEY_FILE)) {
                self::rotate($new, $by, false);   // Zugangsdaten fehlten im alten Ordner: neu erzeugen
                $new = self::find($p->id);
            }
            self::callHook($new, 'update', ['previous_version' => $p->version]);
        } catch (Throwable $e) {
            if (is_dir($dir)) {
                @unlink($dir.'/'.self::KEY_FILE);
                PluginPackage::move($dir, $staged['root']);   // Paket bleibt für einen neuen Versuch
            }
            if (is_dir($backup)) {
                PluginPackage::move($backup, $dir);
            }
            DB::table('core_plugins')->where('id', $p->id)->update(array_diff_key($row, ['id' => 1]));
            self::flush();
            throw $e instanceof PluginException ? $e : new PluginException('Aktualisierung fehlgeschlagen: '.mb_substr($e->getMessage(), 0, 200));
        }
        PluginPackage::discard($staged['token']);
        self::pruneBackups($p->id);
        Audit::log('plugin', $p->id, 'updated', ['version' => ['from' => $p->version, 'to' => $m['version']], 'scopes' => ['from' => $p->scopes, 'to' => $scopes]], $by->id);
        self::registerPermissions();

        return $new;
    }

    /**
     * Entfernen: Hook «uninstall» (mit keep_data), dann Rechte in Rollen und Matrix, Einstellungen, Aufgaben, Schlüssel und Ordner.
     * Mit $keepData wird der Ordner nach storage/app/plugin-backup verschoben statt gelöscht. Meldet der Hook einen Fehler,
     * bricht das Entfernen ab – ausser mit $force (dann kommt die Meldung als Warnung zurück).
     */
    public static function uninstall(object $p, bool $keepData, bool $force, User $by): ?string
    {
        $warning = null;
        try {
            self::callHook($p, 'uninstall', ['keep_data' => $keepData]);
        } catch (PluginException $e) {
            if (! $force) {
                throw $e;
            }
            $warning = $e->getMessage();
        }
        DB::transaction(function () use ($p) {
            $like = 'plugin.'.$p->id.'.%';
            DB::table('core_role_permissions')->where('permission_key', 'like', $like)->delete();
            DB::table('core_level_grants')->where('key', 'like', $like)->delete();
            DB::table('people_group_grants')->where('key', 'like', $like)->delete();
            DB::table('core_settings')->where('namespace', self::settingsNs($p))->delete();
            ScheduledTasks::forgetPlugin($p->id);
            DB::table('core_plugins')->where('id', $p->id)->delete();
        });
        $dir = self::dir($p->id);
        if (is_dir($dir)) {
            if ($keepData) {
                PluginPackage::move($dir, storage_path('app/plugin-backup/'.$p->id.'-'.$p->version.'-entfernt-'.now()->format('Ymd-His')));
            } else {
                PluginPackage::rrmdir($dir);
            }
        }
        Settings::flush();
        self::flush();
        self::registerPermissions();
        Audit::log('plugin', $p->id, 'uninstalled', ['version' => $p->version, 'keep_data' => $keepData, 'warning' => $warning], $by->id);

        return $warning;
    }

    public static function setActive(object $p, bool $active, User $by): void
    {
        DB::table('core_plugins')->where('id', $p->id)->update(['active' => $active, 'updated_at' => now()]);
        self::flush();
        Audit::log('plugin', $p->id, $active ? 'activated' : 'deactivated', null, $by->id);
    }

    /** Freigegebene Scopes ändern (nur solche, die das Plugin verlangt). @param list<string> $scopes */
    public static function setScopes(object $p, array $scopes, User $by): void
    {
        $scopes = array_values(array_intersect((array) ($p->manifest['scopes'] ?? []), $scopes));
        if ($scopes === $p->scopes) {
            return;
        }
        DB::table('core_plugins')->where('id', $p->id)->update(['scopes' => json_encode($scopes), 'updated_at' => now()]);
        self::flush();
        Audit::log('plugin', $p->id, 'scopes_changed', ['scopes' => ['from' => $p->scopes, 'to' => $scopes]], $by->id);
    }

    /** Neuen API-Schlüssel und neues Geheimnis erzeugen und in plugins/<id>/easychurch.key.php ablegen (der alte Schlüssel gilt sofort nicht mehr). */
    public static function rotate(object $p, User $by, bool $log = true): void
    {
        [$key, $secret] = self::newCredentials();
        $old = DB::table('core_plugins')->where('id', $p->id)->first(['api_key_hash', 'secret']);
        DB::table('core_plugins')->where('id', $p->id)->update(['api_key_hash' => hash('sha256', $key), 'secret' => Crypt::encryptString($secret), 'updated_at' => now()]);
        self::flush();
        try {
            self::writeKeyFile(self::find($p->id), $key, $secret);
        } catch (Throwable $e) {
            DB::table('core_plugins')->where('id', $p->id)->update((array) $old);
            self::flush();
            throw $e;
        }
        if ($log) {
            Audit::log('plugin', $p->id, 'keys_rotated', null, $by->id);
        }
    }

    /**
     * Repository, aus dem sich das Plugin aktualisieren lässt: seine Quelle, bei einer ZIP-Installation die offizielle Quelle
     * mit derselben Plugin-ID (PluginCatalog), sonst null.
     */
    public static function updateRepo(object $p): ?string
    {
        return $p->source_type === 'git' && $p->source_repo ? $p->source_repo : PluginCatalog::repoFor($p->id);
    }

    /** Neuestes Release auf GitHub nachsehen (Quelle des Plugins oder offizielle Quelle). Ergebnis in core_plugins.latest_*. */
    public static function checkLatest(object $p): void
    {
        if (! $repo = self::updateRepo($p)) {
            return;
        }
        try {
            $rel = PluginPackage::latestRelease($repo);
            $data = ['latest_version' => $rel ? ltrim((string) ($rel['tag_name'] ?? ''), 'vV') ?: null : null, 'latest_error' => $rel ? null : 'Noch kein Release im Repository.'];
        } catch (PluginException $e) {
            $data = ['latest_error' => mb_substr($e->getMessage(), 0, 250)];
        }
        DB::table('core_plugins')->where('id', $p->id)->update($data + ['latest_checked_at' => now()]);
        self::flush();
    }

    public static function updateAvailable(object $p): ?string
    {
        return $p->latest_version && version_compare(ltrim($p->latest_version, 'vV'), ltrim($p->version, 'vV'), '>') ? $p->latest_version : null;
    }

    public static function sourceLabel(object $p): string
    {
        return $p->source_type === 'git' ? 'GitHub '.$p->source_repo.($p->source_ref ? ' @ '.$p->source_ref : '') : 'ZIP-Datei';
    }

    // --- Hooks und Zugangsdaten --------------------------------------------------------------------------------------------

    /**
     * Hook des Plugins per HTTP-POST aufrufen (JSON). Signatur: X-Easychurch-Signature = sha256=HMAC(Zeitstempel + "." + Inhalt, Geheimnis),
     * Zeitstempel in X-Easychurch-Timestamp. Antwort 2xx = in Ordnung.
     *
     * @param  array<string, mixed>  $extra
     */
    public static function callHook(object $p, string $event, array $extra = []): void
    {
        if ($path = $p->manifest['hooks'][$event] ?? null) {
            self::post($p, $event, "Hook «{$event}»", $path, $extra, 60);
        }
    }

    /**
     * Geplante Aufgabe des Plugins ausführen (Manifest «tasks»): gleicher Aufruf wie ein Hook, Ereignis «task», mit «task» = Schlüssel der Aufgabe.
     *
     * @param  array<string, mixed>  $task
     * @return string Meldung des Plugins
     */
    public static function runTask(object $p, array $task): string
    {
        $res = self::post($p, 'task', 'Das Plugin', $task['path'], ['task' => $task['key']], $task['minutes'] * 60);
        $lines = array_filter(is_array($res->json('messages')) ? $res->json('messages') : [$res->json('message')], 'is_string');

        return implode("\n", $lines);
    }

    /** @param  array<string, mixed>  $extra */
    private static function post(object $p, string $event, string $label, string $path, array $extra, int $timeout): Response
    {
        self::refreshAddress($p);
        $body = json_encode([
            'event' => $event, 'plugin' => $p->id, 'version' => $p->version, 'api_version' => self::API_VERSION,
            'portal' => ['name' => Settings::congregationName(), 'url' => url('/'), 'api_url' => self::apiUrl(), 'app_url' => route('apps.show', $p->id)],
        ] + $extra, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ts = (string) time();
        try {
            $res = Http::timeout($timeout)->withHeaders([
                'Accept' => 'application/json', 'User-Agent' => 'easychurch-plugins', 'X-Easychurch-Event' => $event, 'X-Easychurch-Timestamp' => $ts,
                'X-Easychurch-Signature' => 'sha256='.hash_hmac('sha256', $ts.'.'.$body, self::secret($p)),
            ])->withBody($body, 'application/json')->post(self::baseUrl($p).'/'.$path);
        } catch (Throwable $e) {
            throw new PluginException("{$label} nicht erreichbar: ".mb_substr($e->getMessage(), 0, 160));
        }
        if (! $res->successful()) {
            $list = $res->json('messages');
            $msg = trim((string) ($res->json('error') ?? $res->json('message') ?? (is_array($list) ? implode(' ', array_filter($list, 'is_string')) : strip_tags($res->body()))));
            throw new PluginException("{$label} meldet einen Fehler (Status {$res->status()})".($msg !== '' ? ': '.mb_substr($msg, 0, 200) : '.'));
        }

        return $res;
    }

    /** @return array{0: string, 1: string} API-Schlüssel und Geheimnis */
    private static function newCredentials(): array
    {
        return ['ecp_'.Str::random(48), Str::random(64)];
    }

    /**
     * Die Zugangsdaten enthalten die Adresse des Portals. Liegt easychurch inzwischen in einem anderen Ordner (oder direkt auf der
     * Hauptadresse), wird sie nachgeführt; Schlüssel und Geheimnis bleiben. Verglichen wird nur der Pfad: Der Servername einer Anfrage ist
     * frei wählbar und darf nie bestimmen, wohin ein Plugin seinen Schlüssel schickt. Er kommt aus APP_URL oder bleibt, wie er war.
     */
    public static function refreshAddress(object $p): void
    {
        // Auf der Konsole (geplante Aufgaben) gibt es keine aufgerufene Adresse, nur APP_URL; ist sie veraltet, ginge die richtige verloren
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return;
        }
        $file = self::dir($p->id).'/'.self::KEY_FILE;
        if (! is_file($file)) {
            return;
        }
        self::forgetCached($file);
        $data = require $file;
        if (! is_array($data) || empty($data['api_key']) || empty($data['secret']) || empty($data['portal_url'])) {
            return;
        }
        $pathOf = fn (string $url): string => rtrim((string) parse_url($url, PHP_URL_PATH), '/');
        $old = rtrim((string) $data['portal_url'], '/');
        $path = $pathOf(url('/'));
        if ($pathOf($old) === $path) {
            return;
        }
        $configured = rtrim((string) config('app.url'), '/');
        if ($pathOf($configured) === $path) {
            $portal = $configured;
        } elseif (parse_url($old, PHP_URL_HOST) === parse_url(url('/'), PHP_URL_HOST)) {
            $portal = substr($old, 0, strlen($old) - strlen($pathOf($old))).$path;
        } else {
            return;   // Anderer Server und APP_URL noch nicht angepasst: nicht raten
        }
        try {
            self::writeKeyFile($p, (string) $data['api_key'], (string) $data['secret'], $portal);
        } catch (PluginException $e) {
            report($e);
        }
    }

    private static function writeKeyFile(object $p, string $key, string $secret, ?string $portal = null): void
    {
        $portal ??= url('/');
        $data = [
            'plugin' => $p->id, 'api_version' => self::API_VERSION, 'portal_url' => $portal, 'api_url' => $portal.'/api/plugin/v'.self::API_VERSION,
            'app_url' => $portal.'/apps/'.$p->id,
            'api_key' => $key, 'secret' => $secret,
        ];
        $file = self::dir($p->id).'/'.self::KEY_FILE;
        $php = "<?php\n// Von easychurch erzeugt: Zugangsdaten dieses Plugins zur Plugin-API. Nicht weitergeben, nicht ins Repository.\nreturn ".var_export($data, true).";\n";
        if (@file_put_contents($file, $php, LOCK_EX) === false) {
            throw new PluginException('Zugangsdaten können nicht nach plugins/'.$p->id.'/'.self::KEY_FILE.' geschrieben werden (Schreibrechte?).');
        }
        @chmod($file, 0640);
        // Der Server merkt sich PHP-Dateien (OPcache). Ohne das liest das Plugin beim Hook womöglich noch die alten Zugangsdaten
        // eines früheren Versuchs und lehnt die Signatur ab.
        self::forgetCached($file);
    }

    private static function forgetCached(string $file): void
    {
        clearstatcache(true, $file);
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }

    private static function pruneBackups(string $id): void
    {
        $all = glob(storage_path('app/plugin-backup/'.$id.'-*'), GLOB_ONLYDIR) ?: [];
        usort($all, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice(array_values(array_filter($all, fn ($d) => ! str_contains($d, '-entfernt-'))), 3) as $old) {
            PluginPackage::rrmdir($old);
        }
    }
}
