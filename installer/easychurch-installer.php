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
const EC_LOGO = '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';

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

/** Kopf der Seite bis und mit Schritt-Anzeige (auch für die Live-Ausgabe der Einrichtung). */
function page_head(string $title, int $step): string
{
    $steps = [1 => 'Datenbank', 2 => 'Dateien', 3 => 'Konfiguration', 4 => 'Fertig'];
    $nav = '';
    foreach ($steps as $n => $label) {
        $nav .= '<li class="'.($n === $step ? 'on' : ($n < $step ? 'done' : '')).'">'.$n.'. '.h($label).'</li>';
    }

    return '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' – easychurch Installer</title><link rel="icon" href="data:image/webp;base64,'.EC_LOGO.'"><style>'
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
        .'.row{display:flex;gap:12px}.row>div{flex:1}.head{display:flex;align-items:center;gap:16px;margin-bottom:6px}.head img{width:72px;height:72px}.head h1{font-size:24px;margin:0}.sub{color:#5b6674;margin:0}</style></head><body><main><div class="head"><img src="data:image/webp;base64,'.EC_LOGO.'" alt="easychurch"><div><h1>easychurch installieren</h1><p class="sub">Gemeindeverwaltung – Installation in wenigen Schritten</p></div></div>'
        .($step > 0 ? '<ol class="steps">'.$nav.'</ol>' : '');
}

function page(string $title, int $step, string $body): never
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo page_head($title, $step).$body.'</main></body></html>';
    exit;
}

// ------------------------------------------------------------------ Live-Ausgabe (Balken und Konsole)

/** Ausgabe ohne Zwischenspeicher, damit der Browser den Fortschritt sofort sieht. */
function stream_start(): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Accel-Buffering: no');
    @ini_set('zlib.output_compression', '0');
    @ini_set('implicit_flush', '1');
    if (function_exists('apache_setenv')) {
        @apache_setenv('no-gzip', '1');
    }
    while (ob_get_level() > 0) {
        @ob_end_flush();
    }
    ignore_user_abort(true);
}

function emit(string $js): void
{
    // Das Auffüllen sorgt dafür, dass auch Webserver mit Puffer die Zeile sofort weitergeben
    echo '<script>'.$js.'</script>'."\n".'<!--'.str_repeat(' ', 1800).'-->'."\n";
    @ob_flush();
    flush();
}

