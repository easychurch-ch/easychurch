<?php
/**
 * easychurch-installer.php – Einzeldatei-Installer.
 *
 * Diese Datei in den Ordner legen, in dem easychurch laufen soll (z. B. /volume1/web/easychurch/), im Browser aufrufen
 * und die Schritte nacheinander durchgehen:
 *   1. Voraussetzungen prüfen, Datenbank und Datenbank-Benutzer einrichten
 *   2. Neuestes Release von GitHub laden, prüfen und auslegen
 *   3. Konfiguration (Name, Administrator, Adresse), Datenbank aufbauen
 * Am Ende löscht sich der Installer selbst.
 *
 * Lange Schritte laufen in vielen kurzen Anfragen mit Balken und Konsole, damit kein Zeitlimit von Webserver oder Proxy greift.
 *
 * Sicherheit: Der Zugang ist durch einen Schlüssel geschützt, der beim ersten Aufruf in die Datei
 * easychurch-installer.key.php geschrieben wird (nur im Dateisystem lesbar, nicht über das Web).
 * Das Datenbank-Root-Passwort wird nur für Schritt 1 verwendet und nirgends gespeichert.
 *
 * Diese Datei wird aus installer/src/ erzeugt (php installer/build.php). Änderungen bitte dort machen.
 */

declare(strict_types=1);

const EC_TOOL = 'Installer';
const EC_HEADLINE = 'easychurch installieren';
const EC_SUB = 'Gemeindeverwaltung – Installation in wenigen Schritten';
const EC_STEPS = [1 => 'Datenbank', 2 => 'Dateien', 3 => 'Konfiguration', 4 => 'Fertig'];
const EC_DEFAULT_REPO = 'easychurch-ch/easychurch';
const EC_KEY_FILE = 'easychurch-installer.key.php';

$dir = __DIR__;
@set_time_limit(0);
@ini_set('display_errors', '0');
@ini_set('memory_limit', '512M');
if (! @session_start()) {
    @session_save_path(sys_get_temp_dir());
    session_start();
}
$S = &$_SESSION['ec'];
$S = $S ?? [];

// @@COMMON@@

register_task_shutdown();

// ------------------------------------------------------------------ Installer-Funktionen

function self_delete(string $dir): void
{
    @unlink($dir.'/'.EC_KEY_FILE);
    // Die Bootstrap-Datei index.php (nur wenn sie wirklich die von easychurch ist) wird nicht mehr gebraucht
    $boot = $dir.'/index.php';
    if (is_file($boot) && str_contains((string) file_get_contents($boot), "const EC_BOOTSTRAP = 'easychurch-bootstrap'")) {
        @unlink($boot);
    }
    @unlink(__FILE__);
}

/**
 * Vorhandene Konfiguration im Ordner: die .env, bei älteren Installationen zusätzlich easychurch.cnf. Diese Dateien werden nie
 * überschrieben: der Installer übernimmt ihre Werte und lässt sie unverändert (ebenso .kooldb.cnf).
 * Eine .env ohne Schlüssel und ohne Datenbank-Passwort (zum Beispiel eine Kopie von .env.example) gilt als nicht eingerichtet.
 *
 * @return array{db:array,name:string,admin:string,has_admin_password:bool,url:string,has_key:bool,kool:bool,legacy:bool,repo:string,token:string}|null
 */
function existing_config(string $dir): ?array
{
    if (! is_file($dir.'/.env')) {
        return null;
    }
    $env = env_read($dir.'/.env');
    $legacy = is_file($dir.'/easychurch.cnf');
    $cnf = $legacy ? @parse_ini_file($dir.'/easychurch.cnf', true, INI_SCANNER_RAW) : null;
    $pick = function (string $envKey, string $sec, string $key, string $default = '') use ($env, $cnf): string {
        if (($env[$envKey] ?? '') !== '') {
            return $env[$envKey];
        }
        $v = is_array($cnf) ? trim((string) ($cnf[$sec][$key] ?? ''), " \t\"'") : '';

        return $v !== '' ? $v : $default;
    };
    $db = ['host' => $pick('DB_HOST', 'database', 'host', '127.0.0.1'), 'port' => (int) $pick('DB_PORT', 'database', 'port', '3306'),
        'name' => $pick('DB_DATABASE', 'database', 'name'), 'user' => $pick('DB_USERNAME', 'database', 'user'), 'pass' => $pick('DB_PASSWORD', 'database', 'password')];
    $key = (string) ($env['APP_KEY'] ?? '');
    $hasKey = str_starts_with($key, 'base64:') && strlen($key) > 20;
    if ($db['name'] === '' || $db['user'] === '' || (! $hasKey && $db['pass'] === '')) {
        return null;
    }

    return [
        'db' => $db, 'name' => $pick('EASYCHURCH_SITE_NAME', 'site', 'name'), 'admin' => $pick('EASYCHURCH_ADMIN_USER', 'site', 'admin_user', 'root'),
        'has_admin_password' => $pick('EASYCHURCH_ADMIN_PASSWORD', 'site', 'admin_password') !== '', 'url' => rtrim((string) ($env['APP_URL'] ?? ''), '/'),
        'has_key' => $hasKey, 'kool' => is_file($dir.'/.kooldb.cnf'), 'legacy' => $legacy,
        'repo' => $pick('EASYCHURCH_UPDATE_REPO', 'update', 'repo'), 'token' => $pick('EASYCHURCH_UPDATE_TOKEN', 'update', 'token'),
    ];
}
/** Alle Tabellen (und Ansichten) der Datenbank löschen, die Datenbank selbst bleibt – dafür braucht es kein Root-Recht. @return int Anzahl */
function drop_all_tables(PDO $pdo, string $db): int
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    $n = 0;
    foreach ($pdo->query('SELECT table_name, table_type FROM information_schema.tables WHERE table_schema = '.$pdo->quote($db))->fetchAll(PDO::FETCH_NUM) as [$name, $type]) {
        $pdo->exec(($type === 'VIEW' ? 'DROP VIEW ' : 'DROP TABLE ').'`'.str_replace('`', '``', (string) $name).'`');
        $n++;
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

    return $n;
}

/** Anzahl Tabellen der Datenbank mit den Zugangsdaten $d, oder Fehlertext. @return int|string */
function count_tables(array $d): int|string
{
    try {
        $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);

        return (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '.$pdo->quote($d['name']))->fetchColumn();
    } catch (Throwable $e) {
        return mb_substr($e->getMessage(), 0, 200);
    }
}

