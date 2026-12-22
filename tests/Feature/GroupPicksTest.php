<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Gruppenfilter bei Personen: mehrere Gruppen je Reiter (Alle, Teams, Kleingruppen), dauerhaft gemerkt. */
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
        $this->actingAs(User::create(['username' => 'gp-'.Str::random(8), 'name' => 'Pick Admin', 'tier' => 'admin'])->fresh());
    }

    /** Person «Mitglied<Gruppe>» in der Gruppe. */
    private function member(string $table, string $column, string $group): void
    {
        $id = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $id, 'first_name' => 'Zz', 'last_name' => 'Mitglied'.$group, 'status' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        DB::table($table)->insert([$column => $this->g[$group], 'person_id' => $id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** Kästchen einer Gruppe in einem Reiter anklicken. */
    private function pick(string $html, string $tab, string $group, bool $on = true): string
    {
        $pane = explode('data-gpane="', explode('data-gpane="'.$tab.'"', $html)[1])[0];
        $label = ($on ? 'Nach Gruppe filtern: ' : 'Aus dem Filter nehmen: ').$group;
        $this->assertSame(1, preg_match('/<a class="g-pick[^"]*" href="([^"]+)"[^>]*aria-label="'.$label.'"/', $pane, $m), $label);

        return $this->get(html_entity_decode($m[1]))->assertOk()->getContent();
    }

    private function openTab(string $html, string $tab): string
    {
        return $this->follow($html, 'data-gtab="'.$tab.'" href="([^"]+)"');
    }

    private function follow(string $html, string $pattern): string
    {
        $this->assertSame(1, preg_match('/'.$pattern.'/', $html, $m), $pattern);

        return $this->get(html_entity_decode($m[1]))->assertOk()->getContent();
    }

    private function assertTab(string $tab, string $html): void
    {
        $this->assertStringContainsString('class="md-tab on" role="tab" aria-selected="true" data-gtab="'.$tab.'"', $html);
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
        $this->assertTab('all', $html);
        $html = $this->pick($html, 'all', 'PickA', false);
        $this->assertListed(['PickB', 'TeamX'], $html);
    }

    public function test_letzte_gruppe_wegnehmen_hebt_den_filter_auf(): void
    {
        $html = $this->pick($this->openTab($this->get('/people')->getContent(), 'teams'), 'teams', 'TeamX');
        $html = $this->pick($html, 'teams', 'TeamX', false);
        $this->assertListed(array_keys($this->g), $html);
        $this->assertTab('teams', $html);
    }

    public function test_jeder_reiter_hat_seine_eigene_auswahl(): void
    {
        $everyone = array_keys($this->g);
        $html = $this->pick($this->pick($this->get('/people')->getContent(), 'all', 'PickA'), 'all', 'PickB');

        $html = $this->openTab($html, 'teams');   // noch nichts gewählt: alle Personen
        $this->assertTab('teams', $html);
        $this->assertListed($everyone, $html);
        $html = $this->pick($html, 'teams', 'TeamX');
        $this->assertListed(['TeamX'], $html);

        $html = $this->openTab($html, 'all');
        $this->assertListed(['PickA', 'PickB'], $html);
        $html = $this->openTab($html, 'teams');
        $this->assertListed(['TeamX'], $html);
        $html = $this->get('/people')->assertOk()->getContent();   // ohne Angaben in der Adresse
        $this->assertListed(['TeamX'], $html);
        $this->assertTab('teams', $html);
    }

    public function test_filter_entfernen_gilt_nur_fuer_den_offenen_reiter(): void
    {
        foreach (['class="gbar-clear" href="([^"]+)"', 'class="lv-filter-clear" href="([^"]+)" title="Alle Filter entfernen"'] as $button) {
            $html = $this->pick($this->get('/people?reset=1')->getContent(), 'all', 'PickA');
            $html = $this->pick($this->openTab($html, 'teams'), 'teams', 'TeamX');
            $html = $this->follow($html, $button);
            $this->assertTab('teams', $html);
            $this->assertListed(array_keys($this->g), $html);
            $this->assertStringNotContainsString('class="gbar-clear"', $html);
            $this->assertStringNotContainsString('class="lv-filter-clear"', $html);
            $this->assertListed(array_keys($this->g), $this->get('/people')->getContent());   // kommt nicht aus der Sitzung zurück
            $html = $this->openTab($html, 'all');
            $this->assertListed(['PickA'], $html);
            $this->follow($html, 'class="gbar-clear" href="([^"]+)"');
        }
    }

    public function test_auswahl_bleibt_nach_dem_abmelden(): void
    {
        $html = $this->pick($this->get('/people')->getContent(), 'all', 'PickA');
        $this->pick($this->openTab($html, 'teams'), 'teams', 'TeamX');

        $user = auth()->user()->fresh();
        $this->flushSession();
        $html = $this->actingAs($user)->get('/people')->assertOk()->getContent();
        $this->assertTab('teams', $html);
        $this->assertListed(['TeamX'], $html);
        $this->assertListed(['PickA'], $this->openTab($html, 'all'));

        // ein Link mit Suche zeigt alle Treffer und lässt die gemerkte Auswahl stehen
        $this->flushSession();
        $this->assertListed(array_keys($this->g), $this->get('/people?q=Mitglied')->getContent());
        $this->flushSession();
        $this->assertNotSame([], json_decode(DB::table('users')->where('id', $user->id)->value('group_picks'), true)['all']);
    }

    public function test_suche_behaelt_den_gruppenfilter(): void
    {
        $html = $this->pick($this->get('/people')->getContent(), 'all', 'PickA');
        $this->assertStringContainsString('<input type="hidden" name="f[groups]" value="'.$this->g['PickA'].'">', $html);
    }

    public function test_x_in_anderen_listen_entfernt_alle_filter_auch_aus_einer_ansicht(): void
    {
        $html = $this->get('/events/list')->assertOk()->assertDontSee('lv-filter-clear', false)->getContent();
        $html = $this->get('/events/list?q=abc&sort=title&f[title]=xyz&f[group]=foo')->assertOk()->getContent();
        $html = $this->follow($html, 'class="lv-filter-clear" href="([^"]+)" title="Alle Filter entfernen"');
        $this->assertStringNotContainsString('class="lv-filter-clear"', $html);
        $this->assertStringContainsString('name="q" value="abc"', $html);
        $this->assertStringNotContainsString('class="lv-filter-clear"', $this->get('/events/list')->getContent());

        $view = (string) Str::uuid7();
        DB::table('core_views')->insert(['id' => $view, 'list' => 'events.events', 'owner_id' => auth()->id(), 'name' => 'Test – Filter', 'state' => json_encode(['f' => ['title' => 'xyz']]), 'created_at' => now(), 'updated_at' => now()]);
        $html = $this->get('/events/list?view='.$view)->assertOk()->assertSee('lv-filter-clear', false)->getContent();
        $html = $this->follow($html, 'class="lv-filter-clear" href="([^"]+)"');
        $this->assertStringNotContainsString('class="lv-filter-clear"', $html);
    }

    public function test_viele_gruppen_werden_nicht_abgeschnitten(): void
    {
        $ids = array_map(fn () => (string) Str::uuid7(), range(1, 20));
        $html = $this->get('/people?f[groups]='.implode(',', [...$ids, $this->g['PickC']]))->assertOk()->getContent();
        $this->assertListed(['PickC'], $html);
    }
}
