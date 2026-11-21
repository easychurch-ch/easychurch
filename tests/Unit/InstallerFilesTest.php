<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Installer und Updater sind eigenständige Einzeldateien: müssen vorhanden und syntaktisch gültig sein. */
class InstallerFilesTest extends TestCase
{
    public function test_dateien_sind_gueltiges_php(): void
    {
        foreach (['easychurch-installer.php', 'easychurch-updater.php'] as $f) {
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
}
