<?php
/**
 * easychurch-bootstrap – index.php zum Einrichten von easychurch.
 *
 * Diese Datei als index.php in den Ordner legen, in dem easychurch laufen soll (z. B. /volume1/web/easychurch/),
 * und den Ordner im Browser aufrufen. Sie lädt den Installer (easychurch-installer.php) vom neuesten Release
 * auf GitHub herunter und startet ihn. Nach der Installation löscht sie sich selbst.
 *
 * GitHub-Token (nur bei privatem Repository nötig):
 *   Trage das Token unten bei EC_TOKEN ein, BEVOR du die Datei auf den Server legst – in DEINER Kopie, nicht im Repository.
 *   Die Version im Repository hat das Feld absichtlich leer: Ein Token im Git-Verlauf wäre dauerhaft lesbar.
 *   Ohne Eintrag fragt die Seite nach dem Token. Fine-grained Token, nur für dieses Repository,
 *   Berechtigung «Contents: Read-only».
 */

declare(strict_types=1);

const EC_BOOTSTRAP = 'easychurch-bootstrap';
const EC_REPO = 'easychurch-ch/easychurch';
const EC_TOKEN = '';   // <- hier das GitHub-Token eintragen (nur in deiner lokalen Kopie)
const EC_INSTALLER = 'easychurch-installer.php';
const EC_LOGO = '__LOGO__';

$dir = __DIR__;
@set_time_limit(300);
@ini_set('display_errors', '0');
if (! @session_start()) {
    @session_save_path(sys_get_temp_dir());
    session_start();
}

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function api_base(): string
{
    return rtrim((string) (getenv('EASYCHURCH_GITHUB_API') ?: 'https://api.github.com'), '/');
}

/** @return array{0:int,1:string,2:string} Status, Inhalt, Fehler */
function http_get(string $url, ?string $token, string $accept, ?string $dest = null): array
{
    $ch = curl_init($url);
    $headers = ['Accept: '.$accept, 'User-Agent: easychurch-bootstrap', 'X-GitHub-Api-Version: 2022-11-28'];
    if ($token) {
        $headers[] = 'Authorization: Bearer '.$token;
    }
    $fh = $dest ? fopen($dest, 'wb') : null;
    curl_setopt_array($ch, [CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_TIMEOUT => 120]);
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
    if ($token && in_array($status, [401, 403, 404], true)) {
        return http_get($url, null, $accept, $dest);   // öffentliches Repository: ohne Token nochmals
    }

    return [$status, $fh ? '' : (string) $body, $err];
}

function csrf(): string
{
    $_SESSION['ecb_csrf'] = $_SESSION['ecb_csrf'] ?? bin2hex(random_bytes(16));

    return $_SESSION['ecb_csrf'];
}

function page(string $body): never
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>easychurch einrichten</title>'
        .'<link rel="icon" href="data:image/webp;base64,'.EC_LOGO.'"><style>'
        .'body{font:15px/1.5 system-ui,sans-serif;background:#f3f5f7;color:#283241;margin:0}main{max-width:620px;margin:32px auto;padding:0 16px}'
        .'.head{display:flex;align-items:center;gap:16px;margin-bottom:6px}.head img{width:72px;height:72px}h1{font-size:24px;margin:0}.sub{color:#5b6674;margin:0}'
        .'.card{background:#fff;border-radius:12px;padding:22px;box-shadow:0 1px 4px #0002;margin:16px 0}h2{font-size:18px;margin:0 0 8px}'
        .'label{display:block;margin:12px 0 4px;font-weight:600}input[type=password],input[type=text]{width:100%;box-sizing:border-box;padding:9px;border:1px solid #b8c0c8;border-radius:8px;font:inherit}'
        .'.hint{font-size:13px;color:#5b6674;margin:4px 0 0}.btn{display:inline-block;margin-top:18px;padding:10px 18px;border:0;border-radius:8px;background:#367591;color:#fff;font:inherit;font-weight:600;cursor:pointer;text-decoration:none}'
        .'.btn.sec{background:#e3e8ec;color:#283241}table{width:100%;border-collapse:collapse}td{padding:5px 4px;border-bottom:1px solid #e3e8ec}'
        .'.ok{color:#2a7d3a;font-weight:600}.bad{color:#b42318;font-weight:600}.err{background:#fde8e6;border-left:4px solid #b42318;padding:10px 12px;border-radius:6px;margin:10px 0}code{background:#eef1f4;padding:1px 5px;border-radius:4px}'
        .'</style></head><body><main><div class="head"><img src="data:image/webp;base64,'.EC_LOGO.'" alt="easychurch"><div><h1>easychurch einrichten</h1><p class="sub">Gemeindeverwaltung – Installation in wenigen Schritten</p></div></div>'
        .$body.'</main></body></html>';
    exit;
}

// ------------------------------------------------------------------ bereits installiert?