function requirements(string $dir): array
{
    $r = [];
    $r[] = ['PHP 8.2 oder neuer', PHP_VERSION_ID >= 80200, PHP_VERSION, true];
    foreach (['pdo_mysql', 'mbstring', 'openssl', 'ctype', 'tokenizer', 'json', 'fileinfo', 'dom', 'curl', 'zip', 'iconv'] as $ext) {
        $r[] = ['PHP-Erweiterung '.$ext, extension_loaded($ext), extension_loaded($ext) ? 'vorhanden' : 'fehlt – im PHP-Profil aktivieren', true];
    }
    foreach (['intl' => 'Datums-/Zahlenformate', 'gd' => 'Bilder'] as $ext => $why) {
        $r[] = ['PHP-Erweiterung '.$ext.' (empfohlen: '.$why.')', extension_loaded($ext), extension_loaded($ext) ? 'vorhanden' : 'fehlt (nicht zwingend)', false];
    }
    $r[] = ['Ordner beschreibbar', is_writable($dir), $dir, true];
    $free = @disk_free_space($dir);
    $r[] = ['Freier Speicher (mind. 300 MB)', $free === false || $free > 300 * 1024 * 1024, $free === false ? 'unbekannt' : round($free / 1048576).' MB frei', true];
    $web = strtolower((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''));
    $r[] = ['Webserver Apache (für die mitgelieferte .htaccess)', str_contains($web, 'apache') || str_contains($web, 'litespeed') || str_contains($web, 'development'), $_SERVER['SERVER_SOFTWARE'] ?? 'unbekannt', false];

    return $r;
}

/** Folgen von Aufgaben: Überschrift, Schritt, Aufgaben (Name, Beschriftung, Gewicht). */
function runner_def(string $kind): array
{
    return match ($kind) {
        'files' => ['Dateien werden geladen', 2, [['fetch', 'Release ermitteln', 3], ['download', 'Release herunterladen', 45], ['verify', 'Prüfsumme prüfen', 4], ['extract', 'Dateien auslegen', 44], ['finalize', 'Abschliessen', 1]]],
        default => ['Einrichtung läuft', 3, [['migrate', 'Datenbank aufbauen', 80], ['admin', 'Administrator anlegen', 5], ['write', 'Konfiguration schreiben', 15]]],
    };
}

/** Anwendung im selben Prozess starten, mit den Werten aus der Sitzung (noch ohne .env). */
function boot_app(string $dir, array $S): Illuminate\Contracts\Console\Kernel
{
    $d = $S['db'] ?? null;
    $c = $S['cfg'] ?? null;
    if (! $d || ! $c || ! is_file($dir.'/vendor/autoload.php')) {
        throw new RuntimeException('Die Angaben aus den vorigen Schritten sind nicht mehr vorhanden (Sitzung abgelaufen oder Dateien fehlen). Bitte ab Schritt 1 wiederholen.');
    }
    if (! empty($c['existing'])) {
        // Vorhandene .env (und easychurch.cnf): Laravel liest sie selbst. Nur ein neu eingegebenes Administrator-Passwort kommt dazu.
        if (! empty($c['hash'])) {
            put_env('EASYCHURCH_ADMIN_USER', $c['admin']);
            put_env('EASYCHURCH_ADMIN_PASSWORD', $c['hash']);
        }
    } else {
        foreach (['DB_CONNECTION' => 'mysql', 'DB_HOST' => $d['host'], 'DB_PORT' => (string) $d['port'], 'DB_DATABASE' => $d['name'], 'DB_USERNAME' => $d['user'], 'DB_PASSWORD' => $d['pass'],
            'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_URL' => $c['url'], 'APP_KEY' => $c['key'],
            'EASYCHURCH_ADMIN_USER' => $c['admin'], 'EASYCHURCH_ADMIN_PASSWORD' => $c['hash'], 'EASYCHURCH_SITE_NAME' => $c['name']] as $k => $v) {
            put_env($k, $v);
        }
    }
    chdir($dir);
    require_once $dir.'/vendor/autoload.php';
    $GLOBALS['ec_app'] = $app = require $dir.'/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    return $kernel;
}

/** Ausgabe von Artisan-Befehlen zeilenweise in die Konsole der Seite. */
function line_output(): Symfony\Component\Console\Output\Output
{
    return new class extends Symfony\Component\Console\Output\Output
    {
        private string $buf = '';

        /** Laravel schreibt eine Migration in zwei Teilen (Name …, dann Zeit und DONE): erst bei Zeilenende melden. */
        protected function doWrite(string $message, bool $newline): void
        {
            $this->buf .= $message;
            if (! $newline) {
                return;
            }
            foreach (preg_split('/\R/', (string) preg_replace('/\e\[[0-9;]*m/', '', strip_tags($this->buf))) as $line) {
                $line = trim((string) preg_replace('/\s*\.{3,}\s*/', '  ', $line));
                if ($line !== '') {
                    tlog($line, str_ends_with($line, 'DONE') ? 'ok' : (str_ends_with($line, 'FAIL') ? 'bad' : ''));
                }
            }
            $this->buf = '';
        }
    };
}

