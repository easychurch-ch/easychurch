<?php
/**
 * easychurch-updater.php – Einzeldatei-Updater.
 *
 * Diese Datei in den Ordner von easychurch legen (dorthin, wo auch `artisan` liegt) und im Browser aufrufen.
 * Der Updater prüft, ob auf GitHub eine neuere Version freigegeben ist, und spielt sie ein:
 *   Wartungsmodus an → Datenbank-Backup → Release laden und prüfen → Dateien austauschen (alte Version bleibt gesichert)
 *   → Datenbank aktualisieren → Wartungsmodus aus.
 * Nicht angetastet werden .env, easychurch.cnf, .kooldb.cnf, storage/ und public/uploads/.
 * Am Ende löscht sich der Updater selbst; für das nächste Update die Datei neu herunterladen.
 *
 * Zugang: Schlüssel aus der Datei easychurch-updater.key.php (nur im Dateisystem lesbar, nicht über das Web).
 */

declare(strict_types=1);

const EC_KEY_FILE = 'easychurch-updater.key.php';

$dir = __DIR__;
@set_time_limit(0);
@ignore_user_abort(true);
@ini_set('display_errors', '0');
if (! @session_start()) {
    @session_save_path(sys_get_temp_dir());
    session_start();
}
$S = &$_SESSION['ecu'];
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
    $headers = ['Accept: '.$accept, 'User-Agent: easychurch-updater', 'X-GitHub-Api-Version: 2022-11-28'];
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
    $steps = [1 => 'Prüfen', 2 => 'Aktualisieren', 3 => 'Fertig'];
    $nav = '';
    foreach ($steps as $n => $label) {
        $nav .= '<li class="'.($n === $step ? 'on' : ($n < $step ? 'done' : '')).'">'.$n.'. '.h($label).'</li>';
    }
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' – easychurch Updater</title><style>'
        .'body{font:15px/1.5 system-ui,sans-serif;background:#f3f5f7;color:#283241;margin:0}main{max-width:680px;margin:24px auto;padding:0 16px}'
        .'h1{font-size:22px;margin:0 0 4px}.card{background:#fff;border-radius:12px;padding:22px;box-shadow:0 1px 4px #0002;margin:14px 0}'
        .'ol.steps{display:flex;gap:6px;list-style:none;padding:0;margin:14px 0;font-size:13px}ol.steps li{flex:1;padding:6px 8px;border-radius:8px;background:#e3e8ec;text-align:center}'
        .'ol.steps li.on{background:#367591;color:#fff;font-weight:600}ol.steps li.done{background:#c9e0c0}'
        .'label{display:block;margin:12px 0 4px;font-weight:600}input[type=text],input[type=password],input[type=number]{width:100%;box-sizing:border-box;padding:9px;border:1px solid #b8c0c8;border-radius:8px;font:inherit}'
        .'.hint{font-size:13px;color:#5b6674;margin:3px 0 0}.btn{margin-top:18px;padding:10px 18px;border:0;border-radius:8px;background:#367591;color:#fff;font:inherit;font-weight:600;cursor:pointer}'
        .'.btn.sec{background:#e3e8ec;color:#283241}table{width:100%;border-collapse:collapse}td{padding:5px 4px;border-bottom:1px solid #e3e8ec}'
        .'.ok{color:#2a7d3a;font-weight:600}.bad{color:#b42318;font-weight:600}.warn{color:#b26a00;font-weight:600}.err{background:#fde8e6;border-left:4px solid #b42318;padding:10px 12px;border-radius:6px;margin:10px 0}'
        .'.note{background:#fff4dc;border-left:4px solid #b26a00;padding:10px 12px;border-radius:6px;margin:10px 0}code{background:#eef1f4;padding:1px 5px;border-radius:4px}'
        .'.row{display:flex;gap:12px}.row>div{flex:1}</style></head><body><main><h1>easychurch aktualisieren</h1>'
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

function self_delete(string $dir): void
{
    @unlink($dir.'/'.EC_KEY_FILE);
    @unlink(__FILE__);
}


