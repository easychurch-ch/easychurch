<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Import\Engine;
use App\Support\Import\Templates;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Import & Export: leere CSV-Vorlagen mit Readme; Menüpunkte der Systemadministration. */
class ImportTemplatesTest extends TestCase
{
    use DatabaseTransactions;

    private function admin(): User
    {
        return User::create(['username' => 'adm-'.Str::random(6), 'name' => 'Admin', 'tier' => 'admin']);
    }

    public function test_vorlagen_enthalten_kopfzeile_und_readme(): void
    {
        $this->actingAs($this->admin());
        $csv = $this->get('/admin/import/templates/person')->assertOk()->getContent();
        $this->assertStringContainsString('id;salutation;firstName;lastName;birthDate', $csv);
        $this->assertSame(1, substr_count(trim($csv), "\n") + 1, 'nur die Kopfzeile');

        $readme = $this->get('/admin/import/templates/readme')->assertOk()->getContent();
        $this->assertStringContainsString('Datum', $readme);
        $this->assertStringContainsString('Ja/Nein', $readme);
        $this->assertStringContainsString('monthlyMailing', $readme);
        $this->assertStringContainsString('household.csv', $readme);   // Verweise nennen die Datei
        $this->get('/admin/import/templates/gibt-es-nicht')->assertNotFound();
    }

    public function test_jedes_ziel_hat_eine_vorlage_mit_allen_feldern(): void
    {
        foreach (Engine::targets() as $t) {
            $cols = Templates::columns($t);
            $this->assertSame('id', $cols[0]);
            foreach ($t->fields() as $f) {
                $this->assertContains($f['key'], $cols);
            }
        }
    }

    public function test_zip_enthaelt_alle_csv_und_readme(): void
    {
        if (! class_exists(\ZipArchive::class)) {
            $this->markTestSkipped('ZIP fehlt');
        }
        $zip = Templates::zip(array_values(Engine::targets()));
        $path = tempnam(sys_get_temp_dir(), 'z');
        file_put_contents($path, $zip);
        $z = new \ZipArchive;
        $z->open($path);
        $names = [];
        for ($i = 0; $i < $z->numFiles; $i++) {
            $names[] = $z->getNameIndex($i);
        }
        $z->close();
        @unlink($path);
        $this->assertContains('Readme.txt', $names);
        $this->assertContains('household.csv', $names);
        $this->assertContains('person.csv', $names);
    }

    public function test_menue_systemadministration_enthaelt_verschobene_punkte(): void
    {
        $this->actingAs($this->admin());
        $nav = Navigation::for(auth()->user());
        $this->assertContains('Rollen & Rechte', array_column($nav['system'], 'label'));
        $management = array_column($nav['management'], 'label');
        foreach (['Rollen & Rechte', 'Termingruppen', 'Räume & Material', 'Import & Export'] as $l) {
            $this->assertNotContains($l, $management, $l);
        }
        // Termingruppen, Räume & Material und Import & Export sind Tabs unter «Inhalte» bzw. «System»
        $this->get('/admin/event-groups')->assertSeeInOrder(['section-tabs', 'Termingruppen', 'Räume &amp; Material'], false);
        $this->get('/admin/import')->assertSeeInOrder(['section-tabs', 'Import &amp; Export'], false);
    }
}