function run_install_task(string $task, string $dir, array &$S): never
{
    $GLOBALS['ec_in_task'] = true;
    $tmp = $dir.'/easychurch-download.tmp';
    try {
        switch ($task) {
            case 'fetch':
                [$rel, $e] = latest_release((string) ($S['repo'] ?? EC_DEFAULT_REPO), ($S['token'] ?? '') ?: null);
                if ($e) {
                    task_fail($e);
                }
                if (! $rel['sha']) {
                    task_fail('Das Release enthält keine Prüfsumme (.sha256).');
                }
                [$ss, $sb] = http_get($rel['sha'], ($S['token'] ?? '') ?: null, 'application/octet-stream');
                $want = strtolower(substr(trim($sb), 0, 64));
                if ($ss !== 200 || ! preg_match('/^[0-9a-f]{64}$/', $want)) {
                    task_fail('Die Prüfsumme konnte nicht gelesen werden (Status '.$ss.').');
                }
                if (($S['rel']['version'] ?? null) !== $rel['version']) {   // neue Version: Fortschritt verwerfen
                    @unlink($tmp);
                    $S['ex_i'] = 0;
                    $S['dl_stall'] = 0;
                }
                $S['rel'] = $rel + ['sha256' => $want];
                tlog('Version '.$rel['version'].' gefunden ('.($rel['size'] ? round($rel['size'] / 1048576, 1).' MB' : 'Grösse unbekannt').')', 'ok');
                task_ok(100, true);

            case 'download':
                $rel = $S['rel'] ?? task_fail('Release unbekannt – bitte «Erneut versuchen».');
                $size = (int) $rel['size'];
                $have = is_file($tmp) ? (int) filesize($tmp) : 0;
                if ($size > 0 && $have >= $size) {
                    task_ok(100, true);
                }
                $r = http_download($rel['zip'], ($S['token'] ?? '') ?: null, $tmp, $have, budget());
                if ($r['status'] >= 400) {
                    task_fail('Download fehlgeschlagen (Status '.$r['status'].').');
                }
                if ($r['errno'] !== 0 && $r['errno'] !== 28) {   // 28 = Zeitbudget dieser Anfrage abgelaufen: normal, die nächste Anfrage macht weiter
                    task_fail('Download unterbrochen: '.$r['error']);
                }
                $now = $r['size'];
                $S['dl_stall'] = $now <= $have ? ($S['dl_stall'] ?? 0) + 1 : 0;
                if (($S['dl_stall'] ?? 0) >= 4) {
                    task_fail('Der Download kommt nicht voran (Status '.$r['status'].').');
                }
                $done = $size > 0 ? $now >= $size : $r['errno'] === 0;
                tlog(sprintf('%.1f%s MB heruntergeladen', $now / 1048576, $size ? ' von '.sprintf('%.1f', $size / 1048576) : ''));
                task_ok($size ? 100 * $now / $size : ($done ? 100 : 50), $done);

            case 'verify':
                if (! is_file($tmp)) {
                    task_fail('Das heruntergeladene Archiv fehlt – bitte «Erneut versuchen».');
                }
                if (! hash_equals((string) ($S['rel']['sha256'] ?? ''), hash_file('sha256', $tmp))) {
                    @unlink($tmp);
                    $S['ex_i'] = 0;
                    task_fail('Die Prüfsumme stimmt nicht – der Download war beschädigt. «Erneut versuchen» lädt die Datei neu.');
                }
                tlog('Prüfsumme stimmt überein.', 'ok');
                task_ok(100, true);

            case 'extract':
                $i = (int) ($S['ex_i'] ?? 0);
                $total = 0;
                if ($err = extract_batch($tmp, $dir, $i, microtime(true) + budget(), $total)) {
                    task_fail($err);
                }
                $S['ex_i'] = $i;
                $done = $i >= $total;
                if ($done) {
                    @unlink($tmp);
                    foreach (['storage/logs', 'storage/app/backups', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'bootstrap/cache', 'public/uploads'] as $d) {
                        @mkdir($dir.'/'.$d, 0775, true);
                        @chmod($dir.'/'.$d, 0775);
                    }
                }
                tlog($i.' von '.$total.' Dateien ausgelegt');
                task_ok(100 * $i / max(1, $total), $done);

            case 'finalize':
                $S['version'] = $S['rel']['version'] ?? '';
                $S['step'] = 3;
                $S['runner'] = null;
                tlog('Version '.$S['version'].' ist ausgelegt.', 'ok');
                task_ok(100, true);

            case 'migrate':
                $deadline = microtime(true) + budget();
                $kernel = boot_app($dir, $S);
                $files = glob($dir.'/database/migrations/*.php') ?: [];
                sort($files);
                $names = array_map(fn ($f) => basename($f, '.php'), $files);
                $db = $GLOBALS['ec_app']->make('db')->connection();
                $ran = $db->getSchemaBuilder()->hasTable('migrations') ? $db->table('migrations')->pluck('migration')->all() : [];
                $pending = array_values(array_diff($names, $ran));
                $total = max(1, count($names));
                $out = line_output();
                $n = 0;
                foreach ($pending as $name) {
                    if ($n > 0 && microtime(true) > $deadline) {
                        break;
                    }
                    if ($kernel->call('migrate', ['--force' => true, '--path' => 'database/migrations/'.$name.'.php'], $out) !== 0) {
                        task_fail('Die Datenbank konnte nicht aufgebaut werden (siehe Ausgabe oben).');
                    }
                    $n++;
                }
                $left = count($pending) - $n;
                task_ok(100 * ($total - $left) / $total, $left === 0, 'Datenbank aufbauen: '.($total - $left).' von '.$total);

            case 'admin':
                $kernel = boot_app($dir, $S);
                $kernel->call('easychurch:setup', [], $out = line_output());
                $db = $GLOBALS['ec_app']->make('db')->connection();
                if ($db->table('users')->where('is_local', 1)->count() === 0) {
                    task_fail('Es gibt noch keinen Administrator: In der .env steht kein EASYCHURCH_ADMIN_PASSWORD für «'.$S['cfg']['admin'].'». Bitte mit «← Zurück» ein Passwort eingeben.');
                }
                tlog('Administrator «'.$S['cfg']['admin'].'» ist vorhanden.', 'ok');
                // Name der Gemeinde: als Einstellung in der Datenbank (nur wenn dort noch keiner steht)
                $nm = (string) ($S['cfg']['name'] ?? '');
                if ($nm !== '' && ! $db->table('core_settings')->where(['namespace' => 'core', 'key' => 'congregation_name'])->exists()) {
                    $now = date('Y-m-d H:i:s');
                    $db->table('core_settings')->insert(['namespace' => 'core', 'key' => 'congregation_name', 'value' => json_encode($nm, JSON_UNESCAPED_UNICODE), 'created_at' => $now, 'updated_at' => $now]);
                    tlog('Name der Gemeinde «'.$nm.'» gespeichert.', 'ok');
                }
                task_ok(100, true);

            case 'write':
                $c = $S['cfg'];
                $d = $S['db'];
                $envFile = $dir.'/.env';
                $cur = env_read($envFile);
                $hasKey = str_starts_with((string) ($cur['APP_KEY'] ?? ''), 'base64:') && strlen((string) $cur['APP_KEY']) > 20;
                if (! empty($c['existing'])) {   // vorhandene Konfiguration: nie überschreiben, höchstens einen fehlenden Schlüssel ergänzen
                    if (! $hasKey) {
                        $text = set_env_line((string) file_get_contents($envFile), 'APP_KEY', 'base64:'.base64_encode(random_bytes(32)));
                        if (@file_put_contents($envFile.'.tmp', $text) === false || ! @rename($envFile.'.tmp', $envFile)) {
                            @unlink($envFile.'.tmp');
                            task_fail('In der vorhandenen .env fehlt der Anwendungsschlüssel (APP_KEY) und die Datei lässt sich nicht ergänzen. Bitte eine Zeile APP_KEY=base64:… eintragen.');
                        }
                        tlog('In der .env fehlte der Anwendungsschlüssel (APP_KEY); er wurde ergänzt. Alles andere blieb unverändert.', 'warn');
                    } else {
                        tlog('Die vorhandene .env bleibt unverändert.', 'ok');
                    }
                    if (is_file($dir.'/easychurch.cnf')) {
                        tlog('easychurch.cnf (älteres Format) bleibt unverändert; der Updater übernimmt sie später in die .env.', 'ok');
                    }
                    if (is_file($dir.'/.kooldb.cnf')) {
                        tlog('.kooldb.cnf bleibt unverändert.', 'ok');
                    }
                } else {
                    // Neu einrichten: die .env aus der Vorlage (oder eine noch leere .env) füllen; alle anderen Zeilen bleiben. Ein vorhandener Schlüssel bleibt.
                    $text = is_file($envFile) ? (string) file_get_contents($envFile) : (is_file($dir.'/.env.example') ? (string) file_get_contents($dir.'/.env.example') : '');
                    foreach (['APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_URL' => $c['url'], 'APP_KEY' => $hasKey ? $cur['APP_KEY'] : $c['key'], 'LOG_LEVEL' => 'warning',
                        'DB_CONNECTION' => 'mysql', 'DB_HOST' => $d['host'], 'DB_PORT' => (string) $d['port'], 'DB_DATABASE' => $d['name'], 'DB_USERNAME' => $d['user'], 'DB_PASSWORD' => $d['pass'],
                        'EASYCHURCH_ADMIN_USER' => $c['admin'], 'EASYCHURCH_UPDATE_REPO' => (string) ($S['repo'] ?? EC_DEFAULT_REPO), 'EASYCHURCH_UPDATE_TOKEN' => (string) ($S['token'] ?? '')] as $k => $v) {
                        $text = set_env_line($text, $k, $v);   // das Administrator-Passwort steht bewusst nicht in der .env (es ist schon gehasht in der Datenbank)
                    }
                    if (@file_put_contents($envFile.'.tmp', $text) === false || ! @rename($envFile.'.tmp', $envFile)) {
                        @unlink($envFile.'.tmp');
                        task_fail("Die Datei .env konnte nicht geschrieben werden (Schreibrechte im Ordner {$dir}?). Die Datenbank ist aber fertig aufgebaut.");
                    }
                    tlog('.env geschrieben.', 'ok');
                }
                $S['app_url'] = ($c['url'] ?? '') ?: app_url_guess();
                $S['admin_user'] = $c['admin'];
                $S['done'] = true;
                $S['step'] = 4;
                $S['runner'] = null;
                unset($S['cfg']['hash']);
                task_ok(100, true);

            default:
                task_fail('Unbekannte Aufgabe: '.$task);
        }
    } catch (Throwable $e) {
        task_fail($e->getMessage());
    }
}

