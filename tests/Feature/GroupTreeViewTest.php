<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Gruppen-Hierarchie: ganze Zeile klappt auf, eigener Knopf zum Öffnen (Baum) bzw. Kästchen zum Auswählen (Filter). */
class GroupTreeViewTest extends TestCase
{
    use DatabaseTransactions;

    private string $top;

    private string $sub;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
        $this->top = $this->group('Baum Oben');
        $this->sub = $this->group('Baum Unten', $this->top);
        $this->actingAs(User::create(['username' => 'gt-'.Str::random(8), 'name' => 'Baum Admin', 'tier' => 'admin']));
    }

    private function group(string $name, ?string $parent = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $id, 'parent_id' => $parent, 'name' => $name, 'is_team' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    /** Link, dessen aria-label mit $label beginnt. */
    private function linkFor(string $html, string $label): string
    {
        $this->assertMatchesRegularExpression('/<a [^>]*aria-label="'.preg_quote($label, '/').'"/', $html);
        preg_match('/<a [^>]*aria-label="'.preg_quote($label, '/').'"/', $html, $m);

        return html_entity_decode($m[0]);
    }

    public function test_baum_zeigt_untergruppen_und_oeffnen(): void
    {
        $html = $this->get('/people/groups')->assertOk()->assertSee('1<span> Untergruppe</span>', false)->getContent();
        $this->assertStringContainsString(route('people.groups.show', $this->top), $this->linkFor($html, 'Baum Oben öffnen'));
        $this->assertStringContainsString(route('people.groups.show', $this->sub), $this->linkFor($html, 'Baum Unten öffnen'));
    }

    public function test_filter_waehlt_mit_kreis_und_hebt_wieder_auf(): void
    {
        $html = $this->get('/people')->assertOk()->getContent();
        $this->assertStringContainsString($this->top, $this->linkFor($html, 'Nach Gruppe filtern: Baum Oben'));

        $html = $this->get('/people?f[groups]='.$this->sub)->assertOk()->getContent();
        $this->assertStringNotContainsString($this->sub, $this->linkFor($html, 'Aus dem Filter nehmen: Baum Unten'));
        // Obergruppe ist aufgeklappt, damit die Auswahl sichtbar ist
        $this->assertMatchesRegularExpression('/<details data-gid="[^"]+"\s+open\s*>\s*<summary class="g-row">\s*<a [^>]*aria-label="Nach Gruppe filtern: Baum Oben"/', $html);
    }
}
