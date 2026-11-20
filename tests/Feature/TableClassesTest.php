<?php

namespace Tests\Feature;

use App\Support\DataReset;
use Tests\TestCase;

/** Jede Tabelle braucht eine Klasse (config/tables.php) – sonst weiss ein Zurücksetzen nicht, was bleibt. */
class TableClassesTest extends TestCase
{
    public function test_alle_tabellen_haben_eine_klasse(): void
    {
        $this->assertSame([], DataReset::unclassified());
    }

    public function test_nur_bekannte_klassen(): void
    {
        foreach (config('tables') as $table => $class) {
            $this->assertContains($class, ['config', 'identity', 'system', 'data'], $table);
        }
    }

    public function test_konten_und_einstellungen_ueberleben_ein_zuruecksetzen(): void
    {
        $data = DataReset::dataTables();
        foreach (['users', 'sessions', 'core_settings', 'core_audit_log', 'migrations'] as $keep) {
            $this->assertNotContains($keep, $data);
        }
        $this->assertContains('people_persons', $data);
    }
}
