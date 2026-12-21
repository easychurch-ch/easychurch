<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DataReset;
use App\Support\RoleRightsKeeper;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Spezialrechte überstehen eine Migration mit Leeren: Zuordnung über kOOL-ID, sonst Name; Rest bleibt zum Zuweisen stehen. */
class RoleRightsKeeperTest extends TestCase
{
    use DatabaseTransactions;

    private function group(string $name, ?string $koolId = null, ?string $parent = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $id, 'name' => $name, 'parent_id' => $parent, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        if ($koolId) {
            DB::table('core_external_ids')->insert(['source' => 'kool', 'entity' => 'people.group', 'external_id' => $koolId, 'local_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function makeRole(string $id, ?string $level, array $keys): void
    {
        DB::table('people_groups')->where('id', $id)->update(['is_role' => true, 'grants_level' => $level]);
        foreach ($keys as $k) {
            DB::table('people_group_grants')->insert(['group_id' => $id, 'key' => $k]);
        }
    }

    private function wipe(): void
    {
        DB::table('people_group_grants')->delete();
        DB::table('people_group_members')->delete();
        DB::table('people_groups')->update(['parent_id' => null]);
        DB::table('people_groups')->delete();
        DB::table('core_external_ids')->where(['source' => 'kool', 'entity' => 'people.group'])->delete();
        DB::table('people_role_rights_kept')->delete();
    }

    public function test_tabelle_ist_konfiguration_und_bleibt_beim_leeren(): void
    {
        $this->assertSame('config', config('tables.people_role_rights_kept'));
        $this->assertNotContains('people_role_rights_kept', DataReset::dataTables());
    }

    public function test_rechte_finden_ihre_gruppe_ueber_kool_id_und_namen_wieder(): void
    {
        $this->wipe();
        $this->makeRole($this->group('Technik', '17'), 'staff', ['people.view']);
        $this->makeRole($this->group('Lobpreis'), 'member', ['menu.rota']);
        $this->makeRole($this->group('Gibt es nicht mehr', '99'), 'leadership', ['admin.roles', 'people.view']);
        $snap = RoleRightsKeeper::snapshot();
        $this->assertCount(3, $snap);

        // Leeren und neu einlesen: neue Primärschlüssel, Technik heisst in kOOL jetzt anders
        $this->wipe();
        $tech = $this->group('Technik & Ton', '17');
        $lob = $this->group('lobpreis', '5');

        $r = RoleRightsKeeper::restore($snap);
        $this->assertSame(['restored' => 2, 'kept' => 1], $r);
        $this->assertSame('staff', DB::table('people_groups')->where('id', $tech)->value('grants_level'));
        $this->assertTrue((bool) DB::table('people_groups')->where('id', $tech)->value('is_role'));
        $this->assertSame(['people.view'], DB::table('people_group_grants')->where('group_id', $tech)->pluck('key')->all());
        $this->assertSame('member', DB::table('people_groups')->where('id', $lob)->value('grants_level'));

        $kept = RoleRightsKeeper::kept();
        $this->assertSame('Gibt es nicht mehr', $kept[0]->group_name);
        $this->assertSame('leadership', $kept[0]->grants_level);
        $this->assertEqualsCanonicalizing(['admin.roles', 'people.view'], $kept[0]->grant_keys);
    }

    public function test_gleicher_name_mehrfach_wird_ueber_den_pfad_unterschieden(): void
    {
        $this->wipe();
        $a = $this->group('Jugend');
        $b = $this->group('Kinder');
        $this->makeRole($this->group('Leiter', null, $a), 'staff', []);
        $snap = RoleRightsKeeper::snapshot();
        $this->assertSame('Jugend / Leiter', $snap[0]['group_path']);

        $this->wipe();
        $a = $this->group('Jugend');
        $b = $this->group('Kinder');
        $jl = $this->group('Leiter', null, $a);
        $this->group('Leiter', null, $b);
        $this->assertSame(['restored' => 1, 'kept' => 0], RoleRightsKeeper::restore($snap));
        $this->assertSame('staff', DB::table('people_groups')->where('id', $jl)->value('grants_level'));
    }

    public function test_von_hand_zuweisen_und_bei_naechster_migration_erneut_versuchen(): void
    {
        $this->wipe();
        $this->makeRole($this->group('Alt A', '901'), 'staff', ['people.view']);
        $this->makeRole($this->group('Alt B', '902'), 'member', []);
        $snap = RoleRightsKeeper::snapshot();
        $this->wipe();
        $this->assertSame(['restored' => 0, 'kept' => 2], RoleRightsKeeper::restore($snap));

        // von Hand
        $neu = $this->group('Neu A');
        $admin = new User;
        $admin->forceFill(['username' => 'rk-'.Str::random(6), 'name' => 'Admin', 'tier' => 'admin', 'level' => 'leadership', 'email_verified_at' => now()])->save();
        $idA = DB::table('people_role_rights_kept')->where('group_name', 'Alt A')->value('id');
        $this->actingAs($admin)->post(route('admin.roles.kept.assign', $idA), ['group_id' => $neu])->assertRedirect();
        $this->assertSame('staff', DB::table('people_groups')->where('id', $neu)->value('grants_level'));
        $this->assertSame(['people.view'], DB::table('people_group_grants')->where('group_id', $neu)->pluck('key')->all());

        // nächste Migration: «Alt B» gibt es wieder
        $b = $this->group('Alt B');
        $this->assertSame(['restored' => 1, 'kept' => 0], RoleRightsKeeper::restore([]));
        $this->assertSame('member', DB::table('people_groups')->where('id', $b)->value('grants_level'));
    }

    public function test_seite_zeigt_offene_spezialrechte_und_verwerfen(): void
    {
        $this->wipe();
        DB::table('people_role_rights_kept')->insert(['group_name' => 'Verwaist', 'group_path' => 'Verwaist', 'is_team' => false, 'grants_level' => 'staff', 'grant_keys' => '[]', 'created_at' => now(), 'updated_at' => now()]);
        $admin = new User;
        $admin->forceFill(['username' => 'rk-'.Str::random(6), 'name' => 'Admin', 'tier' => 'admin', 'level' => 'leadership', 'email_verified_at' => now()])->save();
        $this->actingAs($admin)->get(route('admin.roles', ['tab' => 'special']))->assertOk()->assertSee('Spezialrechte ohne Gruppe')->assertSee('Verwaist');
        $id = DB::table('people_role_rights_kept')->value('id');
        $this->actingAs($admin)->delete(route('admin.roles.kept.discard', $id))->assertRedirect();
        $this->assertSame(0, DB::table('people_role_rights_kept')->count());
    }
}
