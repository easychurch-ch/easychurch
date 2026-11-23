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
 * Sicherheit: Der Zugang ist durch einen Schlüssel geschützt, der beim ersten Aufruf in die Datei
 * easychurch-installer.key.php geschrieben wird (nur im Dateisystem lesbar, nicht über das Web).
 * Das Datenbank-Root-Passwort wird nur für Schritt 1 verwendet und nirgends gespeichert.
 */

declare(strict_types=1);

const EC_DEFAULT_REPO = 'zimmerlis/easychurch';
const EC_KEY_FILE = 'easychurch-installer.key.php';

$dir = __DIR__;
@set_time_limit(0);
@ini_set('display_errors', '0');
@ini_set('memory_limit', '512M');
// Schwere Fehler (die sonst nur eine leere Seite ergäben) sichtbar machen
register_shutdown_function(function (): void {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR], true)) {
        if (! headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<div style="font:15px system-ui;margin:24px;padding:14px;border-left:4px solid #b42318;background:#fde8e6"><b>Der Installer ist abgestürzt:</b><br>'
            .htmlspecialchars($e['message'].' ('.basename($e['file']).':'.$e['line'].')', ENT_QUOTES, 'UTF-8')
            .'<br><br>Mögliche Ursachen: zu wenig Speicher oder Zeit im PHP-Profil, oder eine fehlende PHP-Erweiterung. Die Seite neu laden und es erneut versuchen.</div>';
    }
});
if (! @session_start()) {
    @session_save_path(sys_get_temp_dir());
    session_start();
}
$S = &$_SESSION['ec'];
$S = $S ?? [];

// ------------------------------------------------------------------ Hilfsfunktionen

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function api_base(): string
{
    return rtrim((string) (getenv('EASYCHURCH_GITHUB_API') ?: 'https://api.github.com'), '/');
}

/** HTTP-Abfrage per curl; mit $dest wird in eine Datei geladen. @return array{0:int,1:string,2:string} Status, Inhalt, Fehler */
function http_get(string $url, ?string $token = null, string $accept = 'application/vnd.github+json', ?string $dest = null, int $timeout = 600): array
{
    $ch = curl_init($url);
    $headers = ['Accept: '.$accept, 'User-Agent: easychurch-installer', 'X-GitHub-Api-Version: 2022-11-28'];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    $fh = $dest ? fopen($dest, 'wb') : null;
    curl_setopt_array($ch, [CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => $timeout]);
    if ($fh) {
        curl_setopt($ch, CURLOPT_FILE, $fh);
    } else {
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    }
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($fh) {
        fclose($fh);
    }

    return [$status, $fh ? '' : (string) $body, $err];
}

/** Neuestes Release: Version, zip-Adresse, sha256-Adresse. @return array{0:?array,1:?string} */
function latest_release(string $repo, ?string $token): array
{
    if (! preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
        return [null, 'Ungültiges Repository (erwartet: besitzer/name).'];
    }
    [$st, $body, $err] = http_get(api_base()."/repos/{$repo}/releases/latest", $token);
    if ($err !== '') {
        return [null, 'GitHub nicht erreichbar: '.$err];
    }
    if ($st === 404) {
        return [null, 'Kein Release gefunden. Bei einem privaten Repository fehlt das Token oder hat kein Leserecht («Contents: Read-only»).'];
    }
    if ($st === 401 || $st === 403) {
        return [null, 'GitHub hat den Zugriff abgelehnt (Status '.$st.'). Token prüfen.'];
    }
    $j = json_decode($body, true);
    if ($st !== 200 || ! is_array($j)) {
        return [null, 'GitHub antwortete mit Status '.$st.'.'];
    }
    $zip = $sha = null;
    foreach ($j['assets'] ?? [] as $a) {
        $n = (string) ($a['name'] ?? '');
        if (str_ends_with($n, '.zip')) {
            $zip = $a;
        } elseif (str_ends_with($n, '.zip.sha256')) {
            $sha = $a;
        }
    }
    if (! $zip) {
        return [null, 'Das Release enthält kein Zip-Archiv.'];
    }

    return [['version' => ltrim((string) ($j['tag_name'] ?? ''), 'vV'), 'zip' => $zip['url'] ?? $zip['browser_download_url'], 'sha' => $sha['url'] ?? ($sha['browser_download_url'] ?? null), 'name' => $zip['name']], null];
}

