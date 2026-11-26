<?php

namespace Tests\Feature;

use App\Support\Backup;
use Tests\TestCase;

/** Sicherung ohne PHP-Erweiterung zlib: reine .sql-Datei, in der Liste und herunterladbar. */
class BackupFallbackTest extends TestCase
{
    public function test_backup_ohne_gzip_schreibt_reine_sql_datei(): void
    {
        $name = Backup::create('testplain', false);
        try {
            $this->assertStringEndsWith('.sql', $name);
            $this->assertStringContainsString('CREATE TABLE', (string) file_get_contents(Backup::dir().DIRECTORY_SEPARATOR.$name));
            $this->assertContains($name, array_column(Backup::list(), 'name'));
            $this->assertNotNull(Backup::path($name));
        } finally {
            @unlink(Backup::dir().DIRECTORY_SEPARATOR.$name);
        }
    }
}
