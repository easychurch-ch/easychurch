<?php
/**
 * easychurch-updater.php – Einzeldatei-Updater.
 *
 * Diese Datei in den Ordner von easychurch legen (dorthin, wo `artisan` liegt) und im Browser aufrufen.
 * Der Updater prüft, ob auf GitHub eine neuere Version freigegeben ist, und spielt sie ein:
 *   Wartungsmodus an → Datenbank-Backup → Release laden und prüfen → Dateien austauschen (alte Version bleibt gesichert)
 *   → Datenbank aktualisieren → Wartungsmodus aus.
 * Nicht angetastet werden .env, easychurch.cnf, .kooldb.cnf, storage/, plugins/, plugin-data/ und public/uploads/.
 * Am Ende löscht sich der Updater selbst; für das nächste Update die Datei neu herunterladen.
 *
 * Lange Schritte laufen in vielen kurzen Anfragen mit Balken und Konsole, damit kein Zeitlimit von Webserver oder Proxy greift.
 *
 * Zugang: Schlüssel aus der Datei easychurch-updater.key.php (nur im Dateisystem lesbar, nicht über das Web).
 *
 * Diese Datei wird aus installer/src/ erzeugt (php installer/build.php). Änderungen bitte dort machen.
 */

declare(strict_types=1);

const EC_TOOL = 'Updater';
const EC_HEADLINE = 'easychurch aktualisieren';
const EC_SUB = 'Gemeindeverwaltung – Update auf die neueste Version';
const EC_STEPS = [1 => 'Prüfen', 2 => 'Aktualisieren', 3 => 'Fertig'];
const EC_DEFAULT_REPO = 'easychurch-ch/easychurch';
const EC_KEY_FILE = 'easychurch-updater.key.php';
const EC_AUTO_FILE = 'easychurch-updater.auto.php';   // Einmal-Token der Anwendung («Jetzt aktualisieren»): 5 Minuten gültig, wird beim ersten Gebrauch gelöscht

$dir = __DIR__;
@set_time_limit(0);
@ini_set('display_errors', '0');
@ini_set('memory_limit', '512M');
if (! @session_start()) {
    @session_save_path(sys_get_temp_dir());
    session_start();
}
$S = &$_SESSION['ecu'];
$S = $S ?? [];

// @@COMMON@@

register_task_shutdown();

// ------------------------------------------------------------------ Updater-Funktionen

