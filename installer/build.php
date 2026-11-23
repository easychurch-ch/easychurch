<?php
/**
 * Erzeugt die drei Einzeldateien aus installer/src/:
 *   easychurch-installer.php  (src/installer.php  + src/common.php)
 *   easychurch-updater.php    (src/updater.php    + src/common.php)
 *   index.php                 (src/bootstrap.php)
 * Das Logo (src/logo.b64) wird eingebettet. Aufruf: php installer/build.php
 * Mit --check wird nur geprüft, ob die erzeugten Dateien aktuell sind (Exit-Code 1, wenn nicht).
 */

declare(strict_types=1);

$src = __DIR__.'/src';
$common = rtrim((string) file_get_contents($src.'/common.php'))."\n";
$logo = trim((string) file_get_contents($src.'/logo.b64'));
$check = in_array('--check', $argv ?? [], true);
$stale = [];

foreach (['easychurch-installer.php' => 'installer.php', 'easychurch-updater.php' => 'updater.php', 'index.php' => 'bootstrap.php'] as $out => $in) {
    $t = (string) file_get_contents($src.'/'.$in);
    $t = str_replace("// @@COMMON@@\n", $common, $t);
    $t = str_replace('__LOGO__', $logo, $t);
    $target = __DIR__.'/'.$out;
    if ($check) {
        if (! is_file($target) || file_get_contents($target) !== $t) {
            $stale[] = $out;
        }

        continue;
    }
    file_put_contents($target, $t);
    echo $out.' ('.strlen($t)." Bytes)\n";
}

if ($check) {
    if ($stale) {
        fwrite(STDERR, 'Nicht aktuell: '.implode(', ', $stale)." – bitte php installer/build.php ausführen.\n");
        exit(1);
    }
    echo "Alle Dateien sind aktuell.\n";
}
