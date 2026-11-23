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
const EC_LOGO = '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';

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
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' – easychurch Updater</title><link rel="icon" href="data:image/webp;base64,'.EC_LOGO.'"><style>'
        .'body{font:15px/1.5 system-ui,sans-serif;background:#f3f5f7;color:#283241;margin:0}main{max-width:680px;margin:24px auto;padding:0 16px}'
        .'h1{font-size:22px;margin:0 0 4px}.card{background:#fff;border-radius:12px;padding:22px;box-shadow:0 1px 4px #0002;margin:14px 0}'
        .'ol.steps{display:flex;gap:6px;list-style:none;padding:0;margin:14px 0;font-size:13px}ol.steps li{flex:1;padding:6px 8px;border-radius:8px;background:#e3e8ec;text-align:center}'
        .'ol.steps li.on{background:#367591;color:#fff;font-weight:600}ol.steps li.done{background:#c9e0c0}'
        .'label{display:block;margin:12px 0 4px;font-weight:600}input[type=text],input[type=password],input[type=number]{width:100%;box-sizing:border-box;padding:9px;border:1px solid #b8c0c8;border-radius:8px;font:inherit}'
        .'.hint{font-size:13px;color:#5b6674;margin:3px 0 0}.btn{margin-top:18px;padding:10px 18px;border:0;border-radius:8px;background:#367591;color:#fff;font:inherit;font-weight:600;cursor:pointer}'
        .'.btn.sec{background:#e3e8ec;color:#283241}table{width:100%;border-collapse:collapse}td{padding:5px 4px;border-bottom:1px solid #e3e8ec}'
        .'.ok{color:#2a7d3a;font-weight:600}.bad{color:#b42318;font-weight:600}.warn{color:#b26a00;font-weight:600}.err{background:#fde8e6;border-left:4px solid #b42318;padding:10px 12px;border-radius:6px;margin:10px 0}'
        .'.note{background:#fff4dc;border-left:4px solid #b26a00;padding:10px 12px;border-radius:6px;margin:10px 0}code{background:#eef1f4;padding:1px 5px;border-radius:4px}'
        .'.row{display:flex;gap:12px}.row>div{flex:1}.head{display:flex;align-items:center;gap:16px;margin-bottom:6px}.head img{width:72px;height:72px}.head h1{font-size:24px;margin:0}.sub{color:#5b6674;margin:0}</style></head><body><main><div class="head"><img src="data:image/webp;base64,'.EC_LOGO.'" alt="easychurch"><div><h1>easychurch aktualisieren</h1><p class="sub">Gemeindeverwaltung – Update auf die neueste Version</p></div></div>'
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

// Der Fortschritt in der Sitzung gehört zu genau diesem Lauf (= dieser Schlüsseldatei). Stammt er von einem früheren Versuch,
// wird alles verworfen, auch die Anmeldung: Ein neuer Lauf beginnt immer bei null und verlangt den Schlüssel.
if (($S["run"] ?? null) !== hash("sha256", $expectedKey)) {
    $S = ["run" => hash("sha256", $expectedKey)];
}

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