// ------------------------------------------------------------------ Updater-Funktionen

function rrmdir(string $p): void
{
    if (is_link($p) || is_file($p)) {
        @unlink($p);

        return;
    }
    foreach (@scandir($p) ?: [] as $f) {
        if ($f !== '.' && $f !== '..') {
            rrmdir($p.'/'.$f);
        }
    }
    @rmdir($p);
}

/** @return array<string,array<string,string>> */
function read_cnf(string $dir): array
{
    $f = $dir.'/easychurch.cnf';

    return is_file($f) ? (parse_ini_file($f, true, INI_SCANNER_RAW) ?: []) : [];
}

function env_value(string $dir, string $key): ?string
{
    if (is_file($dir.'/.env') && preg_match('/^'.preg_quote($key, '/').'=(.*)$/m', (string) file_get_contents($dir.'/.env'), $m)) {
        return trim($m[1], " \t\"'");
    }

    return null;
}

function boot_laravel(string $dir): Illuminate\Contracts\Console\Kernel
{
    chdir($dir);
    require_once $dir.'/vendor/autoload.php';
    $app = require $dir.'/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    return $kernel;
}

function maintenance(string $dir, bool $on): void
{
    $file = $dir.'/storage/framework/down';
    if ($on) {
        @file_put_contents($file, json_encode(['except' => [], 'redirect' => null, 'retry' => 60, 'refresh' => null, 'secret' => null, 'status' => 503, 'template' => null]));
    } else {
        @unlink($file);
        @unlink($dir.'/storage/framework/maintenance.php');
    }
}

/** Dateien austauschen; alte Version nach $backup verschieben. Bei Fehler zurückrollen. @return string Fehlertext oder '' */
function swap_files(string $dir, string $new, string $backup): string
{
    $protected = ['.env', 'easychurch.cnf', '.kooldb.cnf', 'storage', 'easychurch-updater.php', 'easychurch-updater.key.php', 'easychurch-installer.php'];
    @mkdir($backup, 0775, true);
    $done = [];
    try {
        foreach (array_diff(scandir($new) ?: [], ['.', '..']) as $e) {
            if (in_array($e, $protected, true)) {
                continue;
            }
            $old = $dir.'/'.$e;
            if (file_exists($old) || is_link($old)) {
                if (! @rename($old, $backup.'/'.$e)) {
                    throw new RuntimeException("Nicht verschiebbar: {$e} (Schreibrechte?)");
                }
            }
            $done[] = $e;
            if (! @rename($new.'/'.$e, $old)) {
                throw new RuntimeException("Nicht einspielbar: {$e}");
            }
            if ($e === 'public' && is_dir($backup.'/public/uploads')) {
                if (is_dir($old.'/uploads')) {
                    rrmdir($old.'/uploads');
                }
                @rename($backup.'/public/uploads', $old.'/uploads');
            }
        }
        foreach (['storage/logs', 'storage/app/backups', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'bootstrap/cache', 'public/uploads'] as $d) {
            @mkdir($dir.'/'.$d, 0775, true);
        }

        return '';
    } catch (Throwable $ex) {
        foreach (array_reverse($done) as $e) {
            $cur = $dir.'/'.$e;
            if ($e === 'public' && is_dir($cur.'/uploads') && ! is_dir($backup.'/public/uploads')) {
                @mkdir($backup.'/public', 0775, true);
                @rename($cur.'/uploads', $backup.'/public/uploads');
            }
            if (file_exists($cur) && file_exists($backup.'/'.$e)) {
                rrmdir($cur);
            }
            if (file_exists($backup.'/'.$e)) {
                @rename($backup.'/'.$e, $cur);
            }
        }

        return $ex->getMessage().' – die alte Version wurde wiederhergestellt.';
    }
}

// ------------------------------------------------------------------ Schutz

if (! is_file($dir.'/artisan') || ! is_file($dir.'/.env') || ! is_file($dir.'/VERSION')) {
    page('Keine Installation', 0, '<div class="card"><h2>Hier ist kein easychurch installiert</h2><p>Der Updater muss im Ordner von easychurch liegen (dort, wo <code>artisan</code>, <code>.env</code> und <code>VERSION</code> liegen).</p></div>');
}