/**
 * Prüft die fertige Installation ausdrücklich nach.
 *
 * @return list<array{0:string,1:string,2:string}> Bezeichnung, Zustand (ok|warn|bad), Detail
 */
function verify_install(string $dir, string $url): array
{
    $r = [];

    // .env
    $envFile = $dir.'/.env';
    if (! is_file($envFile)) {
        $r[] = ['Datei .env', 'bad', 'fehlt'];
    } elseif (! is_readable($envFile)) {
        $r[] = ['Datei .env', 'bad', 'vorhanden, aber nicht lesbar (Rechte)'];
    } else {
        $key = (string) (env_read($envFile)['APP_KEY'] ?? '');
        $hasKey = str_starts_with($key, 'base64:') && strlen($key) > 20;
        $r[] = ['Datei .env', $hasKey ? 'ok' : 'bad', $hasKey ? 'vorhanden, lesbar, Schlüssel gesetzt' : 'vorhanden, aber APP_KEY fehlt oder ist leer'];
    }

    // Datenbank-Zugang (so wie die Anwendung ihn später liest) und Datenbank
    $ec = existing_config($dir);
    $viaEnv = ($env = env_read($envFile))['DB_DATABASE'] ?? '';
    if (! $ec) {
        $r[] = ['Datenbank-Zugang', 'bad', 'fehlt: DB_DATABASE, DB_USERNAME (und DB_PASSWORD) in der .env eintragen'];
    } else {
        $r[] = ['Datenbank-Zugang', 'ok', $viaEnv !== '' ? 'in der .env eingetragen' : 'noch in easychurch.cnf (älteres Format; der Updater übernimmt es in die .env)'];
        $c = $ec['db'];
        try {
            $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
            $tables = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '.$pdo->quote($c['name']))->fetchColumn();
            $admins = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_local = 1')->fetchColumn();
            $r[] = ['Datenbank', ($tables > 20 && $admins > 0) ? 'ok' : 'bad', "{$tables} Tabellen, ".($admins > 0 ? 'Administrator angelegt' : 'Administrator fehlt')];
        } catch (Throwable $e) {
            $r[] = ['Datenbank', 'bad', mb_substr($e->getMessage(), 0, 200)];
        }
    }
    // Webseite tatsächlich aufrufen
    [$st, , $cerr] = http_get($url.'/login', null, 'text/html', null, 10);
    if ($st >= 200 && $st < 400) {
        $r[] = ['Webseite aufrufen ('.$url.'/login)', 'ok', 'antwortet mit Status '.$st];
    } elseif ($st === 0) {
        $r[] = ['Webseite aufrufen ('.$url.'/login)', 'warn', 'vom Server aus nicht erreichbar ('.($cerr ?: 'keine Antwort').'). Bitte selbst im Browser öffnen.'];
    } else {
        $tail = log_tail($dir);
        $r[] = ['Webseite aufrufen ('.$url.'/login)', 'bad', 'Status '.$st.($tail !== '' ? " – Fehler aus storage/logs/laravel.log:\n".$tail : ' (kein Eintrag in storage/logs/laravel.log; ist storage/ beschreibbar?)')];
    }

    // Konfigurationsdateien dürfen nicht abrufbar sein
    $exposed = [];
    $unchecked = 0;
    foreach (array_merge(['.env', 'vendor/autoload.php'], is_file($dir.'/easychurch.cnf') ? ['easychurch.cnf'] : []) as $f) {
        [$s2, $b2] = http_get($url.'/'.$f, null, '*/*', null, 5);
        if ($s2 === 200 && $b2 !== '') {
            $exposed[] = $f;
        } elseif ($s2 === 0) {
            $unchecked++;
        }
    }
    if ($exposed) {
        $r[] = ['Konfiguration aus dem Web geschützt', 'bad', 'ABRUFBAR: '.implode(', ', $exposed).'. Der Webserver muss auf den Ordner public/ zeigen oder die mitgelieferte .htaccess (Apache) auswerten.'];
    } else {
        $r[] = ['Konfiguration aus dem Web geschützt', $unchecked ? 'warn' : 'ok', $unchecked ? 'nicht prüfbar – bitte im Browser '.$url.'/.env öffnen: es muss ein Fehler (403/404) erscheinen' : 'Konfigurationsdateien und vendor/ sind nicht abrufbar'];
    }

    return $r;
}

