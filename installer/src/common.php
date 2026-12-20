const EC_LOGO = '__LOGO__';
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