$keyFile = $dir.'/'.EC_KEY_FILE;
if (! is_file($keyFile)) {
    $k = bin2hex(random_bytes(12));
    if (@file_put_contents($keyFile, "<?php /* easychurch Updater-Schlüssel */\nreturn '{$k}';\n") === false) {
        page('Ordner nicht beschreibbar', 0, '<div class="card"><h2>Der Ordner ist nicht beschreibbar</h2><p>Der Webserver-Benutzer muss in <code>'.h($dir).'</code> schreiben dürfen.</p></div>');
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
    page('Anmelden', 0, '<div class="card"><h2>Zugang zum Updater</h2><p>Öffne die Datei <code>'.h(EC_KEY_FILE).'</code> in diesem Ordner (Synology: File Station oder SSH) und trage den Schlüssel ein.</p>'
        .err_box($e).form_open('auth').'<label>Schlüssel</label><input type="text" name="key" autocomplete="off" autofocus><button class="btn">Weiter</button></form></div>');
}

// ------------------------------------------------------------------ Ablauf

$installed = trim((string) file_get_contents($dir.'/VERSION'));
$cnf = read_cnf($dir);
$repo = trim((string) ($cnf['update']['repo'] ?? '')) ?: 'zimmerlis/easychurch';
$token = trim(trim((string) ($cnf['update']['token'] ?? '')), " \t\"'") ?: null;
$appUrl = rtrim((string) env_value($dir, 'APP_URL'), '/');
$error = null;
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && ! hash_equals(csrf(), (string) ($_POST['csrf'] ?? ''))) {
    $post = false;
    $error = 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.';
}
$action = $post ? (string) ($_POST['action'] ?? '') : '';

if ($action === 'finish') {
    $_SESSION = [];
    self_delete($dir);
    header('Location: '.$appUrl.'/admin/system');
    exit;
}

// Phase 2 (eigener Aufruf, damit der neue Code frisch geladen wird): Datenbank aktualisieren
if (($_GET['phase'] ?? '') === 'migrate' && ! empty($S['pending'])) {
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    try {
        $kernel = boot_laravel($dir);
        $out = new Symfony\Component\Console\Output\BufferedOutput;
        if ($kernel->call('migrate', ['--force' => true], $out) !== 0) {
            throw new RuntimeException("Migration fehlgeschlagen:\n".$out->fetch());
        }
        $kernel->call('optimize:clear', [], $out);
        maintenance($dir, false);
        $new = trim((string) file_get_contents($dir.'/VERSION'));
        $info = $S['pending'];
        $S['pending'] = null;
        page('Fertig', 3, '<div class="card"><h2>Update abgeschlossen ✓</h2><p>easychurch läuft jetzt in Version <b>'.h($new).'</b> (vorher '.h((string) $info['from']).').</p>'
            .'<p class="hint">Die vorherige Version liegt gesichert in <code>storage/app/update-backup/</code>, das Datenbank-Backup unter Administration → System (<code>'.h((string) $info['backup']).'</code>).</p>'
            .form_open('finish').'<button class="btn">Updater löschen und zu easychurch →</button></form></div>');
    } catch (Throwable $e) {
        page('Fehler', 2, '<div class="card"><h2>Die Datenbank konnte nicht aktualisiert werden</h2>'.err_box($e->getMessage())
            .'<p>easychurch bleibt im Wartungsmodus. Du kannst es erneut versuchen. Wenn es nicht klappt: alte Dateien aus <code>storage/app/update-backup/</code> zurückkopieren und das Datenbank-Backup <code>'.h((string) ($S['pending']['backup'] ?? '')).'</code> (storage/app/backups/) einspielen.</p>'
            .'<p><a class="btn" href="?phase=migrate">Erneut versuchen</a></p></div>');
    }
}

[$rel, $relErr] = latest_release($repo, $token);
$newer = $rel && version_compare($rel['version'], $installed, '>');

