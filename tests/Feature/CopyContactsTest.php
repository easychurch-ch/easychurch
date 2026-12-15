<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Kontakte kopieren: Drei-Punkte-Menü und Export als E-Mail-Adressliste. */
class CopyContactsTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $tier = 'admin', string $level = 'leadership'): User
    {
        $u = new User;
        $u->forceFill(['username' => 'cp-'.Str::random(8), 'name' => 'Test', 'tier' => $tier, 'level' => $level, 'email_verified_at' => now()])->save();

        return $u;
    }

    private function person(string $family, array $contacts): string
    {
        $id = Person::create(['first_name' => 'Kopi', 'last_name' => $family, 'status' => 'member'])->id;
        foreach ($contacts as [$type, $value]) {
            DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $id, 'type' => $type, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    public function test_list_has_row_menu_and_email_list_follows_filter(): void
    {
        $tag = 'Zzcp'.Str::random(6);
        $this->person($tag.'a', [['email', 'a@example.test'], ['mobile', '079 000 00 01']]);
        $this->person($tag.'b', [['email', 'b@example.test']]);
        $this->person($tag.'c', [['email', 'A@example.test']]);   // gemeinsame Adresse nur einmal
        $this->person($tag.'d', []);
        $admin = $this->user();

        $html = $this->actingAs($admin)->get('/people?q='.$tag)->assertOk()->getContent();
        $this->assertStringContainsString('E-Mail-Adresse kopieren', $html);
        $this->assertStringContainsString('Handynummer kopieren', $html);
        $this->assertStringContainsString('Als E-Mail-Adressliste', $html);

        $r = $this->actingAs($admin)->getJson('/people/export/emails?q='.$tag)->assertOk()->json();
        $this->assertSame(2, $r['count']);
        $this->assertEqualsCanonicalizing(['a@example.test', 'b@example.test'], explode(';', mb_strtolower($r['text'])));
    }

    public function test_group_menu_copies_all_member_emails(): void
    {
        $a = $this->person('Grp'.Str::random(6), [['email', 'g1@example.test']]);
        $b = $this->person('Grp'.Str::random(6), [['email', 'g2@example.test']]);
        $group = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $group, 'name' => 'Mailgruppe', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$a, 'leader'], [$b, 'member']] as [$p, $role]) {
            DB::table('people_group_members')->insert(['group_id' => $group, 'person_id' => $p, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
        }
        $admin = $this->user();

        $this->actingAs($admin)->get("/people/groups/$group")->assertOk()->assertSee('Alle E-Mail-Adressen kopieren');
        $r = $this->actingAs($admin)->getJson("/people/groups/$group/emails")->assertOk()->json();
        $this->assertSame(2, $r['count']);
        $this->actingAs($this->user('community', 'member'))->getJson("/people/groups/$group/emails")->assertForbidden();
    }

    public function test_list_from_group_shows_clickable_path_and_way_back(): void
    {
        [$top, $sub] = [(string) Str::uuid7(), (string) Str::uuid7()];
        DB::table('people_groups')->insert(['id' => $top, 'name' => 'PfadOben', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('people_groups')->insert(['id' => $sub, 'name' => 'PfadUnten', 'parent_id' => $top, 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->actingAs($this->user())->get("/people?f[groups]=$sub")->assertOk()->assertSee('aus Gruppe')->assertSee('Zurück zur Gruppe')->getContent();
        $this->assertStringContainsString("groups%5D=$top", $html);
        $this->assertStringContainsString("/people/groups/$sub", $html);
        $this->actingAs($this->user())->get('/people?f[groups]=')->assertDontSee('title-path', false);
    }

    public function test_email_list_needs_export_right(): void
    {
        $this->actingAs($this->user('community', 'member'))->getJson('/people/export/emails')->assertForbidden();
    }
}