/** Zip prüfen und auslegen. Schützt vor Pfaden ausserhalb des Ordners und überschreibt keine Konfiguration. */
function extract_release(string $zipFile, string $target): string
{
    $zip = new ZipArchive;
    if ($zip->open($zipFile) !== true) {
        return 'Das Archiv lässt sich nicht öffnen.';
    }
    $skip = ['.env', 'easychurch.cnf', '.kooldb.cnf'];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
        if ($name === '' || str_starts_with($name, '/') || preg_match('#(^|/)\.\.(/|$)#', $name) || str_contains($name, ':')) {
            $zip->close();

            return 'Unzulässiger Pfad im Archiv: '.$name;
        }
        if (in_array($name, $skip, true)) {
            continue;
        }
        $path = $target.'/'.$name;
        if (str_ends_with($name, '/')) {
            if (! is_dir($path) && ! @mkdir($path, 0775, true)) {
                $zip->close();

                return 'Ordner nicht anlegbar: '.$name;
            }

            continue;
        }
        if (! is_dir(dirname($path)) && ! @mkdir(dirname($path), 0775, true)) {
            $zip->close();

            return 'Ordner nicht anlegbar: '.dirname($name);
        }
        $in = $zip->getStream($zip->getNameIndex($i));
        $out = $in ? @fopen($path, 'wb') : false;
        if (! $in || ! $out) {
            $zip->close();

            return 'Datei nicht schreibbar: '.$name.' (Schreibrechte auf den Ordner prüfen).';
        }
        stream_copy_to_stream($in, $out);
        fclose($in);
        fclose($out);
    }
    $zip->close();

    return '';
}

function set_env_line(string $text, string $key, string $value): string
{
    $line = $key.'='.(preg_match('/^[A-Za-z0-9_.:\/@+=-]*$/', $value) ? $value : '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"');
    $re = '/^'.preg_quote($key, '/').'=.*$/m';

    return preg_match($re, $text) ? (string) preg_replace_callback($re, fn () => $line, $text) : rtrim($text)."\n".$line."\n";
}

function ini_value(string $v): string
{
    return str_replace(["\r", "\n", '"'], '', $v);
}

function app_url_guess(): string
{
    $https = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $path = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');

    return ($https ? 'https' : 'http').'://'.($_SERVER['HTTP_HOST'] ?? 'localhost').$path;
}

function csrf(): string
{
    $_SESSION['ec_csrf'] = $_SESSION['ec_csrf'] ?? bin2hex(random_bytes(16));

    return $_SESSION['ec_csrf'];
}

function page(string $title, int $step, string $body): never
{
    $steps = [1 => 'Datenbank', 2 => 'Dateien', 3 => 'Konfiguration', 4 => 'Fertig'];
    $nav = '';
    foreach ($steps as $n => $label) {
        $nav .= '<li class="'.($n === $step ? 'on' : ($n < $step ? 'done' : '')).'">'.$n.'. '.h($label).'</li>';
    }
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' – easychurch Installer</title><style>'
        .'body{font:15px/1.5 system-ui,sans-serif;background:#f3f5f7;color:#283241;margin:0}main{max-width:680px;margin:24px auto;padding:0 16px}'
        .'h1{font-size:22px;margin:0 0 4px}.card{background:#fff;border-radius:12px;padding:22px;box-shadow:0 1px 4px #0002;margin:14px 0}'
        .'ol.steps{display:flex;gap:6px;list-style:none;padding:0;margin:14px 0;font-size:13px}ol.steps li{flex:1;padding:6px 8px;border-radius:8px;background:#e3e8ec;text-align:center}'
        .'ol.steps li.on{background:#367591;color:#fff;font-weight:600}ol.steps li.done{background:#c9e0c0}'
        .'label{display:block;margin:12px 0 4px;font-weight:600}input[type=text],input[type=password],input[type=number]{width:100%;box-sizing:border-box;padding:9px;border:1px solid #b8c0c8;border-radius:8px;font:inherit}'
        .'.hint{font-size:13px;color:#5b6674;margin:3px 0 0}.btn{margin-top:18px;padding:10px 18px;border:0;border-radius:8px;background:#367591;color:#fff;font:inherit;font-weight:600;cursor:pointer}'
        .'.btn.sec{background:#e3e8ec;color:#283241}table{width:100%;border-collapse:collapse}td{padding:5px 4px;border-bottom:1px solid #e3e8ec}'
        .'.ok{color:#2a7d3a;font-weight:600}.bad{color:#b42318;font-weight:600}.warn{color:#b26a00;font-weight:600}.err{background:#fde8e6;border-left:4px solid #b42318;padding:10px 12px;border-radius:6px;margin:10px 0}'
        .'.note{background:#fff4dc;border-left:4px solid #b26a00;padding:10px 12px;border-radius:6px;margin:10px 0}code{background:#eef1f4;padding:1px 5px;border-radius:4px}'
        .'.row{display:flex;gap:12px}.row>div{flex:1}</style></head><body><main><h1>easychurch installieren</h1>'
        .($step > 0 ? '<ol class="steps">'.$nav.'</ol>' : '').$body.'</main></body></html>';
    exit;
}