if ($action === 'update' && $rel && $newer) {
    $tmpDir = $dir.'/storage/app/update-tmp';
    rrmdir($tmpDir);
    @mkdir($tmpDir.'/new', 0775, true);
    maintenance($dir, true);
    try {
        // 1. Datenbank-Backup (mit der noch alten Version)
        $kernel = boot_laravel($dir);
        $out = new Symfony\Component\Console\Output\BufferedOutput;
        if ($kernel->call('easychurch:backup', ['kind' => 'pre-update'], $out) !== 0) {
            throw new RuntimeException('Backup fehlgeschlagen: '.$out->fetch());
        }
        $backups = glob($dir.'/storage/app/backups/pre-update-*.sql.gz') ?: [];
        rsort($backups);
        $backupName = $backups ? basename($backups[0]) : '(nicht gefunden)';

        // 2. Herunterladen und prüfen
        $zipFile = $tmpDir.'/release.zip';
        [$st, , $cerr] = http_get($rel['zip'], $token, 'application/octet-stream', $zipFile);
        if ($st !== 200 || $cerr) {
            throw new RuntimeException('Download fehlgeschlagen (Status '.$st.') '.$cerr);
        }
        if (! $rel['sha']) {
            throw new RuntimeException('Das Release enthält keine Prüfsumme (.sha256).');
        }
        [$ss, $sb] = http_get($rel['sha'], $token, 'application/octet-stream');
        $want = strtolower(substr(trim($sb), 0, 64));
        if ($ss !== 200 || ! preg_match('/^[0-9a-f]{64}$/', $want) || ! hash_equals($want, hash_file('sha256', $zipFile))) {
            throw new RuntimeException('Die Prüfsumme stimmt nicht – der Download ist beschädigt.');
        }
        if ($ex = extract_release($zipFile, $tmpDir.'/new')) {
            throw new RuntimeException($ex);
        }
        if (! is_file($tmpDir.'/new/artisan') || ! is_file($tmpDir.'/new/VERSION')) {
            throw new RuntimeException('Das Archiv enthält keine vollständige easychurch-Version.');
        }

        // 3. Dateien austauschen
        $backupDir = $dir.'/storage/app/update-backup/'.$installed.'-'.date('Ymd-His');
        if ($sw = swap_files($dir, $tmpDir.'/new', $backupDir)) {
            throw new RuntimeException($sw);
        }
        rrmdir($tmpDir);
        // nur die letzten zwei gesicherten Versionen behalten
        $old = glob($dir.'/storage/app/update-backup/*', GLOB_ONLYDIR) ?: [];
        sort($old);
        foreach (array_slice($old, 0, max(0, count($old) - 2)) as $o) {
            rrmdir($o);
        }
        $S['pending'] = ['from' => $installed, 'backup' => $backupName];
        header('Location: '.$_SERVER['SCRIPT_NAME'].'?phase=migrate');
        exit;
    } catch (Throwable $e) {
        maintenance($dir, false);
        rrmdir($tmpDir);
        $error = $e->getMessage();
    }
}

$body = err_box($error ?: $relErr).'<div class="card"><h2>Update</h2><table>'
    .'<tr><td>Installiert</td><td><b>'.h($installed).'</b></td></tr>'
    .'<tr><td>Neueste Version</td><td><b>'.h($rel['version'] ?? '–').'</b></td></tr><tr><td>Quelle</td><td>'.h($repo).'</td></tr></table>';
if ($rel && $newer) {
    $body .= '<p>Eine neuere Version ist verfügbar. Beim Update ist easychurch kurz im Wartungsmodus. Vorher wird ein Datenbank-Backup erstellt, die alte Version bleibt gesichert.</p>'
        .form_open('update').'<button class="btn">Auf Version '.h($rel['version']).' aktualisieren →</button></form>';
} elseif ($rel) {
    $body .= '<p class="ok">✓ easychurch ist auf dem neuesten Stand.</p>'.form_open('finish').'<button class="btn sec">Updater löschen</button></form>';
}
page('Update', 1, $body.'</div>');
