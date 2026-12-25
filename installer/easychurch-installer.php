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

const EC_LOGO = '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';
const EC_BUDGET_SECONDS = 15;   // Länge einer Anfrage: kürzer als jedes übliche Zeitlimit von Webserver und Proxy

// ------------------------------------------------------------------ Hilfsfunktionen

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function api_base(): string
{
    return rtrim((string) (getenv('EASYCHURCH_GITHUB_API') ?: 'https://api.github.com'), '/');
}

/** Zeit in Sekunden, die eine einzelne Anfrage höchstens arbeiten soll (zum Testen über Umgebungsvariable änderbar). */
function budget(): float
{
    return max(1.0, (float) (getenv('EASYCHURCH_INSTALLER_BUDGET') ?: EC_BUDGET_SECONDS));
}

/** HTTP-Abfrage per curl (Text). @return array{0:int,1:string,2:string} Status, Inhalt, Fehler */
function http_get(string $url, ?string $token = null, string $accept = 'application/vnd.github+json', ?string $unused = null, int $timeout = 30): array
{
    $ch = curl_init($url);
    $headers = ['Accept: '.$accept, 'User-Agent: easychurch-'.strtolower(EC_TOOL), 'X-GitHub-Api-Version: 2022-11-28'];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    curl_setopt_array($ch, [CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => $timeout, CURLOPT_RETURNTRANSFER => true]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($token && in_array($status, [401, 403, 404], true)) {
        return http_get($url, null, $accept, $unused, $timeout);   // öffentliches Repository: abgelaufener oder fremder Token soll nicht stören
    }

    return [$status, (string) $body, $err];
}

/**
 * Datei in Teilen laden: setzt bei $offset fort (HTTP Range) und läuft höchstens $seconds. So bleibt jede Anfrage kurz.
 *
 * @return array{status:int,errno:int,error:string,size:int} Status, curl-Fehlernummer (28 = Zeitbudget abgelaufen, normal), Dateigrösse jetzt
 */
function http_download(string $url, ?string $token, string $dest, int $offset, float $seconds): array
{
    $fh = fopen($dest, $offset > 0 ? 'c+b' : 'wb');
    if (! $fh) {
        return ['status' => 0, 'errno' => 0, 'error' => 'Datei nicht schreibbar: '.$dest, 'size' => 0];
    }
    $ch = curl_init($url);
    $headers = ['Accept: application/octet-stream', 'User-Agent: easychurch-'.strtolower(EC_TOOL)];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    $status = 0;
    $started = false;
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => max(2, (int) ceil($seconds)),
        CURLOPT_HEADERFUNCTION => function ($c, string $line) use (&$status): int {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            }

            return strlen($line);
        },
        CURLOPT_WRITEFUNCTION => function ($c, string $data) use (&$status, &$started, $fh, &$offset): int {
            if ($status >= 400) {
                return strlen($data);   // Fehlerseite nicht in die Datei schreiben
            }
            if (! $started) {
                $started = true;
                if ($offset > 0 && $status === 200) {
                    ftruncate($fh, 0);   // Server ignoriert Range: von vorn
                    $offset = 0;
                }
                fseek($fh, $offset);
            }
            fwrite($fh, $data);

            return strlen($data);
        },
    ]);
    if ($offset > 0) {
        curl_setopt($ch, CURLOPT_RANGE, $offset.'-');
    }
    curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $status = $status ?: (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    fflush($fh);
    fclose($fh);
    clearstatcache(true, $dest);
    if ($token && in_array($status, [401, 403, 404], true)) {
        return http_download($url, null, $dest, $offset, $seconds);   // öffentliches Repository: ohne Token nochmals
    }

    return ['status' => $status, 'errno' => $errno, 'error' => $error, 'size' => is_file($dest) ? (int) filesize($dest) : 0];
}

/** Neuestes Release: Version, zip (Adresse, Grösse), sha256-Adresse. @return array{0:?array,1:?string} */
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

    return [['version' => ltrim((string) ($j['tag_name'] ?? ''), 'vV'), 'zip' => $zip['url'] ?? $zip['browser_download_url'], 'size' => (int) ($zip['size'] ?? 0),
        'sha' => $sha['url'] ?? ($sha['browser_download_url'] ?? null), 'name' => $zip['name'], 'url' => $j['html_url'] ?? null], null];
}