function self_delete(string $dir): void
{
    @unlink($dir.'/'.EC_KEY_FILE);
    @unlink($dir.'/'.EC_AUTO_FILE);
    @unlink(__FILE__);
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

/** Repository und Token der Update-Prüfung: .env zuerst, sonst das ältere easychurch.cnf. @return array{0:string,1:?string} */
function update_settings(string $dir): array
{
    $env = env_read($dir.'/.env');
    $cnf = read_cnf($dir);
    $repo = trim((($env['EASYCHURCH_UPDATE_REPO'] ?? '') ?: (string) ($cnf['update']['repo'] ?? ''))) ?: EC_DEFAULT_REPO;
    $token = trim(trim((($env['EASYCHURCH_UPDATE_TOKEN'] ?? '') ?: (string) ($cnf['update']['token'] ?? ''))), " \t\"'") ?: null;

    return [$repo, $token];
}

/**
 * Ältere Installationen: Werte aus easychurch.cnf in die .env übernehmen und die cnf als easychurch-alt.cnf beiseitelegen.
 * Nur wenn die .env noch keine Datenbank-Angaben hat; vorhandene Werte der .env bleiben. Bei jedem Zweifel passiert nichts.
 */
function migrate_legacy_cnf(string $dir): void
{
    $cnfFile = $dir.'/easychurch.cnf';
    $envFile = $dir.'/.env';
    if (! is_file($cnfFile) || ! is_file($envFile) || ! is_writable($envFile) || ! is_writable($dir)) {
        return;
    }
    $env = env_read($envFile);
    $cnf = @parse_ini_file($cnfFile, true, INI_SCANNER_RAW);
    if (($env['DB_DATABASE'] ?? '') !== '' || ! is_array($cnf) || empty($cnf['database']['name']) || empty($cnf['database']['user'])) {
        return;
    }
    $v = fn (string $sec, string $k): string => trim((string) ($cnf[$sec][$k] ?? ''), " \t\"'");
    $map = ['DB_HOST' => $v('database', 'host'), 'DB_PORT' => $v('database', 'port'), 'DB_DATABASE' => $v('database', 'name'), 'DB_USERNAME' => $v('database', 'user'), 'DB_PASSWORD' => $v('database', 'password'),
        'EASYCHURCH_ADMIN_USER' => $v('site', 'admin_user'), 'EASYCHURCH_ADMIN_PASSWORD' => $v('site', 'admin_password'), 'EASYCHURCH_SITE_NAME' => $v('site', 'name'),
        'EASYCHURCH_UPDATE_REPO' => $v('update', 'repo'), 'EASYCHURCH_UPDATE_TOKEN' => $v('update', 'token'), 'EASYCHURCH_RESET_ON_DEPLOY' => $v('deploy', 'reset_on_deploy')];
    $text = (string) file_get_contents($envFile);
    $moved = [];
    foreach ($map as $k => $val) {
        if ($val === '' || ($env[$k] ?? '') !== '') {
            continue;   // nichts zu übernehmen, oder die .env hat den Wert schon
        }
        $text = set_env_line($text, $k, $val);
        $moved[] = $k;
    }
    if (@file_put_contents($envFile.'.tmp', $text) === false || ! @rename($envFile.'.tmp', $envFile)) {
        @unlink($envFile.'.tmp');
        tlog('Die Werte aus easychurch.cnf konnten nicht in die .env übernommen werden (Schreibrechte). Alles bleibt wie es war.', 'warn');

        return;
    }
    // Gegenprobe: liest die .env jetzt dieselben Zugangsdaten?
    $back = env_read($envFile);
    if (($back['DB_DATABASE'] ?? '') !== $v('database', 'name') || ($back['DB_USERNAME'] ?? '') !== $v('database', 'user') || ($back['DB_PASSWORD'] ?? '') !== $v('database', 'password')) {
        tlog('Die Übernahme in die .env hat die Zugangsdaten verändert – easychurch.cnf bleibt deshalb liegen.', 'warn');

        return;
    }
    @rename($cnfFile, $dir.'/easychurch-alt.cnf');
    tlog('Einstellungen aus easychurch.cnf in die .env übernommen ('.count($moved).' Werte). Die alte Datei liegt jetzt als easychurch-alt.cnf da und kann gelöscht werden.', 'ok');
}
/** Die installierte Anwendung im selben Prozess starten (mit ihrer eigenen .env und easychurch.cnf). */
function boot_installed(string $dir): Illuminate\Contracts\Console\Kernel
{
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

function maintenance(string $dir, bool $on): void
{
    $file = $dir.'/storage/framework/down';
    if ($on) {
        // Fertige Seite als «template»: Laravel liefert sie aus, ohne Ansichten oder Datenbank zu brauchen (mitten im Update sicher)
        @file_put_contents($file, json_encode(['except' => [], 'redirect' => null, 'retry' => 60, 'refresh' => 60, 'secret' => null, 'status' => 503, 'template' => maintenance_page()]));
    } else {
        @unlink($file);
        @unlink($dir.'/storage/framework/maintenance.php');
    }
}

/** Wartungsseite während des Updates (gleiches Aussehen wie resources/views/errors/503.blade.php, ohne Name der Instanz). */
function maintenance_page(): string
{
    $css = '*{box-sizing:border-box}html,body{margin:0;min-height:100%}'
        .'body{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#1f2933;'
        .'background:radial-gradient(1200px 600px at 10% -10%,#e0ecff 0%,transparent 60%),radial-gradient(900px 500px at 110% 110%,#fde8d7 0%,transparent 55%),#f5f7fa}'
        .'.mt-card{width:100%;max-width:520px;background:#fff;border-radius:18px;overflow:hidden;box-shadow:0 20px 50px -20px rgba(15,23,42,.35),0 2px 6px rgba(15,23,42,.06)}'
        .'.mt-head{background:#1f2a37;padding:22px 28px;display:flex;align-items:center;justify-content:center}.mt-head img{max-height:56px;max-width:240px}'
        .'.mt-body{padding:30px 32px 32px;text-align:center}'
        .'.mt-icon{width:68px;height:68px;margin:0 auto 16px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:#eef4ff;color:#2563eb;animation:mt-tilt 2.4s ease-in-out infinite}'
        .'h1{font-size:26px;line-height:1.25;margin:0 0 10px}.mt-lead{font-size:17px;line-height:1.55;margin:0;color:#334155}'
        .'.mt-small{font-size:14px;color:#64748b;margin:18px 0 0;display:flex;align-items:center;justify-content:center;gap:8px}'
        .'.mt-dot{width:8px;height:8px;border-radius:50%;background:#22c55e;flex:none;animation:mt-pulse 1.6s ease-in-out infinite}'
        .'@keyframes mt-tilt{0%,100%{transform:rotate(-8deg)}50%{transform:rotate(8deg)}}@keyframes mt-pulse{0%,100%{opacity:.35}50%{opacity:1}}'
        .'@media (prefers-reduced-motion:reduce){.mt-icon,.mt-dot{animation:none}}'
        .'@media (prefers-color-scheme:dark){body{color:#e5e7eb;background:radial-gradient(1200px 600px at 10% -10%,#1e293b 0%,transparent 60%),#0f172a}'
        .'.mt-card{background:#111827}.mt-head{background:#0b1220}.mt-lead{color:#cbd5e1}.mt-small{color:#94a3b8}.mt-icon{background:#1e3a8a;color:#bfdbfe}}';
    $icon = '<svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>';

    return '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        .'<meta http-equiv="refresh" content="60"><meta name="robots" content="noindex"><title>Wartungsarbeiten</title><style>'.$css.'</style></head><body>'
        .'<main class="mt-card"><header class="mt-head"><img src="data:image/webp;base64,'.EC_LOGO.'" alt="easychurch"></header><div class="mt-body">'
        .'<div class="mt-icon" aria-hidden="true">'.$icon.'</div><h1>Wir sind gleich wieder da</h1>'
        .'<p class="mt-lead">Wir verbessern gerade diese Webseite für dich. Deshalb ist sie für einen Moment nicht erreichbar.</p>'
        .'<p class="mt-small"><span class="mt-dot"></span> Die Seite lädt automatisch neu, sobald wir fertig sind. Danke für deine Geduld!</p>'
        .'</div></main></body></html>';
}

/** Datenbank-Sicherung als reine SQL-Datei (ohne zlib) über die gestartete Anwendung. @return string Dateiname */
function plain_sql_backup(string $dir): string
{
    @mkdir($dir.'/storage/app/backups', 0775, true);
    $name = 'pre-update-'.date('Y-m-d-His').'.sql';
    $f = fopen($dir.'/storage/app/backups/'.$name, 'wb');
    $pdo = \Illuminate\Support\Facades\DB::connection()->getPdo();
    fwrite($f, "-- easychurch Backup {$name}\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n");
    foreach (\Illuminate\Support\Facades\Schema::getTables() as $t) {
        $table = $t['name'];
        $create = (array) \Illuminate\Support\Facades\DB::selectOne("SHOW CREATE TABLE `{$table}`");
        fwrite($f, "DROP TABLE IF EXISTS `{$table}`;\n".array_values($create)[1].";\n\n");
        foreach (\Illuminate\Support\Facades\DB::table($table)->cursor() as $row) {
            fwrite($f, "INSERT INTO `{$table}` VALUES (".implode(',', array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), (array) $row)).");\n");
        }
        fwrite($f, "\n");
    }
    fwrite($f, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($f);

    return $name;
}

/** Dateien austauschen; alte Version nach $backup verschieben. Bei Fehler zurückrollen. @return string Fehlertext oder '' */
function swap_files(string $dir, string $new, string $backup): string
{
    $protected = ['.env', 'easychurch.cnf', '.kooldb.cnf', 'storage', 'plugins', 'plugin-data', 'easychurch-updater.php', 'easychurch-updater.key.php', 'easychurch-updater.auto.php', 'easychurch-installer.php'];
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

/** Folgen von Aufgaben: Überschrift, Schritt, Aufgaben (Name, Beschriftung, Gewicht). */
function runner_def(): array
{
    return ['Update läuft', 2, [['down', 'Wartungsmodus einschalten', 1], ['backup', 'Datenbank sichern', 10], ['fetch', 'Release ermitteln', 2], ['download', 'Release herunterladen', 28], ['verify', 'Prüfsumme prüfen', 3],
        ['extract', 'Dateien auslegen', 25], ['swap', 'Dateien austauschen', 4], ['migrate', 'Datenbank aktualisieren', 22], ['finish', 'Abschliessen', 5]]];
}

function run_update_task(string $task, string $dir, array &$S): never
{
    $GLOBALS['ec_in_task'] = true;
    $tmpDir = $dir.'/storage/app/update-tmp';
    $zip = $tmpDir.'/release.zip';
    $new = $tmpDir.'/new';
    [$repo, $token] = update_settings($dir);
    $upd = $S['upd'] ?? [];
    try {
        switch ($task) {
            case 'down':
                @mkdir($new, 0775, true);
                maintenance($dir, true);
                tlog('Wartungsmodus ist eingeschaltet.', 'ok');
                task_ok(100, true);

            case 'backup':
                if (! empty($upd['backup'])) {
                    task_ok(100, true);
                }
                $kernel = boot_installed($dir);
                $out = line_output();
                if (! function_exists('gzopen')) {
                    // PHP ohne zlib: das Backup der installierten (älteren) Version braucht gzip. Deshalb hier eine reine SQL-Sicherung; die neue Version kann das selbst.
                    tlog('PHP-Erweiterung zlib fehlt (in Web Station unter Skriptsprache → PHP-Profil → Erweiterungen aktivieren). Die Sicherung wird als reine SQL-Datei geschrieben.', 'warn');
                    plain_sql_backup($dir);
                } elseif ($kernel->call('easychurch:backup', ['kind' => 'pre-update'], $out) !== 0) {
                    task_fail('Das Datenbank-Backup ist fehlgeschlagen.');
                }
                $backups = glob($dir.'/storage/app/backups/pre-update-*.sql{,.gz}', GLOB_BRACE) ?: [];
                rsort($backups);
                $S['upd']['backup'] = $backups ? basename($backups[0]) : '(nicht gefunden)';
                tlog('Backup: '.$S['upd']['backup'], 'ok');
                task_ok(100, true);

            case 'fetch':
                [$rel, $e] = latest_release($repo, $token);
                if ($e) {
                    task_fail($e);
                }
                if (! $rel['sha']) {
                    task_fail('Das Release enthält keine Prüfsumme (.sha256).');
                }
                [$ss, $sb] = http_get($rel['sha'], $token, 'application/octet-stream');
                $want = strtolower(substr(trim($sb), 0, 64));
                if ($ss !== 200 || ! preg_match('/^[0-9a-f]{64}$/', $want)) {
                    task_fail('Die Prüfsumme konnte nicht gelesen werden (Status '.$ss.').');
                }
                if (($S['rel']['version'] ?? null) !== $rel['version']) {
                    @unlink($zip);
                    $S['ex_i'] = 0;
                    $S['dl_stall'] = 0;
                }
                $S['rel'] = $rel + ['sha256' => $want];
                tlog('Version '.$rel['version'].' gefunden ('.($rel['size'] ? round($rel['size'] / 1048576, 1).' MB' : 'Grösse unbekannt').')', 'ok');
                task_ok(100, true);

            case 'download':
                $rel = $S['rel'] ?? task_fail('Release unbekannt – bitte «Erneut versuchen».');
                $size = (int) $rel['size'];
                $have = is_file($zip) ? (int) filesize($zip) : 0;
                if ($size > 0 && $have >= $size) {
                    task_ok(100, true);
                }
                @mkdir($tmpDir, 0775, true);
                $r = http_download($rel['zip'], $token, $zip, $have, budget());
                if ($r['status'] >= 400) {
                    task_fail('Download fehlgeschlagen (Status '.$r['status'].').');
                }
                if ($r['errno'] !== 0 && $r['errno'] !== 28) {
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
                if (! is_file($zip)) {
                    task_fail('Das heruntergeladene Archiv fehlt – bitte «Erneut versuchen».');
                }
                if (! hash_equals((string) ($S['rel']['sha256'] ?? ''), hash_file('sha256', $zip))) {
                    @unlink($zip);
                    $S['ex_i'] = 0;
                    task_fail('Die Prüfsumme stimmt nicht – der Download war beschädigt. «Erneut versuchen» lädt die Datei neu.');
                }
                tlog('Prüfsumme stimmt überein.', 'ok');
                task_ok(100, true);

            case 'extract':
                @mkdir($new, 0775, true);
                $i = (int) ($S['ex_i'] ?? 0);
                $total = 0;
                if ($err = extract_batch($zip, $new, $i, microtime(true) + budget(), $total)) {
                    task_fail($err);
                }
                $S['ex_i'] = $i;
                $done = $i >= $total;
                if ($done && (! is_file($new.'/artisan') || ! is_file($new.'/VERSION'))) {
                    task_fail('Das Archiv enthält keine vollständige easychurch-Version.');
                }
                tlog($i.' von '.$total.' Dateien ausgelegt');
                task_ok(100 * $i / max(1, $total), $done);

            case 'swap':
                if (! empty($S['upd']['swapped'])) {
                    task_ok(100, true);
                }
                $installed = trim((string) file_get_contents($dir.'/VERSION'));
                $backupDir = $dir.'/storage/app/update-backup/'.$installed.'-'.date('Ymd-His');
                if ($sw = swap_files($dir, $new, $backupDir)) {
                    task_fail($sw);
                }
                $S['upd']['swapped'] = true;
                $S['upd']['files_backup'] = 'storage/app/update-backup/'.basename($backupDir);
                rrmdir($tmpDir);
                // nur die letzten zwei gesicherten Versionen behalten
                $old = glob($dir.'/storage/app/update-backup/*', GLOB_ONLYDIR) ?: [];
                sort($old);
                foreach (array_slice($old, 0, max(0, count($old) - 2)) as $o) {
                    rrmdir($o);
                }
                tlog('Die alte Version liegt gesichert in '.$S['upd']['files_backup'].'.', 'ok');
                task_ok(100, true);

            case 'migrate':
                if (function_exists('opcache_reset')) {
                    @opcache_reset();
                }
                $deadline = microtime(true) + budget();
                $kernel = boot_installed($dir);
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
                        tlog('Zurück zur alten Version: Dateien aus '.($S['upd']['files_backup'] ?? 'storage/app/update-backup/').' zurückkopieren und das Backup '.($S['upd']['backup'] ?? '').' (storage/app/backups/) einspielen.');
                        task_fail('Die Datenbank konnte nicht aktualisiert werden (siehe Ausgabe oben). easychurch bleibt im Wartungsmodus.');
                    }
                    $n++;
                }
                $left = count($pending) - $n;
                $pendingCount = count($pending);
                if ($pendingCount === 0) {
                    tlog('Die Datenbank ist auf dem neuesten Stand.', 'ok');
                }
                task_ok($pendingCount ? 100 * ($pendingCount - $left) / $pendingCount : 100, $left === 0, $pendingCount ? 'Datenbank aktualisieren: '.($pendingCount - $left).' von '.$pendingCount : '');

            case 'finish':
                migrate_legacy_cnf($dir);
                $kernel = boot_installed($dir);
                $kernel->call('optimize:clear', [], $out = line_output());
                maintenance($dir, false);
                $S['upd']['done'] = true;
                $S['upd']['to'] = trim((string) file_get_contents($dir.'/VERSION'));
                $S['runner'] = null;
                tlog('Wartungsmodus ist ausgeschaltet.', 'ok');
                task_ok(100, true);

            default:
                task_fail('Unbekannte Aufgabe: '.$task);
        }
    } catch (Throwable $e) {
        task_fail($e->getMessage());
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
if (($S['run'] ?? null) !== hash('sha256', $expectedKey)) {
    $S = ['run' => hash('sha256', $expectedKey)];
}

// Anmeldung aus der Anwendung: Administration → System → «Jetzt aktualisieren» legt ein Einmal-Token ab und leitet mit ?auto=… hierher
if (empty($S['auth']) && isset($_GET['auto']) && is_file($dir.'/'.EC_AUTO_FILE)) {
    $a = (array) (include $dir.'/'.EC_AUTO_FILE);
    @unlink($dir.'/'.EC_AUTO_FILE);   // gilt nur einmal
    if ((int) ($a['exp'] ?? 0) >= time() && hash_equals((string) ($a['hash'] ?? ''), hash('sha256', (string) $_GET['auto']))) {
        $S['auth'] = true;
        redirect($_SERVER['SCRIPT_NAME']);
    }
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
    page('Anmelden', 0, '<div class="card"><h2>Zugang zum Updater</h2><p>Öffne die Datei <code>'.h(EC_KEY_FILE).'</code> in diesem Ordner (Synology: File Station oder SSH) und trage den Schlüssel ein.</p>'
        .err_box($e).form_open('auth').'<label>Schlüssel</label><input type="text" name="key" autocomplete="off" autofocus><button class="btn">Weiter</button></form></div>');
}

// ------------------------------------------------------------------ Ablauf

$installed = trim((string) file_get_contents($dir.'/VERSION'));
[$repo, $token] = update_settings($dir);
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
    run_update_task((string) $_POST['task'], $dir, $S);
}
$action = $post ? (string) ($_POST['action'] ?? '') : '';

if ($action === 'finish') {
    $_SESSION = [];
    self_delete($dir);
    redirect(rtrim(str_replace('\\', '/', dirname((string) $_SERVER['SCRIPT_NAME'])), '/').'/admin/system');   // Ordner dieser Datei, auch wenn APP_URL noch den alten nennt
}

if (isset($_GET['abort']) && empty($S['upd']['swapped'])) {   // vor dem Austausch der Dateien: abbrechen und Wartungsmodus aufheben
    maintenance($dir, false);
    rrmdir($dir.'/storage/app/update-tmp');
    $S['runner'] = null;
    $S['upd'] = null;
    redirect($_SERVER['SCRIPT_NAME']);
}

if ($action === 'update') {
    [$rel, $relErr] = latest_release($repo, $token);
    if ($rel && version_compare($rel['version'], $installed, '>')) {
        $S['upd'] = ['from' => $installed, 'to' => $rel['version']];
        $S['rel'] = null;
        $S['ex_i'] = 0;
        $S['dl_stall'] = 0;
        $S['runner'] = 'update';
        redirect($_SERVER['SCRIPT_NAME']);
    }
    $error = $relErr ?: 'Es ist keine neuere Version verfügbar.';
}

if (! empty($S['runner'])) {
    [$heading, $rstep, $tasks] = runner_def();
    runner_page($heading, $rstep, $heading, $tasks, $_SERVER['SCRIPT_NAME'], empty($S['upd']['swapped']) ? $_SERVER['SCRIPT_NAME'].'?abort=1' : null);
}

if (! empty($S['upd']['done'])) {
    $info = $S['upd'];
    page('Fertig', 3, '<div class="card"><h2>Update abgeschlossen ✓</h2><p>easychurch läuft jetzt in Version <b>'.h((string) $info['to']).'</b> (vorher '.h((string) $info['from']).').</p>'
        .'<p class="hint">Die vorherige Version liegt gesichert in <code>'.h((string) ($info['files_backup'] ?? 'storage/app/update-backup/')).'</code>, das Datenbank-Backup unter Administration → System (<code>'.h((string) ($info['backup'] ?? '')).'</code>).</p>'
        .form_open('finish').'<button class="btn">Updater löschen und zu easychurch →</button></form></div>');
}

[$rel, $relErr] = latest_release($repo, $token);
$newer = $rel && version_compare($rel['version'], $installed, '>');
$body = err_box($error ?: $relErr).'<div class="card"><h2>Update</h2><table>'
    .'<tr><td>Installiert</td><td><b>'.h($installed).'</b></td></tr>'
    .'<tr><td>Neueste Version</td><td><b>'.h($rel['version'] ?? '–').'</b></td></tr><tr><td>Quelle</td><td>'.h($repo).'</td></tr></table>';
if ($rel && $newer) {
    $body .= '<p>Eine neuere Version ist verfügbar. Beim Update ist easychurch kurz im Wartungsmodus. Vorher wird ein Datenbank-Backup erstellt, die alte Version bleibt gesichert. Der Fortschritt wird angezeigt.</p>'
        .form_open('update').'<button class="btn">Auf Version '.h($rel['version']).' aktualisieren →</button></form>';
} elseif ($rel) {
    $body .= '<p class="ok">✓ easychurch ist auf dem neuesten Stand.</p>'.form_open('finish').'<button class="btn sec">Updater löschen</button></form>';
}
page('Update', 1, $body.'</div>');