// ------------------------------------------------------------------ Schutz

$keyFile = $dir.'/'.EC_KEY_FILE;
if (! is_file($keyFile)) {
    $k = bin2hex(random_bytes(12));
    if (@file_put_contents($keyFile, "<?php /* easychurch Installer-Schlüssel */\nreturn '{$k}';\n") === false) {
        page('Ordner nicht beschreibbar', 0, '<div class="card"><h2>Der Ordner ist nicht beschreibbar</h2><p>Der Webserver-Benutzer muss in <code>'.h($dir).'</code> Dateien anlegen dürfen. Bitte die Rechte anpassen (Synology: Ordner-Eigenschaften → Berechtigungen → Benutzer <code>http</code> Schreiben erlauben) und die Seite neu laden.</p></div>');
    }
}
$expectedKey = (string) (include $keyFile);

// Der Fortschritt in der Sitzung gehört zu genau diesem Lauf (= dieser Schlüsseldatei). Stammt er von einem früheren Versuch,
// wird alles verworfen, auch die Anmeldung: Ein neuer Lauf beginnt immer bei null und verlangt den Schlüssel.
if (($S['run'] ?? null) !== hash('sha256', $expectedKey)) {
    $S = ['run' => hash('sha256', $expectedKey)];
}

if (empty($S['auth'])) {
    $e = null;
    if (($_POST['action'] ?? '') === 'auth') {
        if (hash_equals($expectedKey, trim((string) ($_POST['key'] ?? '')))) {
            $S['auth'] = true;
            redirect($_SERVER['SCRIPT_NAME']);
        }
        $e = 'Der Schlüssel stimmt nicht.';
    }
    if (isset($_POST['task'])) {
        task_reply(['ok' => false, 'error' => 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden und den Schlüssel erneut eingeben.']);
    }
    page('Anmelden', 0, '<div class="card"><h2>Zugang zum Installer</h2><p>Damit nicht Unbefugte easychurch auf deinem Server einrichten können, ist der Installer geschützt.</p>'
        .'<p>Öffne die Datei <code>'.h(EC_KEY_FILE).'</code> in diesem Ordner (Synology: File Station → Ordner → Datei herunterladen/anzeigen, oder per SSH) und trage den Schlüssel ein, der darin steht.</p>'
        .err_box($e).form_open('auth').'<label>Schlüssel</label><input type="text" name="key" autocomplete="off" autofocus><button class="btn">Weiter</button></form></div>');
}

// ------------------------------------------------------------------ Aufgaben (kurze Anfragen) und Schritte

$error = null;
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && ! hash_equals(csrf(), (string) ($_POST['csrf'] ?? ''))) {
    if (isset($_POST['task'])) {
        task_reply(['ok' => false, 'error' => 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.']);
    }
    $post = false;
    $error = 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.';
}
if ($post && isset($_POST['task'])) {
    run_install_task((string) $_POST['task'], $dir, $S);
}
$action = $post ? (string) ($_POST['action'] ?? '') : '';
$step = (int) ($S['step'] ?? 1);

if (isset($_GET['abort'])) {   // Folge von Aufgaben abbrechen und zurück zum Formular
    $S['runner'] = null;
    redirect($_SERVER['SCRIPT_NAME']);
}

// Schritt 1: Voraussetzungen + Datenbank
if ($action === 'db') {
    $m = ($_POST['mode'] ?? 'create') === 'existing' ? 'existing' : 'create';
    $host = trim((string) ($_POST['host'] ?? '127.0.0.1'));
    $port = (int) ($_POST['port'] ?? 3306);
    $db = trim((string) ($_POST['db'] ?? ''));
    $user = trim((string) ($_POST['user'] ?? ''));
    $pass = (string) ($_POST['pass'] ?? '');
    $from = trim((string) ($_POST['from'] ?? 'localhost'));
    $rootUser = trim((string) ($_POST['root_user'] ?? 'root'));
    $rootPass = (string) ($_POST['root_pass'] ?? '');
    $bad = array_filter(requirements($dir), fn ($x) => $x[3] && ! $x[1]);
    if ($bad) {
        $error = 'Zuerst die fehlenden Voraussetzungen beheben.';
    } elseif (! preg_match('/^[A-Za-z0-9_]{1,32}$/', $db) || ! preg_match('/^[A-Za-z0-9_]{1,32}$/', $user)) {
        $error = 'Name der Datenbank und des Benutzers: nur Buchstaben, Ziffern und _ (höchstens 32 Zeichen).';
    } elseif (strlen($pass) < 12) {
        $error = 'Das Passwort des Datenbank-Benutzers muss mindestens 12 Zeichen haben.';
    } elseif (! preg_match('/^[A-Za-z0-9_.%:-]{1,60}$/', $from)) {
        $error = 'Ungültiger Wert bei «Zugriff von».';
    } else {
        try {
            $opts = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8];
            if ($m === 'create') {
                $pdo = new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $rootUser, $rootPass, $opts);
                $exists = $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '.$pdo->quote($db))->fetchColumn();
                if ((int) $exists > 0) {
                    throw new RuntimeException("Die Datenbank «{$db}» enthält schon Tabellen. Bitte einen anderen Namen wählen (der Installer überschreibt keine Daten).");
                }
                $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $u = $pdo->quote($user).'@'.$pdo->quote($from);
                $pdo->exec("CREATE USER IF NOT EXISTS {$u} IDENTIFIED BY ".$pdo->quote($pass));
                $pdo->exec("ALTER USER {$u} IDENTIFIED BY ".$pdo->quote($pass));
                $pdo->exec("GRANT ALL PRIVILEGES ON `{$db}`.* TO {$u}");
                $pdo->exec('FLUSH PRIVILEGES');
            }
            $t = new PDO("mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4", $user, $pass, $opts);
            $t->query('SELECT 1');
            $S['db'] = ['host' => $host, 'port' => $port, 'name' => $db, 'user' => $user, 'pass' => $pass];
            $S['step'] = $step = 2;
        } catch (Throwable $e) {
            $error = 'Datenbank: '.$e->getMessage();
        }
    }
}

// Schritt 1 mit vorhandener Konfiguration: deren Datenbank verwenden, auf Wunsch alle Tabellen löschen (ohne Root)
if ($action === 'db_existing' && ($ex = existing_config($dir))) {
    $wipe = ($_POST['wipe'] ?? '') === '1';
    if (array_filter(requirements($dir), fn ($x) => $x[3] && ! $x[1])) {
        $error = 'Zuerst die fehlenden Voraussetzungen beheben.';
    } elseif ($wipe && trim((string) ($_POST['confirm'] ?? '')) !== 'LÖSCHEN') {
        $error = 'Zum Löschen bitte «LÖSCHEN» eintippen.';
    } else {
        try {
            $d = $ex['db'];
            $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
            $S['wiped'] = $wipe ? drop_all_tables($pdo, $d['name']) : 0;
            $S['db'] = $d;
            $S['existing'] = true;
            $S['step'] = $step = 2;
        } catch (Throwable $e) {
            $error = 'Datenbank: '.$e->getMessage();
        }
    }
}

// Schritt 2: Release laden – startet die Folge «files»
if ($action === 'download' && $step >= 2) {
    $ex = existing_config($dir);
    $repo = trim((string) ($_POST['repo'] ?? '')) ?: (($ex['repo'] ?? '') ?: EC_DEFAULT_REPO);
    $token = trim((string) ($_POST['token'] ?? '')) ?: (trim((string) ($_SESSION['ec_boot']['token'] ?? '')) ?: ($ex['token'] ?? ''));
    if (! preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
        $error = 'Ungültiges Repository (erwartet: besitzer/name).';
    } else {
        $S['repo'] = $repo;
        $S['token'] = $token;
        $S['rel'] = null;
        $S['ex_i'] = 0;
        $S['dl_stall'] = 0;
        $S['runner'] = 'files';
        redirect($_SERVER['SCRIPT_NAME']);
    }
}

// Schritt 3: Konfiguration prüfen – startet die Folge «setup»
if ($action === 'config' && $step >= 3 && ! empty($S['existing']) && ($ex = existing_config($dir))) {
    // Vorhandene Konfiguration: nur ein Administrator-Passwort ist (falls nötig) neu
    $pw = (string) ($_POST['admin_pass'] ?? '');
    if ($pw !== '' && strlen($pw) < 12) {
        $error = 'Das Passwort des Administrators braucht mindestens 12 Zeichen.';
    } elseif ($pw !== (string) ($_POST['admin_pass2'] ?? '')) {
        $error = 'Die beiden Passwörter sind nicht gleich.';
    } elseif (empty($S['db']) || ! is_file($dir.'/vendor/autoload.php')) {
        $S['step'] = $step = empty($S['db']) ? 1 : 2;
        $error = 'Die Angaben aus den vorigen Schritten sind nicht mehr vorhanden (Sitzung abgelaufen oder Dateien fehlen). Bitte ab Schritt '.$step.' wiederholen.';
    } else {
        $S['cfg'] = ['existing' => true, 'name' => $ex['name'], 'admin' => $ex['admin'], 'url' => $ex['url'], 'hash' => $pw !== '' ? password_hash($pw, PASSWORD_BCRYPT) : null, 'key' => null];
        $S['runner'] = 'setup';
        redirect($_SERVER['SCRIPT_NAME']);
    }
}
if ($action === 'config' && $step >= 3 && empty($S['existing'])) {
    $name = trim((string) ($_POST['name'] ?? ''));
    $admin = trim((string) ($_POST['admin_user'] ?? 'root'));
    $pw = (string) ($_POST['admin_pass'] ?? '');
    $pw2 = (string) ($_POST['admin_pass2'] ?? '');
    $url = rtrim(trim((string) ($_POST['app_url'] ?? '')), '/');
    $S['form'] = ['name' => $name, 'admin_user' => $admin, 'app_url' => $url];
    if ($name === '' || mb_strlen($name) > 100) {
        $error = 'Bitte den Namen der Gemeinde eingeben.';
    } elseif (! preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $admin)) {
        $error = 'Benutzername des Administrators: 3–32 Zeichen, nur Buchstaben, Ziffern, . _ -';
    } elseif (strlen($pw) < 12) {
        $error = 'Das Passwort des Administrators braucht mindestens 12 Zeichen.';
    } elseif ($pw !== $pw2) {
        $error = 'Die beiden Passwörter sind nicht gleich.';
    } elseif (! preg_match('#^https?://[^\s"\']+$#', $url)) {
        $error = 'Bitte die Adresse mit http:// oder https:// angeben.';
    } elseif (empty($S['db']) || ! is_file($dir.'/vendor/autoload.php')) {
        $S['step'] = $step = empty($S['db']) ? 1 : 2;
        $error = 'Die Angaben aus den vorigen Schritten sind nicht mehr vorhanden (Sitzung abgelaufen oder Dateien fehlen). Bitte ab Schritt '.$step.' wiederholen.';
    } else {
        $S['cfg'] = ['name' => $name, 'admin' => $admin, 'url' => $url, 'hash' => password_hash($pw, PASSWORD_BCRYPT), 'key' => 'base64:'.base64_encode(random_bytes(32))];
        $S['runner'] = 'setup';
        redirect($_SERVER['SCRIPT_NAME']);
    }
}