/**
 * Zip in Teilen auslegen: ab Eintrag $i, höchstens bis $deadline. Schützt vor Pfaden ausserhalb des Ordners
 * und überschreibt keine Konfiguration. @return string Fehlertext oder ''
 */
function extract_batch(string $zipFile, string $target, int &$i, float $deadline, int &$total): string
{
    $zip = new ZipArchive;
    if ($zip->open($zipFile) !== true) {
        return 'Das Archiv lässt sich nicht öffnen.';
    }
    $total = $zip->numFiles;
    $skip = ['.env', 'easychurch.cnf', '.kooldb.cnf'];
    for (; $i < $total; $i++) {
        if (microtime(true) > $deadline) {
            break;
        }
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

/** Wert für die .env: einfach, in einfachen Anführungszeichen (Sonderzeichen wie $ # Leerzeichen) oder in doppelten mit Maskierung. */
function env_quote(string $value): string
{
    $value = str_replace(["\r", "\n"], '', $value);
    if ($value === '' || preg_match('/^[A-Za-z0-9_.:\/@+=-]+$/', $value)) {
        return $value;
    }
    if (! str_contains($value, "'") && ! str_contains($value, '\\')) {
        return "'".$value."'";
    }

    return '"'.preg_replace('/(["\\\\$])/', '\\\\$1', $value).'"';
}

function set_env_line(string $text, string $key, string $value): string
{
    $line = $key.'='.env_quote($value);
    $re = '/^'.preg_quote($key, '/').'=.*$/m';

    return preg_match($re, $text) ? (string) preg_replace_callback($re, fn () => $line, $text) : rtrim($text)."\n".$line."\n";
}

/** .env lesen: Schlüssel → Wert (Anführungszeichen entfernt, Kommentare und Leerzeilen ignoriert). @return array<string,string> */
function env_read(string $file): array
{
    $out = [];
    foreach (is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [] as $line) {
        if (! preg_match('/^\s*(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*?)\s*$/', $line, $m)) {
            continue;
        }
        $v = $m[2];
        if (strlen($v) >= 2 && ($v[0] === '"' || $v[0] === "'") && substr($v, -1) === $v[0]) {
            $q = $v[0];
            $v = substr($v, 1, -1);
            if ($q === '"') {
                $v = (string) preg_replace_callback('/\\\\(["\\\\$])/', fn ($x) => $x[1], $v);
            }
        } else {
            $v = trim((string) preg_replace('/\s+#.*$/', '', $v));
        }
        $out[$m[1]] = $v;
    }

    return $out;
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

// ------------------------------------------------------------------ Seite

/** Kopf der Seite bis und mit Schritt-Anzeige. */
function page_head(string $title, int $step): string
{
    $nav = '';
    foreach (EC_STEPS as $n => $label) {
        $nav .= '<li class="'.($n === $step ? 'on' : ($n < $step ? 'done' : '')).'">'.$n.'. '.h($label).'</li>';
    }

    return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' – easychurch '.EC_TOOL.'</title><link rel="icon" href="data:image/webp;base64,'.EC_LOGO.'"><style>'
        .'body{font:15px/1.5 system-ui,sans-serif;background:#f3f5f7;color:#283241;margin:0}main{max-width:680px;margin:24px auto;padding:0 16px}'
        .'h1{font-size:22px;margin:0 0 4px}.card{background:#fff;border-radius:12px;padding:22px;box-shadow:0 1px 4px #0002;margin:14px 0}'
        .'ol.steps{display:flex;gap:6px;list-style:none;padding:0;margin:14px 0;font-size:13px}ol.steps li{flex:1;padding:6px 8px;border-radius:8px;background:#e3e8ec;text-align:center}'
        .'ol.steps li.on{background:#367591;color:#fff;font-weight:600}ol.steps li.done{background:#c9e0c0}'
        .'label{display:block;margin:12px 0 4px;font-weight:600}input[type=text],input[type=password],input[type=number]{width:100%;box-sizing:border-box;padding:9px;border:1px solid #b8c0c8;border-radius:8px;font:inherit}'
        .'.hint{font-size:13px;color:#5b6674;margin:3px 0 0}.btn{display:inline-block;margin-top:18px;padding:10px 18px;border:0;border-radius:8px;background:#367591;color:#fff;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}'
        .'.btn.sec{background:#e3e8ec;color:#283241}table{width:100%;border-collapse:collapse}td{padding:5px 4px;border-bottom:1px solid #e3e8ec}'
        .'.ok{color:#2a7d3a;font-weight:600}.bad{color:#b42318;font-weight:600}.warn{color:#b26a00;font-weight:600}.err{background:#fde8e6;border-left:4px solid #b42318;padding:10px 12px;border-radius:6px;margin:10px 0}'
        .'.note{background:#fff4dc;border-left:4px solid #b26a00;padding:10px 12px;border-radius:6px;margin:10px 0}code{background:#eef1f4;padding:1px 5px;border-radius:4px}'
        .'.bar{background:#e3e8ec;border-radius:8px;height:14px;overflow:hidden}#bar{height:100%;width:0;background:#367591;transition:width .3s}'
        .'#con{background:#1f2733;color:#d7dee6;border-radius:8px;padding:12px;height:230px;overflow:auto;font:12px/1.5 ui-monospace,Consolas,monospace;margin:12px 0 0}#con div{white-space:pre-wrap}#con .ok{color:#8fd19e;font-weight:400}#con .bad{color:#ff9b93;font-weight:400}'
        .'.row{display:flex;gap:12px}.row>div{flex:1}.head{display:flex;align-items:center;gap:16px;margin-bottom:6px}.head img{width:72px;height:72px}.head h1{font-size:24px;margin:0}.sub{color:#5b6674;margin:0}</style></head><body><main><div class="head"><img src="data:image/webp;base64,'.EC_LOGO.'" alt="easychurch"><div><h1>'.EC_HEADLINE.'</h1><p class="sub">'.EC_SUB.'</p></div></div>'
        .($step > 0 ? '<ol class="steps">'.$nav.'</ol>' : '');
}

function page(string $title, int $step, string $body): never
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo page_head($title, $step).$body.'</main></body></html>';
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

function redirect(string $url): never
{
    header('Location: '.$url);
    exit;
}

// ------------------------------------------------------------------ Aufgaben in kurzen Anfragen (Balken und Konsole)
//
// Lange Vorgänge (Download, Auslegen, Datenbank aufbauen) laufen nicht in einer einzigen Anfrage, sondern als Folge kurzer Anfragen
// von je etwa 15 Sekunden. Jede Aufgabe merkt sich ihren Stand in der Sitzung und kann beliebig oft aufgerufen werden: Bricht eine
// Anfrage ab (Zeitlimit von Webserver oder Proxy), versucht die Seite es einfach nochmals und macht dort weiter.

/** @var list<array{0:string,1:string}> */
$GLOBALS['ec_log'] = [];

function tlog(string $text, string $class = ''): void
{
    $GLOBALS['ec_log'][] = [$text, $class];
}

function task_reply(array $data): never
{
    $GLOBALS['ec_in_task'] = false;
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data + ['log' => $GLOBALS['ec_log']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Aufgabe läuft weiter ($done = false) oder ist fertig. $pct = Fortschritt dieser Aufgabe in Prozent. */
function task_ok(float $pct, bool $done, string $label = ''): never
{
    task_reply(['ok' => true, 'done' => $done, 'pct' => max(0, min(100, $pct)), 'label' => $label]);
}

function task_fail(string $message): never
{
    tlog('FEHLER: '.$message, 'bad');
    task_reply(['ok' => false, 'error' => $message]);
}

/** Schwere PHP-Fehler in einer Aufgabe als Fehlermeldung zurückgeben (sonst käme eine leere Antwort). */
function register_task_shutdown(): void
{
    register_shutdown_function(function (): void {
        $e = error_get_last();
        if (! empty($GLOBALS['ec_in_task']) && $e && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR], true)) {
            if (! headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['ok' => false, 'error' => 'PHP-Fehler: '.$e['message'].' ('.basename($e['file']).':'.$e['line'].'). Mögliche Ursache: zu wenig Speicher oder Zeit im PHP-Profil.', 'log' => $GLOBALS['ec_log']], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        } elseif ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR, E_CORE_ERROR], true) && empty($GLOBALS['ec_in_task'])) {
            if (! headers_sent()) {
                header('Content-Type: text/html; charset=utf-8');
            }
            echo '<div style="font:15px system-ui;margin:24px;padding:14px;border-left:4px solid #b42318;background:#fde8e6"><b>Das Programm ist abgestürzt:</b><br>'
                .htmlspecialchars($e['message'].' ('.basename($e['file']).':'.$e['line'].')', ENT_QUOTES, 'UTF-8')
                .'<br><br>Mögliche Ursachen: zu wenig Speicher oder Zeit im PHP-Profil, oder eine fehlende PHP-Erweiterung. Die Seite neu laden und es erneut versuchen.</div>';
        }
    });
}

/**
 * Seite, die eine Folge von Aufgaben abarbeitet (Balken und Konsole).
 *
 * @param list<array{0:string,1:string,2:int}> $tasks Name, Beschriftung, Gewicht
 */
function runner_page(string $title, int $step, string $heading, array $tasks, string $doneUrl, ?string $abortUrl): never
{
    $js = (fn ($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo page_head($title, $step)
        .'<div class="card"><h2 id="ttl">'.h($heading).' …</h2><div class="bar"><div id="bar"></div></div><p class="hint" id="lbl">Starte …</p><div id="con" role="log" aria-live="polite"></div><div id="res"></div>'
        .'<noscript><p class="bad">Diese Seite braucht JavaScript.</p></noscript></div>'
        .'<script>(function(){'
        .'var T='.$js(array_map(fn ($t) => ['name' => $t[0], 'label' => $t[1], 'w' => $t[2]], $tasks)).',CSRF='.$js(csrf()).',DONE='.$js($doneUrl).',ABORT='.$js($abortUrl).';'
        .'var con=document.getElementById("con"),bar=document.getElementById("bar"),lbl=document.getElementById("lbl"),res=document.getElementById("res");'
        .'function log(t,c){var d=document.createElement("div");d.textContent=t;if(c)d.className=c;con.appendChild(d);con.scrollTop=con.scrollHeight;}'
        .'function setBar(p){bar.style.width=Math.max(0,Math.min(100,p))+"%";}'
        .'function sleep(ms){return new Promise(function(r){setTimeout(r,ms);});}'
        .'function fail(m){log("FEHLER: "+m,"bad");bar.style.background="#b42318";lbl.textContent="Abgebrochen";'
        .'res.innerHTML="<div class=\"err\"></div><a class=\"btn\" href=\"#\" id=\"retry\">Erneut versuchen</a> <a class=\"btn sec\" id=\"back\"></a>";'
        .'res.querySelector(".err").textContent=m;document.getElementById("retry").onclick=function(e){e.preventDefault();location.reload();};'
        .'var b=document.getElementById("back");if(ABORT){b.href=ABORT;b.textContent="← Zurück";}else{b.remove();}}'
        .'async function post(task){var r=await fetch(location.pathname,{method:"POST",credentials:"same-origin",cache:"no-store",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams({csrf:CSRF,task:task}).toString()});'
        .'var t=await r.text();try{return JSON.parse(t);}catch(e){throw new Error("HTTP "+r.status+(r.status==504?" (Zeitüberschreitung)":""));}}'
        .'async function run(){var total=T.reduce(function(a,t){return a+t.w;},0),base=0;'
        .'for(var k=0;k<T.length;k++){var t=T[k];lbl.textContent=t.label;var fails=0;'
        .'for(;;){var j;try{j=await post(t.name);}catch(e){if(++fails>8){fail("Die Verbindung zum Server ist abgebrochen ("+e.message+").");return;}'
        .'log("… keine Antwort ("+e.message+"), neuer Versuch "+fails+" von 8","warn");await sleep(3000);continue;}'
        .'fails=0;(j.log||[]).forEach(function(l){log(l[0],l[1]);});'
        .'if(!j.ok){fail(j.error||"Unbekannter Fehler");return;}'
        .'if(j.label)lbl.textContent=j.label;setBar((base+t.w*(j.pct||0)/100)/total*100);if(j.done)break;}'
        .'base+=t.w;setBar(base/total*100);}'
        .'lbl.textContent="Fertig – weiter …";log("Fertig.","ok");setTimeout(function(){location.href=DONE;},700);}'
        .'run();})();</script></main></body></html>';
    exit;
}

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
