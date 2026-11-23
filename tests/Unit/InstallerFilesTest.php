<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Installer und Updater sind eigenständige Einzeldateien: müssen vorhanden und syntaktisch gültig sein. */
class InstallerFilesTest extends TestCase
{
    public function test_dateien_sind_gueltiges_php(): void
    {
        foreach (['index.php', 'easychurch-installer.php', 'easychurch-updater.php'] as $f) {
            $path = dirname(__DIR__, 2).'/installer/'.$f;
            $this->assertFileExists($path);
            $this->assertNotEmpty(token_get_all((string) file_get_contents($path), TOKEN_PARSE), $f);
        }
    }

    public function test_updater_schuetzt_konfiguration_und_daten(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2).'/installer/easychurch-updater.php');
        foreach (['.env', 'easychurch.cnf', '.kooldb.cnf', "'storage'"] as $protected) {
            $this->assertStringContainsString($protected, $src);
        }
    }

    public function test_bootstrap_enthaelt_kein_token_und_ist_eingebettet(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2).'/installer/index.php');
        // Ein Token im Repository wäre dauerhaft lesbar: das Feld muss leer sein, die Kopie auf dem Server wird lokal ausgefüllt.
        $this->assertStringContainsString("const EC_TOKEN = '';", $src);
        $this->assertDoesNotMatchRegularExpression('/gh[pousr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}/', $src);
        $this->assertMatchesRegularExpression("/const EC_LOGO = '[A-Za-z0-9+\/=]{1000,}';/", $src);
        $this->assertStringContainsString("const EC_BOOTSTRAP = 'easychurch-bootstrap'", $src);
    }

    public function test_keine_geheimnisse_in_installer_dateien(): void
    {
        foreach (glob(dirname(__DIR__, 2).'/installer/*.php') as $f) {
            $this->assertDoesNotMatchRegularExpression('/gh[pousr]_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,}/', (string) file_get_contents($f), basename($f));
        }
    }

    public function test_erzeugte_dateien_sind_aktuell(): void
    {
        // installer/src/ ist die Quelle; die drei Einzeldateien werden daraus mit `php installer/build.php` erzeugt
        $cmd = escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__, 2).'/installer/build.php').' --check 2>&1';
        exec($cmd, $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
    }
}