function form_open(string $action): string
{
    return '<form method="post"><input type="hidden" name="csrf" value="'.h(csrf()).'"><input type="hidden" name="action" value="'.h($action).'">';
}

function err_box(?string $e): string
{
    return $e ? '<div class="err" role="alert">'.nl2br(h($e)).'</div>' : '';
}

/** Wert nur für diesen Prozess setzen (Laravel liest Umgebungsvariablen vor der .env). */
function put_env(string $k, string $v): void
{
    putenv("{$k}={$v}");
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}

/** Letzte Zeilen des Anwendungs-Logs (für die Fehleranzeige). */
function log_tail(string $dir, int $lines = 12): string
{
    $f = $dir.'/storage/logs/laravel.log';
    if (! is_file($f) || ! is_readable($f)) {
        return '';
    }
    $size = filesize($f);
    $h = fopen($f, 'rb');
    fseek($h, max(0, $size - 12000));
    $txt = (string) stream_get_contents($h);
    fclose($h);
    // Von der letzten Fehlerzeile an; Stacktrace-Zeilen (#12 …) weglassen
    $all = preg_split('/\R/', $txt);
    $start = 0;
    foreach ($all as $i => $l) {
        if (preg_match('/^\[\d{4}-\d{2}-\d{2} .*\] \w+\.ERROR/', $l)) {
            $start = $i;
        }
    }
    $out = array_filter(array_slice($all, $start), fn ($l) => ! preg_match('/^#\d+ /', $l));

    return mb_substr(implode("\n", array_slice($out, 0, $lines)), 0, 3000);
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
        $txt = (string) file_get_contents($envFile);
        $hasKey = (bool) preg_match('/^APP_KEY=base64:[A-Za-z0-9+\/=]{40,}\s*$/m', $txt);
        $r[] = ['Datei .env', $hasKey ? 'ok' : 'bad', $hasKey ? 'vorhanden, lesbar, Schlüssel gesetzt' : 'vorhanden, aber APP_KEY fehlt oder ist leer'];
    }

    // easychurch.cnf
    $cnfFile = $dir.'/easychurch.cnf';
    $cnf = null;
    if (! is_file($cnfFile)) {
        $r[] = ['Datei easychurch.cnf', 'bad', 'fehlt'];
    } elseif (! is_readable($cnfFile)) {
        $r[] = ['Datei easychurch.cnf', 'bad', 'vorhanden, aber nicht lesbar (Rechte)'];
    } else {
        $cnf = @parse_ini_file($cnfFile, true, INI_SCANNER_RAW);
        $ok = is_array($cnf) && ! empty($cnf['database']['name']) && ! empty($cnf['database']['user']);
        $r[] = ['Datei easychurch.cnf', $ok ? 'ok' : 'bad', $ok ? 'vorhanden, lesbar, Datenbank-Zugang eingetragen' : 'vorhanden, aber nicht auswertbar'];
    }

    // Datenbank mit den Zugangsdaten aus der cnf (so wie die Anwendung sie später liest)
    if (is_array($cnf) && ! empty($cnf['database'])) {
        $c = array_map(fn ($v) => trim((string) $v, " \t\"'"), $cnf['database']);
        try {
            $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]);
            $tables = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '.$pdo->quote($c['name']))->fetchColumn();
            $admins = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_local = 1')->fetchColumn();
            $r[] = ['Datenbank', ($tables > 20 && $admins > 0) ? 'ok' : 'bad', "{$tables} Tabellen, ".($admins > 0 ? 'Administrator angelegt' : 'Administrator fehlt')];
        } catch (Throwable $e) {
            $r[] = ['Datenbank', 'bad', mb_substr($e->getMessage(), 0, 200)];
        }
    }

    // Webseite tatsächlich aufrufen
    [$st, $body, $cerr] = http_get($url.'/login', null, 'text/html', null, 12);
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
    foreach (['.env', 'easychurch.cnf', 'vendor/autoload.php'] as $f) {
        [$s2, $b2] = http_get($url.'/'.$f, null, '*/*', null, 6);
        if ($s2 === 200 && $b2 !== '') {
            $exposed[] = $f;
        } elseif ($s2 === 0) {
            $unchecked++;
        }
    }
    if ($exposed) {
        $r[] = ['Konfiguration aus dem Web geschützt', 'bad', 'ABRUFBAR: '.implode(', ', $exposed).'. Der Webserver muss auf den Ordner public/ zeigen oder die mitgelieferte .htaccess (Apache) auswerten.'];
    } else {
        $r[] = ['Konfiguration aus dem Web geschützt', $unchecked ? 'warn' : 'ok', $unchecked ? 'nicht prüfbar – bitte im Browser '.$url.'/.env öffnen: es muss ein Fehler (403/404) erscheinen' : '.env, easychurch.cnf und vendor/ sind nicht abrufbar'];
    }

    return $r;
}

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