if (is_file($dir.'/artisan') && is_file($dir.'/.env')) {
    if (@unlink(__FILE__)) {
        header('Location: '.rtrim(dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')), '/\\').'/login');
        exit;
    }
    page('<div class="card"><h2>easychurch ist hier schon installiert</h2><p>Diese Datei (<code>index.php</code>) wird nicht mehr gebraucht und kann gelöscht werden.</p></div>');
}

// ------------------------------------------------------------------ Voraussetzungen

$checks = [
    ['PHP 8.2 oder neuer', PHP_VERSION_ID >= 80200, PHP_VERSION],
    ['PHP-Erweiterung curl (Download)', extension_loaded('curl'), extension_loaded('curl') ? 'vorhanden' : 'fehlt – im PHP-Profil aktivieren'],
    ['PHP-Erweiterung zip', extension_loaded('zip'), extension_loaded('zip') ? 'vorhanden' : 'fehlt – im PHP-Profil aktivieren'],
    ['Ordner beschreibbar', is_writable($dir), $dir],
];
$blocked = (bool) array_filter($checks, fn ($c) => ! $c[1]);

// ------------------------------------------------------------------ Installer herunterladen

$error = null;
$token = trim(EC_TOKEN) !== '' ? trim(EC_TOKEN) : trim((string) ($_SESSION['ecb_token'] ?? ''));
$post = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($post && ! hash_equals(csrf(), (string) ($_POST['csrf'] ?? ''))) {
    $post = false;
    $error = 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden.';
}

if ($post && ! $blocked) {
    if (trim(EC_TOKEN) === '' && trim((string) ($_POST['token'] ?? '')) !== '') {
        $token = trim((string) $_POST['token']);
        $_SESSION['ecb_token'] = $token;
    }
    [$st, $body, $cerr] = http_get(api_base().'/repos/'.EC_REPO.'/releases/latest', $token ?: null, 'application/vnd.github+json');
    if ($cerr !== '') {
        $error = 'GitHub nicht erreichbar: '.$cerr;
    } elseif ($st === 404) {
        $error = 'Kein Release gefunden. Bei einem privaten Repository fehlt das Token oder es hat kein Leserecht («Contents: Read-only»).';
    } elseif ($st === 401 || $st === 403) {
        $error = 'GitHub hat den Zugriff abgelehnt (Status '.$st.'). Das Token ist ungültig, abgelaufen oder hat keine Berechtigung.';
    } elseif ($st !== 200) {
        $error = 'GitHub antwortete mit Status '.$st.'.';
    } else {
        $asset = null;
        foreach ((json_decode($body, true)['assets'] ?? []) as $a) {
            if (($a['name'] ?? '') === EC_INSTALLER) {
                $asset = $a;
            }
        }
        if (! $asset) {
            $error = 'Das neueste Release enthält die Datei '.EC_INSTALLER.' nicht.';
        } else {
            $tmp = $dir.'/'.EC_INSTALLER.'.tmp';
            [$ds, , $de] = http_get((string) ($asset['url'] ?? $asset['browser_download_url']), $token ?: null, 'application/octet-stream', $tmp);
            $code = $ds === 200 && is_file($tmp) ? (string) file_get_contents($tmp) : '';
            $valid = false;
            if ($code !== '' && str_starts_with($code, '<?php') && str_contains($code, 'easychurch-installer.php – Einzeldatei-Installer')) {
                try {
                    $valid = (bool) token_get_all($code, TOKEN_PARSE);
                } catch (Throwable) {
                    $valid = false;
                }
            }
            if (! $valid) {
                @unlink($tmp);
                $error = 'Der Download des Installers ist fehlgeschlagen (Status '.$ds.') '.$de;
            } elseif (! @rename($tmp, $dir.'/'.EC_INSTALLER)) {
                @unlink($tmp);
                $error = 'Der Installer konnte nicht gespeichert werden (Schreibrechte im Ordner?).';
            } else {
                $_SESSION['ec_boot'] = ['repo' => EC_REPO, 'token' => $token];   // der Installer übernimmt beides
                header('Location: '.EC_INSTALLER);
                exit;
            }
        }
    }
}

// ------------------------------------------------------------------ Anzeige

$rows = '';
foreach ($checks as [$label, $ok, $info]) {
    $rows .= '<tr><td>'.h($label).'</td><td class="'.($ok ? 'ok' : 'bad').'">'.($ok ? '✓' : '✗').'</td><td>'.h($info).'</td></tr>';
}
$haveToken = $token !== '';
$form = '<form method="post"><input type="hidden" name="csrf" value="'.h(csrf()).'">'
    .(trim(EC_TOKEN) === '' && ! $haveToken
        ? '<label>GitHub-Token</label><input type="password" name="token" autocomplete="off"><p class="hint">Nur bei privatem Repository. Fine-grained Token, nur für <code>'.h(EC_REPO).'</code>, Berechtigung «Contents: Read-only». Wird für diese Installation verwendet.</p>'
        : '<p class="ok">✓ GitHub-Token vorhanden.</p>')
    .'<button class="btn"'.($blocked ? ' disabled' : '').'>Installer herunterladen und starten →</button></form>';

page(($error ? '<div class="err" role="alert">'.nl2br(h($error)).'</div>' : '')
    .'<div class="card"><h2>So geht es weiter</h2><p>Diese Seite lädt den Installer von GitHub (<code>'.h(EC_REPO).'</code>) und startet ihn. Der Installer richtet die Datenbank ein, lädt easychurch und führt durch die Konfiguration.</p>'
    .'<table>'.$rows.'</table>'.($blocked ? '<p class="bad">Bitte zuerst die mit ✗ markierten Punkte beheben und die Seite neu laden.</p>' : '').'</div>'
    .'<div class="card">'.$form
    .(is_file($dir.'/'.EC_INSTALLER) ? '<p class="hint">Der Installer ist schon heruntergeladen: <a href="'.h(EC_INSTALLER).'">Installer öffnen</a></p>' : '').'</div>');