if ($action === 'finish') {
    $url = (string) ($S['app_url'] ?? app_url_guess());
    $_SESSION = [];
    self_delete($dir);
    redirect($url.'/login');
}

// ------------------------------------------------------------------ Anzeige

if (! empty($S['runner'])) {
    [$heading, $rstep, $tasks] = runner_def((string) $S['runner']);
    runner_page($heading, $rstep, $heading, $tasks, $_SERVER['SCRIPT_NAME'], $_SERVER['SCRIPT_NAME'].'?abort=1');
}

if ($step <= 1) {
    $rows = '';
    $blocked = false;
    foreach (requirements($dir) as [$label, $ok, $info, $must]) {
        $blocked = $blocked || (! $ok && $must);
        $rows .= '<tr><td>'.h($label).'</td><td class="'.($ok ? 'ok' : ($must ? 'bad' : 'warn')).'">'.($ok ? '✓' : ($must ? '✗' : '!')).'</td><td>'.h($info).'</td></tr>';
    }
    $pass = $S['gen_pass'] = $S['gen_pass'] ?? substr(strtr(base64_encode(random_bytes(18)), '+/=', 'xyz'), 0, 20);
    $v = fn ($k, $d = '') => h((string) ($_POST[$k] ?? $d));
    $hint = '';
    if (is_file($dir.'/artisan')) {
        $hint = '<div class="note">Hier liegt schon eine easychurch-Installation. Der Installer lädt die Programmdateien neu und ersetzt sie; <code>.env</code> (und <code>easychurch.cnf</code>, <code>.kooldb.cnf</code>, falls vorhanden) werden nie überschrieben.</div>';
    }

    // Vorhandene Konfiguration: übernehmen, nie überschreiben; Datenbank ohne Root verwenden
    if ($ex = existing_config($dir)) {
        $d = $ex['db'];
        $tables = count_tables($d);
        $files = '<code>.env</code>'.($ex['legacy'] ? ', <code>easychurch.cnf</code>' : '').($ex['kool'] ? ', <code>.kooldb.cnf</code>' : '');
        $dbBox = is_int($tables)
            ? '<p class="ok">✓ Verbindung zur Datenbank «'.h($d['name']).'» mit dem Benutzer «'.h($d['user']).'» ('.h($d['host']).':'.$d['port'].') funktioniert. Die Datenbank enthält '.$tables.' Tabellen.</p>'
            : '<div class="err">Die Datenbank aus der Konfiguration ist nicht erreichbar: '.h($tables).'<br>Bitte die Zugangsdaten (<code>DB_*</code>) in der <code>.env</code> korrigieren und die Seite neu laden.</div>';
        $wipeBox = (is_int($tables) && $tables > 0)
            ? '<label><input type="radio" name="wipe" value="0" checked> Vorhandene Tabellen und Daten <b>behalten</b> – es werden nur fehlende Tabellen und Änderungen ergänzt</label>'
                .'<label><input type="radio" name="wipe" value="1"> <b>Alle Tabellen löschen</b> und neu aufbauen – alle Daten gehen verloren (die Datenbank selbst bleibt, dafür braucht es kein Root-Passwort)</label>'
                .'<label>Zur Bestätigung «LÖSCHEN» eintippen (nur beim Löschen)</label><input type="text" name="confirm" autocomplete="off" spellcheck="false">'
            : '<input type="hidden" name="wipe" value="0">';
        page('Datenbank', 1, err_box($error).$hint
            .'<div class="card"><h2>1. Voraussetzungen</h2><table>'.$rows.'</table>'.($blocked ? '<p class="bad">Bitte zuerst die mit ✗ markierten Punkte beheben und die Seite neu laden.</p>' : '').'</div>'
            .'<div class="card"><h2>Vorhandene Konfiguration</h2><p>Im Ordner liegen schon '.$files.'. Diese Dateien werden <b>nicht überschrieben</b>; der Installer übernimmt ihre Werte.</p>'
            .$dbBox.form_open('db_existing').$wipeBox
            .'<button class="btn"'.(($blocked || ! is_int($tables)) ? ' disabled' : '').'>Weiter →</button></form></div>');
    }
    page('Datenbank', 1, err_box($error).$hint
        .'<div class="card"><h2>1. Voraussetzungen</h2><table>'.$rows.'</table>'.($blocked ? '<p class="bad">Bitte zuerst die mit ✗ markierten Punkte beheben und die Seite neu laden.</p>' : '').'</div>'
        .'<div class="card"><h2>Datenbank</h2>'.form_open('db')
        .'<label><input type="radio" name="mode" value="create" '.(($_POST['mode'] ?? 'create') === 'create' ? 'checked' : '').'> Neue Datenbank und neuen Benutzer anlegen (mit dem Datenbank-Administrator)</label>'
        .'<label><input type="radio" name="mode" value="existing" '.(($_POST['mode'] ?? '') === 'existing' ? 'checked' : '').'> Vorhandene, leere Datenbank mit vorhandenem Benutzer verwenden</label>'
        .'<div class="row"><div><label>Datenbank-Server</label><input type="text" name="host" value="'.$v('host', '127.0.0.1').'"></div><div><label>Port</label><input type="number" name="port" value="'.$v('port', '3306').'"></div></div>'
        .'<p class="hint">Synology/MariaDB: <code>127.0.0.1</code> und Port <code>3306</code> (bei MariaDB 10 aus dem Paketzentrum oft Port 3307).</p>'
        .'<div class="row"><div><label>Admin-Benutzer der Datenbank</label><input type="text" name="root_user" value="'.$v('root_user', 'root').'"></div><div><label>Passwort des Admin-Benutzers</label><input type="password" name="root_pass" autocomplete="off"></div></div>'
        .'<p class="hint">Nur nötig für «neu anlegen». Wird nicht gespeichert.</p>'
        .'<div class="row"><div><label>Name der Datenbank</label><input type="text" name="db" value="'.$v('db', 'easychurch').'"></div><div><label>Benutzer für easychurch</label><input type="text" name="user" value="'.$v('user', 'easychurch').'"></div></div>'
        .'<label>Passwort dieses Benutzers (mind. 12 Zeichen)</label><input type="text" name="pass" value="'.$v('pass', $pass).'" autocomplete="off"><p class="hint">Vorschlag vom Installer; wird in der <code>.env</code> gespeichert (<code>DB_PASSWORD</code>).</p>'
        .'<label>Zugriff von (Rechnername des Benutzers)</label><input type="text" name="from" value="'.$v('from', 'localhost').'"><p class="hint">Normalerweise <code>localhost</code>, wenn Datenbank und Webserver auf demselben Gerät laufen.</p>'
        .'<button class="btn"'.($blocked ? ' disabled' : '').'>Datenbank einrichten →</button></form></div>');
}