// ------------------------------------------------------------------ Schutz

if (is_file($dir.'/artisan') && is_file($dir.'/.env') && empty($S['done'])) {
    page('Bereits installiert', 0, '<div class="card"><h2>easychurch ist hier schon installiert</h2><p>Der Installer läuft nur in einem leeren Ordner. Für neue Versionen gibt es den <code>easychurch-updater.php</code>. Diese Datei (<code>easychurch-installer.php</code>) bitte löschen.</p></div>');
}

$keyFile = $dir.'/'.EC_KEY_FILE;
if (! is_file($keyFile)) {
    $k = bin2hex(random_bytes(12));
    if (@file_put_contents($keyFile, "<?php /* easychurch Installer-Schlüssel */\nreturn '{$k}';\n") === false) {
        page('Ordner nicht beschreibbar', 0, '<div class="card"><h2>Der Ordner ist nicht beschreibbar</h2><p>Der Webserver-Benutzer muss in <code>'.h($dir).'</code> Dateien anlegen dürfen. Bitte die Rechte anpassen (Synology: Ordner-Eigenschaften → Berechtigungen → Benutzer <code>http</code> Schreiben erlauben) und die Seite neu laden.</p></div>');
    }
}
$expectedKey = (string) (include $keyFile);

if (empty($S['auth'])) {
    $e = null;
    if (($_POST['action'] ?? '') === 'auth') {
        if (hash_equals($expectedKey, trim((string) ($_POST['key'] ?? '')))) {
            $S['auth'] = true;
            header('Location: '.$_SERVER['SCRIPT_NAME']);
            exit;
        }
        $e = 'Der Schlüssel stimmt nicht.';
    }
    page('Anmelden', 0, '<div class="card"><h2>Zugang zum Installer</h2><p>Damit nicht Unbefugte easychurch auf deinem Server einrichten können, ist der Installer geschützt.</p>'
        .'<p>Öffne die Datei <code>'.h(EC_KEY_FILE).'</code> in diesem Ordner (Synology: File Station → Ordner → Datei herunterladen/anzeigen, oder per SSH) und trage den Schlüssel ein, der darin steht.</p>'
        .err_box($e).form_open('auth').'<label>Schlüssel</label><input type="text" name="key" autocomplete="off" autofocus><button class="btn">Weiter</button></form></div>');
}

// ------------------------------------------------------------------ Schritte

$error = null;
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && ! hash_equals(csrf(), (string) ($_POST['csrf'] ?? ''))) {
    $post = false;
    $error = 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.';
}
$action = $post ? (string) ($_POST['action'] ?? '') : '';
$step = (int) ($S['step'] ?? 1);

// Schritt 1: Voraussetzungen + Datenbank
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