function jstr(string $s): string
{
    return (string) json_encode($s, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function elog(string $text, string $class = ''): void
{
    emit('ecLog('.jstr($text).','.jstr($class).')');
}

function ebar(int $percent, string $label = ''): void
{
    emit('ecBar('.min(100, max(0, $percent)).','.jstr($label).')');
}

/** Datenbank aufbauen und Konfiguration schreiben – mit Balken und Konsolenausgabe. Beendet das Skript. */
function run_setup(string $dir, array &$S, string $name, string $admin, string $pw, string $url): never
{
    stream_start();
    echo page_head('Einrichtung', 3);
    echo '<div class="card"><h2>3. Einrichtung läuft …</h2><div class="bar"><div id="bar"></div></div><p class="hint" id="lbl">Starte …</p><div id="con" role="log" aria-live="polite"></div><div id="res"></div></div>'
        .'<script>var con=document.getElementById("con"),bar=document.getElementById("bar"),lbl=document.getElementById("lbl");'
        .'function ecLog(t,c){var d=document.createElement("div");d.textContent=t;if(c)d.className=c;con.appendChild(d);con.scrollTop=con.scrollHeight;}'
        .'function ecBar(p,t){bar.style.width=p+"%";if(t)lbl.textContent=t;}'
        .'function ecDone(u){ecBar(100,"Fertig – die Installation wird geprüft …");setTimeout(function(){location.href=u;},900);}'
        .'function ecFail(m,u){document.getElementById("res").innerHTML="<div class=\"err\"></div><a class=\"btn\"></a>";document.querySelector("#res .err").textContent=m;var a=document.querySelector("#res .btn");a.href=u;a.textContent="← Zurück zur Konfiguration";lbl.textContent="Abgebrochen";bar.style.background="#b42318";}</script>'
        .'<!--'.str_repeat(' ', 2000).'-->'."\n";
    @ob_flush();
    flush();

    try {
        ebar(3, 'Angaben prüfen');
        elog('Prüfe die Angaben …');
        if (empty($S['db']) || ! is_file($dir.'/vendor/autoload.php')) {
            $S['step'] = empty($S['db']) ? 1 : 2;
            throw new RuntimeException('Die Angaben aus den vorigen Schritten sind nicht mehr vorhanden (Sitzung abgelaufen oder Dateien fehlen). Bitte ab Schritt '.$S['step'].' wiederholen.');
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
        ebar(8, 'easychurch starten');
        elog('Starte easychurch …');
        chdir($dir);
        require $dir.'/vendor/autoload.php';
        $app = require $dir.'/bootstrap/app.php';
        $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);

        $total = max(1, count(glob($dir.'/database/migrations/*.php') ?: []));
        $done = 0;
        elog('Baue die Datenbank «'.$d['name'].'» auf ('.$total.' Migrationen) …');
        ebar(12, 'Datenbank aufbauen');
        $stream = new class(function (string $msg) use (&$done, $total): void {
            foreach (preg_split('/\R/', preg_replace('/\e\[[0-9;]*m/', '', strip_tags($msg))) as $line) {
                $line = trim((string) preg_replace('/\s*\.{3,}\s*/', '  ', $line));
                if ($line === '') {
                    continue;
                }
                $ok = str_ends_with($line, 'DONE');
                $fail = str_ends_with($line, 'FAIL');
                if ($ok) {
                    $done++;
                    ebar(12 + (int) (78 * min($done, $total) / $total), 'Datenbank aufbauen: '.min($done, $total).' von '.$total);
                }
                elog($line, $ok ? 'ok' : ($fail ? 'bad' : ''));
            }
        }) extends Symfony\Component\Console\Output\Output {
            private string $buf = '';

            public function __construct(private Closure $cb)
            {
                parent::__construct();
            }

            /** Laravel schreibt eine Migration in zwei Teilen (Name …, dann Zeit und DONE): erst bei Zeilenende melden. */
            protected function doWrite(string $message, bool $newline): void
            {
                $this->buf .= $message;
                if ($newline) {
                    ($this->cb)($this->buf);
                    $this->buf = '';
                }
            }
        };
        if ($kernel->call('migrate', ['--force' => true], $stream) !== 0) {
            throw new RuntimeException('Die Datenbank konnte nicht aufgebaut werden (siehe Ausgabe oben).');
        }

        ebar(92, 'Administrator anlegen');
        elog('Lege den Administrator «'.$admin.'» an …');
        $out = new Symfony\Component\Console\Output\BufferedOutput;
        $kernel->call('easychurch:setup', [], $out);
        elog(trim(strip_tags($out->fetch())) ?: 'Administrator angelegt.', 'ok');

        // 2. Erst jetzt die Konfigurationsdateien schreiben (zuerst als .tmp, dann umbenennen)
        ebar(95, 'Konfiguration schreiben');
        elog('Schreibe easychurch.cnf und .env …');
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
            elog($file.' geschrieben.', 'ok');
        }

        $S['app_url'] = $url;
        $S['admin_user'] = $admin;
        $S['done'] = true;
        $S['step'] = 4;
        session_write_close();
        elog('Fertig. Die Installation wird jetzt geprüft …', 'ok');
        emit('ecDone('.jstr((string) $_SERVER['SCRIPT_NAME']).')');
    } catch (Throwable $e) {
        elog('FEHLER: '.$e->getMessage(), 'bad');
        emit('ecFail('.jstr($e->getMessage()).','.jstr((string) $_SERVER['SCRIPT_NAME']).')');
    }
    echo '</main></body></html>';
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
        run_setup($dir, $S, $name, $admin, $pw, $url);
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