if ($step === 2) {
    page('Dateien', 2, err_box($error)
        .'<div class="card"><h2>2. Dateien von GitHub laden</h2><p>Die Datenbank ist eingerichtet. Jetzt wird das neueste Release heruntergeladen, die Prüfsumme kontrolliert und in <code>'.h($dir).'</code> ausgelegt. Das kann eine Minute dauern; der Fortschritt wird angezeigt.</p>'
        .(($S['wiped'] ?? 0) ? '<p class="warn">Alle '.(int) $S['wiped'].' Tabellen der Datenbank wurden gelöscht. Sie werden in Schritt 3 neu aufgebaut.</p>' : '')
        .form_open('download').'<label>GitHub-Repository</label><input type="text" name="repo" value="'.h((string) ($_POST['repo'] ?? ($_SESSION['ec_boot']['repo'] ?? (existing_config($dir)['repo'] ?? '') ?: EC_DEFAULT_REPO))).'">'
        .((! empty($_SESSION['ec_boot']['token']) || ! empty(existing_config($dir)['token']))
            ? '<p class="ok">✓ GitHub-Token '.(! empty($_SESSION['ec_boot']['token']) ? 'aus index.php' : 'aus der .env').' übernommen.</p><input type="hidden" name="token" value="">'
            : '<label>GitHub-Token (bei privatem Repository)</label><input type="password" name="token" autocomplete="off" value="'.h((string) ($_POST['token'] ?? '')).'">'
                .'<p class="hint">Fine-grained Token, nur für dieses Repository, Berechtigung «Contents: Read-only». Es wird auch für die Update-Prüfung in der <code>.env</code> gespeichert (<code>EASYCHURCH_UPDATE_TOKEN</code>).</p>')
        .'<button class="btn">Herunterladen und installieren →</button></form></div>');
}

