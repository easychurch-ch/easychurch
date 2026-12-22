<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Gruppenfilter bei Personen: mehrere Gruppen je Bereich (Alle, Teams, Kleingruppen), Bereiche nie gemischt. */
class GroupPicksTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<string, string> Name => ID */
    private array $g = [];

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
        foreach (['PickA' => false, 'PickB' => false, 'PickC' => false, 'TeamX' => true, 'TeamY' => true] as $name => $team) {
            $this->g[$name] = (string) Str::uuid7();
            DB::table('people_groups')->insert(['id' => $this->g[$name], 'name' => $name, 'is_team' => $team, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            $this->member('people_group_members', 'group_id', $name);
        }
        $this->g['KleinZ'] = (string) Str::uuid7();
        DB::table('people_small_groups')->insert(['id' => $this->g['KleinZ'], 'name' => 'KleinZ', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->member('people_small_group_members', 'small_group_id', 'KleinZ');
        $this->actingAs(User::create(['username' => 'gp-'.Str::random(8), 'name' => 'Pick Admin', 'tier' => 'admin']));
    }

    /** Person «Mitglied<Gruppe>» in der Gruppe. */
    private function member(string $table, string $column, string $group): void
    {
        $id = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $id, 'first_name' => 'Zz', 'last_name' => 'Mitglied'.$group, 'status' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        DB::table($table)->insert([$column => $this->g[$group], 'person_id' => $id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Kreis einer Gruppe in einem Bereich anklicken. */
    private function pick(string $html, string $tab, string $group, bool $on = true): string
    {
        $pane = explode('data-gpane="', explode('data-gpane="'.$tab.'"', $html)[1])[0];
        $label = ($on ? 'Nach Gruppe filtern: ' : 'Aus dem Filter nehmen: ').$group;
        $this->assertSame(1, preg_match('/<a class="g-pick[^"]*" href="([^"]+)"[^>]*aria-label="'.$label.'"/', $pane, $m), $label);

        return $this->get(html_entity_decode($m[1]))->assertOk()->getContent();
    }

    /** Adresse, die ein Reiter beim Anklicken lädt (null = nur umschalten). */
    private function tabUrl(string $html, string $tab): ?string
    {
        preg_match('/data-gtab="'.$tab.'"\s+(?:data-href="([^"]+)")?/', $html, $m);

        return isset($m[1]) ? html_entity_decode($m[1]) : null;
    }

    /** @param list<string> $groups */
    private function assertListed(array $groups, string $html): void
    {
        foreach (array_keys($this->g) as $name) {
            $this->assertSame(in_array($name, $groups, true), str_contains($html, 'Mitglied'.$name), $name);
        }
    }

    public function test_mehrere_gruppen_zeigen_personen_aus_jeder(): void
    {
        $html = $this->pick($this->get('/people')->getContent(), 'all', 'PickA');
        $this->assertListed(['PickA'], $html);
        $html = $this->pick($html, 'all', 'PickB');
        $this->assertListed(['PickA', 'PickB'], $html);
        $this->assertStringContainsString('aus 2 Gruppen', $html);
        // Team im Reiter «Alle» dazunehmen: bleibt eine Auswahl in «Alle»
        $html = $this->pick($html, 'all', 'TeamX');
        $this->assertListed(['PickA', 'PickB', 'TeamX'], $html);
        $this->assertStringContainsString('class="md-tab on" data-gtab="all"', $html);
        $html = $this->pick($html, 'all', 'PickA', false);
        $this->assertListed(['PickB', 'TeamX'], $html);
    }

    public function test_letzte_gruppe_wegnehmen_hebt_den_filter_auf(): void
    {
        $html = $this->pick($this->get('/people')->getContent(), 'teams', 'TeamX');
        $html = $this->pick($html, 'teams', 'TeamX', false);
        $this->assertListed(array_keys($this->g), $html);
        $this->assertStringContainsString('class="md-tab on" data-gtab="teams"', $html);
    }

    public function test_bereiche_mischen_sich_nicht_und_merken_sich_ihre_auswahl(): void
    {
        $html = $this->pick($this->pick($this->get('/people')->getContent(), 'all', 'PickA'), 'all', 'PickB');
        $this->assertNull($this->tabUrl($html, 'teams'));   // noch nichts gewählt: Liste bleibt beim Wechsel

        $html = $this->pick($html, 'teams', 'TeamX');
        $this->assertListed(['TeamX'], $html);
        $html = $this->pick($html, 'small', 'KleinZ');
        $this->assertListed(['KleinZ'], $html);

        $html = $this->get($this->tabUrl($html, 'all'))->assertOk()->getContent();   // zurück: alte Auswahl gilt wieder
        $this->assertListed(['PickA', 'PickB'], $html);
        $html = $this->get($this->tabUrl($html, 'teams'))->assertOk()->getContent();
        $this->assertListed(['TeamX'], $html);
        // ohne Angaben in der Adresse bleiben Reiter und Auswahl
        $html = $this->get('/people')->assertOk()->getContent();
        $this->assertListed(['TeamX'], $html);
        $this->assertStringContainsString('class="md-tab on" data-gtab="teams"', $html);
    }

    public function test_gruppenfilter_entfernen_vergisst_alle_bereiche(): void
    {
        $html = $this->pick($this->pick($this->get('/people')->getContent(), 'all', 'PickA'), 'teams', 'TeamX');
        preg_match('/class="gbar-clear" href="([^"]+)"/', $html, $m);
        $html = $this->get(html_entity_decode($m[1]))->assertOk()->assertDontSee('gbar-clear', false)->getContent();
        $this->assertListed(array_keys($this->g), $html);
        $this->assertNull($this->tabUrl($html, 'all'));
    }

    public function test_viele_gruppen_werden_nicht_abgeschnitten(): void
    {
        $ids = array_map(fn () => (string) Str::uuid7(), range(1, 20));
        $html = $this->get('/people?f[groups]='.implode(',', [...$ids, $this->g['PickC']]))->assertOk()->getContent();
        $this->assertListed(['PickC'], $html);
    }
}