// Schritt 2: Release laden und auslegen
if ($action === 'download' && $step >= 2) {
    $repo = trim((string) ($_POST['repo'] ?? EC_DEFAULT_REPO));
    // Token aus dem Formular, sonst das aus index.php (Bootstrap) übernommene
    $token = trim((string) ($_POST['token'] ?? '')) ?: trim((string) ($_SESSION['ec_boot']['token'] ?? ''));
    [$rel, $e] = latest_release($repo, $token ?: null);
    if ($e) {
        $error = $e;
    } else {
        $tmp = $dir.'/easychurch-download.tmp';
        [$st, , $cerr] = http_get($rel['zip'], $token ?: null, 'application/octet-stream', $tmp);
        if ($st !== 200 || $cerr) {
            @unlink($tmp);
            $error = 'Download fehlgeschlagen (Status '.$st.') '.$cerr;
        } else {
            $sumErr = null;
            if ($rel['sha']) {
                [$ss, $sb] = http_get($rel['sha'], $token ?: null, 'application/octet-stream');
                $want = strtolower(substr(trim($sb), 0, 64));
                if ($ss !== 200 || ! preg_match('/^[0-9a-f]{64}$/', $want)) {
                    $sumErr = 'Die Prüfsumme konnte nicht gelesen werden.';
                } elseif (! hash_equals($want, hash_file('sha256', $tmp))) {
                    $sumErr = 'Die Prüfsumme stimmt nicht – der Download ist beschädigt. Bitte wiederholen.';
                }
            } else {
                $sumErr = 'Das Release enthält keine Prüfsumme (.sha256).';
            }
            if ($sumErr) {
                @unlink($tmp);
                $error = $sumErr;
            } elseif ($ex = extract_release($tmp, $dir)) {
                @unlink($tmp);
                $error = $ex;
            } else {
                @unlink($tmp);
                foreach (['storage/logs', 'storage/app/backups', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'bootstrap/cache', 'public/uploads'] as $d) {
                    @mkdir($dir.'/'.$d, 0775, true);
                    @chmod($dir.'/'.$d, 0775);
                }
                $S['repo'] = $repo;
                $S['token'] = $token;
                $S['version'] = $rel['version'];
                $S['step'] = $step = 3;
            }
        }
    }
}