if ($step === 3 && ! empty($S['existing']) && ($ex = existing_config($dir))) {
    $needPw = ! $ex['has_admin_password'];
    page('Konfiguration', 3, err_box($error)
        .'<div class="card"><h2>3. Konfiguration</h2><p>Version '.h((string) ($S['version'] ?? '')).' ist ausgelegt. Die vorhandene Konfiguration bleibt unverändert:</p>'
        .'<table><tr><td>Name der Gemeinde</td><td>'.h($ex['name'] ?: '–').'</td></tr><tr><td>Administrator</td><td>'.h($ex['admin']).'</td></tr><tr><td>Adresse</td><td>'.h($ex['url'] ?: '–').'</td></tr>'
        .'<tr><td>Datenbank</td><td>'.h($ex['db']['name']).' ('.h($ex['db']['user']).')</td></tr></table>'
        .form_open('config')
        .'<p class="hint">'.($needPw ? 'In der <code>.env</code> steht kein Administrator-Passwort. <b>Falls noch kein Administrator in der Datenbank existiert</b> (zum Beispiel nach dem Löschen der Tabellen), hier eines eingeben:' : 'Nur nötig, wenn ein anderes Administrator-Passwort gelten soll als das in der <code>.env</code>. Sonst leer lassen:').'</p>'
        .'<div class="row"><div><label>Passwort des Administrators (mind. 12 Zeichen)</label><input type="password" name="admin_pass" autocomplete="new-password"></div><div><label>Passwort wiederholen</label><input type="password" name="admin_pass2" autocomplete="new-password"></div></div>'
        .'<button class="btn">Einrichten →</button></form></div>');
}

if ($step === 3) {
    $f = $S['form'] ?? [];
    $v = fn ($k, $d = '') => h((string) ($_POST[$k] ?? ($f[$k] ?? $d)));
    page('Konfiguration', 3, err_box($error)
        .'<div class="card"><h2>3. Konfiguration</h2><p>Version '.h((string) ($S['version'] ?? '')).' ist ausgelegt. Fast fertig:</p>'.form_open('config')
        .'<label>Name der Gemeinde</label><input type="text" name="name" value="'.$v('name').'" maxlength="100"><p class="hint">So sehen es die Benutzer (Kopfzeile, Titel, E-Mails). Später unter Administration → Einstellungen änderbar.</p>'
        .'<div class="row"><div><label>Administrator (Benutzername)</label><input type="text" name="admin_user" value="'.$v('admin_user', 'root').'"></div><div></div></div>'
        .'<div class="row"><div><label>Passwort (mind. 12 Zeichen)</label><input type="password" name="admin_pass" autocomplete="new-password"></div><div><label>Passwort wiederholen</label><input type="password" name="admin_pass2" autocomplete="new-password"></div></div>'
        .'<p class="hint">Das ist das Notfall-Konto («System-Anmeldung»). Mitarbeiter melden sich später per Single Sign-On an.</p>'
        .'<label>Adresse, unter der easychurch erreichbar ist</label><input type="text" name="app_url" value="'.$v('app_url', app_url_guess()).'"><p class="hint">Ohne Schrägstrich am Ende, z. B. <code>https://gemeinde.beispiel.ch</code> oder <code>https://nas.beispiel.ch/easychurch</code>.</p>'
        .'<button class="btn">Einrichten →</button></form></div>');
}

// Schritt 4: Fertig – die Installation ausdrücklich nachprüfen
$url = (string) ($S['app_url'] ?? app_url_guess());
$checks = verify_install($dir, $url);
$bad = count(array_filter($checks, fn ($c) => $c[1] === 'bad'));
$rows = '';
foreach ($checks as [$label, $state, $detail]) {
    $rows .= '<tr><td>'.h($label).'</td><td class="'.$state.'">'.['ok' => '✓', 'warn' => '!', 'bad' => '✗'][$state].'</td><td>'.nl2br(h($detail)).'</td></tr>';
}
$head = $bad
    ? '<h2 class="bad">Eingerichtet, aber die Prüfung meldet Fehler</h2><div class="err">Die Installation ist nicht vollständig in Ordnung. Details siehe unten. Wenn der Fehler behoben ist, auf «Erneut prüfen» klicken.</div>'
    : '<h2>easychurch ist eingerichtet ✓</h2><p>Version '.h((string) ($S['version'] ?? '')).'. Melde dich unter <code>'.h($url).'/login</code> mit der «System-Anmeldung» an (Benutzer <code>'.h((string) ($S['admin_user'] ?? 'root')).'</code>).</p>';
page('Fertig', 4, '<div class="card">'.$head.'<table>'.$rows.'</table>'
    .'<p><b>Nächste Schritte:</b></p><ol><li>Unter Administration → System → Danger Zone → Anmeldung &amp; SSO die Synology-Anmeldung einrichten.</li><li>Den Aufgabenplaner einrichten, sonst laufen weder Backup noch E-Mails zu Nachrichten. Die Anleitung mit der Zeile zum Kopieren steht unter Administration → System → Geplante Aufgaben.</li></ol>'
    .'<form method="get" style="display:inline"><button class="btn sec">Erneut prüfen</button></form> '
    .form_open('finish').'<button class="btn" style="margin-left:6px">Installer löschen und zur Anmeldung →</button></form></div>');