// Schritt 3: Konfiguration schreiben, Datenbank aufbauen
if ($action === 'config' && $step >= 3) {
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
    } else {
        try {
            if (empty($S['db']) || ! is_file($dir.'/vendor/autoload.php')) {
                $S['step'] = $step = empty($S['db']) ? 1 : 2;
                throw new RuntimeException('Die Angaben aus den vorigen Schritten sind nicht mehr vorhanden (Sitzung abgelaufen oder Dateien fehlen). Bitte ab Schritt '.$step.' wiederholen.');
            }
            $d = $S['db'];
            $appKey = 'base64:'.base64_encode(random_bytes(32));
            $hash = password_hash($pw, PASSWORD_BCRYPT);

            // 1. Datenbank aufbauen und Administrator anlegen – mit Werten nur aus dem Speicher, noch ohne Dateien zu schreiben.
            //    So bleibt bei einem Fehler nichts Halbfertiges zurück und der Installer lässt sich wiederholen.
            foreach (['DB_CONNECTION' => 'mysql', 'DB_HOST' => $d['host'], 'DB_PORT' => (string) $d['port'], 'DB_DATABASE' => $d['name'], 'DB_USERNAME' => $d['user'], 'DB_PASSWORD' => $d['pass'],
                'APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_URL' => $url, 'APP_KEY' => $appKey,
                'EASYCHURCH_ADMIN_USER' => $admin, 'EASYCHURCH_ADMIN_PASSWORD' => $hash, 'EASYCHURCH_SITE_NAME' => $name] as $k => $v) {
                put_env($k, $v);
            }
            chdir($dir);
            require $dir.'/vendor/autoload.php';
            $app = require $dir.'/bootstrap/app.php';
            $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
            $out = new Symfony\Component\Console\Output\BufferedOutput;
            $code = $kernel->call('migrate', ['--force' => true], $out);
            if ($code !== 0) {
                throw new RuntimeException("Die Datenbank konnte nicht aufgebaut werden:\n".$out->fetch());
            }
            $kernel->call('easychurch:setup', [], $out);

            // 2. Erst jetzt die Konfigurationsdateien schreiben (zuerst als .tmp, dann umbenennen)
            $env = is_file($dir.'/.env.example') ? (string) file_get_contents($dir.'/.env.example') : '';
            foreach (['APP_ENV' => 'production', 'APP_DEBUG' => 'false', 'APP_URL' => $url, 'APP_KEY' => $appKey, 'LOG_LEVEL' => 'warning'] as $k => $v) {
                $env = set_env_line($env, $k, $v);
            }
            $cnf = "; easychurch – Konfiguration der Instanz (vom Installer erzeugt)\n[database]\nhost     = ".ini_value($d['host'])."\nport     = {$d['port']}\nname     = ".ini_value($d['name'])."\nuser     = ".ini_value($d['user'])."\npassword = ".ini_value($d['pass'])."\n\n"
                ."[site]\nname           = ".ini_value($name)."\nadmin_user     = ".ini_value($admin)."\n; Das Passwort ist als Hash gespeichert (kann durch ein neues Klartext-Passwort ersetzt werden; wird beim nächsten Login übernommen)\nadmin_password = ".$hash."\n\n"
                ."[deploy]\nreset_on_deploy = 0\n\n[update]\nrepo  = ".ini_value($S['repo'] ?? EC_DEFAULT_REPO)."\ntoken = ".ini_value($S['token'] ?? '')."\n";
            foreach (['easychurch.cnf' => $cnf, '.env' => $env] as $file => $content) {
                $tmp = $dir.'/'.$file.'.tmp';
                if (@file_put_contents($tmp, $content) === false || ! @rename($tmp, $dir.'/'.$file)) {
                    @unlink($tmp);
                    throw new RuntimeException("Die Datei {$file} konnte nicht geschrieben werden (Schreibrechte im Ordner {$dir}?). Die Datenbank ist aber fertig aufgebaut.");
                }
            }
            $S['app_url'] = $url;
            $S['admin_user'] = $admin;
            $S['done'] = true;
            $S['step'] = $step = 4;
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

if ($action === 'finish') {
    $url = (string) ($S['app_url'] ?? app_url_guess());
    $_SESSION = [];
    self_delete($dir);
    header('Location: '.$url.'/login');
    exit;
}

// ------------------------------------------------------------------ Anzeige

if ($step <= 1) {
    $rows = '';
    $blocked = false;
    foreach (requirements($dir) as [$label, $ok, $info, $must]) {
        $blocked = $blocked || (! $ok && $must);
        $rows .= '<tr><td>'.h($label).'</td><td class="'.($ok ? 'ok' : ($must ? 'bad' : 'warn')).'">'.($ok ? '✓' : ($must ? '✗' : '!')).'</td><td>'.h($info).'</td></tr>';
    }
    $pass = $S['gen_pass'] = $S['gen_pass'] ?? substr(strtr(base64_encode(random_bytes(18)), '+/=', 'xyz'), 0, 20);
    $v = fn ($k, $d = '') => h((string) ($_POST[$k] ?? $d));
    page('Datenbank', 1, err_box($error)
        .'<div class="card"><h2>1. Voraussetzungen</h2><table>'.$rows.'</table>'.($blocked ? '<p class="bad">Bitte zuerst die mit ✗ markierten Punkte beheben und die Seite neu laden.</p>' : '').'</div>'
        .'<div class="card"><h2>Datenbank</h2>'.form_open('db')
        .'<label><input type="radio" name="mode" value="create" '.(($_POST['mode'] ?? 'create') === 'create' ? 'checked' : '').'> Neue Datenbank und neuen Benutzer anlegen (mit dem Datenbank-Administrator)</label>'
        .'<label><input type="radio" name="mode" value="existing" '.(($_POST['mode'] ?? '') === 'existing' ? 'checked' : '').'> Vorhandene, leere Datenbank mit vorhandenem Benutzer verwenden</label>'
        .'<div class="row"><div><label>Datenbank-Server</label><input type="text" name="host" value="'.$v('host', '127.0.0.1').'"></div><div><label>Port</label><input type="number" name="port" value="'.$v('port', '3306').'"></div></div>'
        .'<p class="hint">Synology/MariaDB: <code>127.0.0.1</code> und Port <code>3306</code> (bei MariaDB 10 aus dem Paketzentrum oft Port 3307).</p>'
        .'<div class="row"><div><label>Admin-Benutzer der Datenbank</label><input type="text" name="root_user" value="'.$v('root_user', 'root').'"></div><div><label>Passwort des Admin-Benutzers</label><input type="password" name="root_pass" autocomplete="off"></div></div>'
        .'<p class="hint">Nur nötig für «neu anlegen». Wird nicht gespeichert.</p>'
        .'<div class="row"><div><label>Name der Datenbank</label><input type="text" name="db" value="'.$v('db', 'easychurch').'"></div><div><label>Benutzer für easychurch</label><input type="text" name="user" value="'.$v('user', 'easychurch').'"></div></div>'
        .'<label>Passwort dieses Benutzers (mind. 12 Zeichen)</label><input type="text" name="pass" value="'.$v('pass', $pass).'" autocomplete="off"><p class="hint">Vorschlag vom Installer; wird in <code>easychurch.cnf</code> gespeichert.</p>'
        .'<label>Zugriff von (Rechnername des Benutzers)</label><input type="text" name="from" value="'.$v('from', 'localhost').'"><p class="hint">Normalerweise <code>localhost</code>, wenn Datenbank und Webserver auf demselben Gerät laufen.</p>'
        .'<button class="btn"'.($blocked ? ' disabled' : '').'>Datenbank einrichten →</button></form></div>');
}

if ($step === 2) {
    page('Dateien', 2, err_box($error)
        .'<div class="card"><h2>2. Dateien von GitHub laden</h2><p>Die Datenbank ist eingerichtet. Jetzt wird das neueste Release heruntergeladen, die Prüfsumme kontrolliert und in <code>'.h($dir).'</code> ausgelegt. Das kann eine Minute dauern.</p>'
        .form_open('download').'<label>GitHub-Repository</label><input type="text" name="repo" value="'.h((string) ($_POST['repo'] ?? ($_SESSION['ec_boot']['repo'] ?? EC_DEFAULT_REPO))).'">'
        .(! empty($_SESSION['ec_boot']['token'])
            ? '<p class="ok">✓ GitHub-Token aus index.php übernommen.</p><input type="hidden" name="token" value="">'
            : '<label>GitHub-Token (bei privatem Repository)</label><input type="password" name="token" autocomplete="off" value="'.h((string) ($_POST['token'] ?? '')).'">'
                .'<p class="hint">Fine-grained Token, nur für dieses Repository, Berechtigung «Contents: Read-only». Es wird auch für die Update-Prüfung in <code>easychurch.cnf</code> gespeichert.</p>')
        .'<button class="btn">Herunterladen und installieren →</button></form></div>');
}

if ($step === 3) {
    $f = $S['form'] ?? [];
    $v = fn ($k, $d = '') => h((string) ($_POST[$k] ?? ($f[$k] ?? $d)));
    page('Konfiguration', 3, err_box($error)
        .'<div class="card"><h2>3. Konfiguration</h2><p>Version '.h((string) ($S['version'] ?? '')).' ist ausgelegt. Fast fertig:</p>'.form_open('config')
        .'<label>Name der Gemeinde</label><input type="text" name="name" value="'.$v('name').'" maxlength="100"><p class="hint">So sehen es die Benutzer (Kopfzeile, Titel, E-Mails). Später unter Administration → Einstellungen änderbar.</p>'
        .'<div class="row"><div><label>Administrator (Benutzername)</label><input type="text" name="admin_user" value="'.$v('admin_user', 'root').'"></div><div></div></div>'
        .'<div class="row"><div><label>Passwort (mind. 12 Zeichen)</label><input type="password" name="admin_pass" autocomplete="new-password"></div><div><label>Passwort wiederholen</label><input type="password" name="admin_pass2" autocomplete="new-password"></div></div>'
        .'<p class="hint">Das ist das Notfall-Konto («System-Anmeldung»). Mitarbeitende melden sich später per Single Sign-On an.</p>'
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
    .'<p><b>Nächste Schritte:</b></p><ol><li>Unter Administration → Anmeldung &amp; SSO die Synology-Anmeldung einrichten.</li><li>Den Aufgabenplaner einrichten (jede Minute <code>php artisan schedule:run</code>), siehe <code>docs/installation.md</code>.</li></ol>'
    .'<form method="get" style="display:inline"><button class="btn sec">Erneut prüfen</button></form> '
    .form_open('finish').'<button class="btn" style="margin-left:6px">Installer löschen und zur Anmeldung →</button></form></div>');
