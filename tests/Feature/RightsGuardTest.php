<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\GroupAccess;
use App\Support\Invitation;
use App\Support\LevelRules;
use App\Support\Permissions;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Niemand vergibt über Gruppen mehr Rechte, als er selbst hat; Konten mit besonderen Rechten verknüpft das Sekretariat. */
class RightsGuardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        GroupAccess::flush();
        Permissions::flush();
        LevelRules::seedDefaults();
        config(['mail.default' => 'array']);
        Settings::set('auth', 'registration_open', true);
        Settings::set('auth', 'sso_provider', 'none');
        Settings::flush();
    }

    private function person(string $first, ?string $level = null, ?User $user = null): string
    {
        $id = Person::create(['first_name' => $first, 'last_name' => 'Test'.Str::random(5), 'status' => 'member'])->id;
        DB::table('people_persons')->where('id', $id)->update(['level' => $level ?? 'visitor', 'user_id' => $user?->id]);

        return $id;
    }

    /** @return array{0: User, 1: string} Konto und Person */
    private function account(string $level, string $tier = 'staff'): array
    {
        $u = new User;
        $u->forceFill(['username' => 'rg-'.Str::random(8), 'name' => 'Rg', 'tier' => $tier, 'level' => $level, 'email_verified_at' => now()])->save();

        return [$u, $this->person('Konto', $level, $u)];
    }

    private function group(string $name, array $extra = []): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_groups')->insert($extra + ['id' => $id, 'name' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function join(string $group, string $person, string $role = 'member'): void
    {
        DB::table('people_group_members')->insert(['group_id' => $group, 'person_id' => $person, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function isMember(string $group, string $person): bool
    {
        return DB::table('people_group_members')->where(['group_id' => $group, 'person_id' => $person])->exists();
    }

    private function contact(string $person, string $email): void
    {
        DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $person, 'type' => 'email', 'value' => $email, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function register(string $person, string $email): void
    {
        $p = DB::table('people_persons')->where('id', $person)->first();
        $this->post('/register', ['first_name' => $p->first_name, 'last_name' => $p->last_name, 'email' => $email])->assertSessionHas('sent');
    }

    public function test_aufnahme_in_eine_rolle_bestaetigt_nur_die_systemadministration(): void
    {
        [$employee, $self] = $this->account('employee');
        [$admin] = $this->account('employee', 'admin');
        $role = $this->group('Rolle '.Str::random(4), ['is_role' => true]);
        DB::table('people_group_grants')->insert(['group_id' => $role, 'key' => 'admin.plugins']);

        $this->actingAs($employee)->post("/people/groups/{$role}/members", ['person_id' => $self])->assertSessionHas('status');
        $this->assertFalse($this->isMember($role, $self));
        $request = DB::table('people_member_requests')->where(['target_id' => $role, 'person_id' => $self, 'status' => 'pending'])->value('id');
        $this->assertNotNull($request);

        $this->actingAs($employee)->post(route('people.groups.requests.approve', $request))->assertSessionHasErrors('request');
        $this->assertFalse($this->isMember($role, $self));

        $this->actingAs($admin)->post(route('people.groups.requests.approve', $request))->assertSessionHasNoErrors();
        $this->assertTrue($this->isMember($role, $self));
    }

    public function test_gewoehnliche_gruppen_bleiben_wie_bisher(): void
    {
        [$employee] = $this->account('employee');
        $g = $this->group('Hauskreis '.Str::random(4));
        $p = $this->person('Paul');
        $this->actingAs($employee)->post("/people/groups/{$g}/members", ['person_id' => $p, 'role' => 'leader']);
        $this->assertTrue($this->isMember($g, $p));
        $this->actingAs($employee)->put("/people/groups/{$g}/members/{$p}", ['role' => 'deputy']);
        $this->assertSame('deputy', DB::table('people_group_members')->where(['group_id' => $g, 'person_id' => $p])->value('role'));
    }

    public function test_keine_hoehere_stufe_als_die_eigene_ueber_die_regeln(): void
    {
        // Mitarbeiter mit dem Einzelrecht «Gruppen», aber ohne die Stufe «Angestellte»
        [$staff, $self] = $this->account('staff');
        $own = $this->group('Sekretariat '.Str::random(4), ['is_role' => true]);
        DB::table('people_group_grants')->insert([['group_id' => $own, 'key' => 'people.groups'], ['group_id' => $own, 'key' => 'people.read']]);
        $staff->forceFill(['nda_accepted_at' => now()])->save();
        $this->join($own, $self);
        Permissions::flush();
        $employees = DB::table('people_groups')->where('name', 'Angestellte')->value('id') ?? $this->group('Angestellte');

        $this->actingAs($staff)->post("/people/groups/{$employees}/members", ['person_id' => $self])->assertRedirect()->assertSessionHas('status');
        $this->assertFalse($this->isMember($employees, $self));

        // auch nicht durch Umbenennen einer Gruppe, in der man schon Mitglied ist
        $g = $this->group('Chor '.Str::random(4));
        $this->join($g, $self);
        $this->actingAs($staff)->put("/people/groups/{$g}", ['name' => 'Angestellte', 'is_active' => 1])->assertSessionHasErrors('name');
        $this->assertStringStartsWith('Chor', DB::table('people_groups')->where('id', $g)->value('name'));
        $this->actingAs($staff)->put("/people/groups/{$g}", ['name' => 'Chor neu', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Chor neu', DB::table('people_groups')->where('id', $g)->value('name'));
    }

    public function test_registrierung_verknuepft_personen_mit_besonderen_rechten_nicht_von_selbst(): void
    {
        foreach (['leader', 'leadership', 'employee'] as $level) {
            $p = $this->person('Vera', $level);
            $this->contact($p, $mail = Str::lower(Str::random(8)).'@example.org');
            $this->register($p, $mail);
            $this->assertNull(DB::table('people_persons')->where('id', $p)->value('user_id'), $level);
            $this->assertSame('pending', DB::table('core_registrations')->where('email', $mail)->value('status'));
        }
        [$admin] = $this->account('employee', 'admin');
        $this->actingAs($admin)->get('/admin/registrations')->assertOk()->assertSee('Bitte zuerst nachfragen');
    }

    public function test_adresse_von_der_gruppenleitung_ist_kein_nachweis(): void
    {
        [$leader, $self] = $this->account('leader');
        $g = $this->group('Kreis '.Str::random(4));
        $p = $this->person('Mia', 'member');
        $this->join($g, $self, 'leader');
        $this->join($g, $p);
        $mail = Str::lower(Str::random(8)).'@example.org';
        $this->actingAs($leader)->post("/people/{$p}/contacts", ['type' => 'email', 'value' => $mail, 'sensitivity' => 'internal'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('people_contacts', ['person_id' => $p, 'value' => $mail]);
        auth()->logout();
        $this->register($p, $mail);
        $this->assertNull(DB::table('people_persons')->where('id', $p)->value('user_id'));
        $this->assertFalse(Invitation::send($p)[0]);

        // vom Sekretariat erfasst: wie bisher
        [$employee] = $this->account('employee');
        $q = $this->person('Nora', 'member');
        $mail = Str::lower(Str::random(8)).'@example.org';
        $this->actingAs($employee)->post("/people/{$q}/contacts", ['type' => 'email', 'value' => $mail, 'sensitivity' => 'internal'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->register($q, $mail);
        $this->assertNotNull(DB::table('people_persons')->where('id', $q)->value('user_id'));
    }

    public function test_sonderzeichen_in_der_adresse_werden_abgelehnt_und_nie_als_html_ausgegeben(): void
    {
        $bad = '"<svg/onload=alert(1)>"@example.org';
        $this->post('/register', ['first_name' => 'Max', 'last_name' => 'Neu', 'email' => $bad])->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('core_registrations', ['email' => $bad]);

        [$admin] = $this->account('employee', 'admin');
        $u = new User;
        $u->forceFill(['username' => 'x-'.Str::random(8), 'name' => 'X', 'tier' => 'community', 'level' => 'visitor', 'email' => $bad, 'email_verified_at' => now()])->save();
        $this->actingAs($admin)->get("/admin/users/{$u->id}")->assertOk()->assertDontSee('<svg/onload', false);
    }

    /** @param list<string> $keys */
    private function specialRole(array $keys, ?User $for = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('core_roles')->insert(['id' => $id, 'name' => 'R '.Str::random(8), 'created_at' => now(), 'updated_at' => now()]);
        foreach ($keys as $k) {
            DB::table('core_role_permissions')->insert(['role_id' => $id, 'permission_key' => $k]);
        }
        if ($for) {
            DB::table('core_user_roles')->insert(['user_id' => $for->id, 'role_id' => $id]);
        }
        Permissions::flush();

        return $id;
    }

    /** @return list<string> */
    private function rolesOf(User $u): array
    {
        return DB::table('core_user_roles')->where('user_id', $u->id)->pluck('role_id')->sort()->values()->all();
    }

    public function test_spezialrollen_nur_mit_den_eigenen_rechten(): void
    {
        [$by] = $this->account('staff');
        [$other] = $this->account('member', 'community');
        [$admin] = $this->account('employee', 'admin');
        $mine = $this->specialRole(['admin.roles', 'admin.users', 'people.read'], $by);
        $small = $this->specialRole(['people.read']);
        $big = $this->specialRole(['admin.system']);
        $sensitive = $this->specialRole(['people.fields.sensitive']);

        $this->actingAs($by)->put("/admin/users/{$by->id}/roles", ['roles' => [$mine, $small]])->assertForbidden();
        $this->put("/admin/users/{$other->id}/roles", ['roles' => [$big]])->assertForbidden();
        $this->put("/admin/users/{$other->id}/roles", ['roles' => [$sensitive]])->assertForbidden();
        $this->put("/admin/users/{$other->id}/roles", ['roles' => [$small]])->assertRedirect();
        $this->assertSame([$small], $this->rolesOf($other));

        // Eine Rolle, die man nicht vergeben darf, ist im Formular gesperrt und bleibt beim Speichern erhalten
        DB::table('core_user_roles')->insert(['user_id' => $other->id, 'role_id' => $big]);
        $this->get("/admin/users/{$other->id}")->assertOk()->assertSee('Diese Rolle vergibt nur ein Administrator.');
        $this->put("/admin/users/{$other->id}/roles", ['roles' => []])->assertRedirect();
        $this->assertSame([$big], $this->rolesOf($other));
        $this->actingAs($admin)->put("/admin/users/{$other->id}/roles", ['roles' => []])->assertRedirect();
        $this->assertSame([], $this->rolesOf($other));
    }

    public function test_rolle_bearbeiten_nur_mit_den_eigenen_rechten(): void
    {
        [$by] = $this->account('staff');
        $mine = $this->specialRole(['admin.roles', 'people.read'], $by);
        $big = $this->specialRole(['admin.system']);
        $save = fn (string $id, array $keys, string $groups = '') => $this->actingAs($by)->put("/admin/roles/{$id}", ['name' => 'N '.Str::random(8), 'permissions' => $keys, 'platform_groups' => $groups]);

        $save($mine, ['admin.roles', 'people.read', 'admin.system'])->assertForbidden();
        $save($big, ['admin.system'], 'meine-gruppe')->assertForbidden();
        $save($big, ['admin.system'])->assertRedirect();   // Name ändern geht, die Rechte bleiben
        $save($mine, ['admin.roles', 'people.read'], 'buero')->assertForbidden();   // sensibles Recht: nur Administratoren
        $save($this->specialRole(['people.read']), ['people.read'], 'buero')->assertRedirect();
    }

    public function test_zugang_einer_person_nur_bis_zur_eigenen_stufe(): void
    {
        [$by, $self] = $this->account('staff');
        $this->specialRole(['admin.users', 'people.read'], $by);
        [$free] = $this->account('visitor', 'community');
        DB::table('people_persons')->where('user_id', $free->id)->update(['user_id' => null]);
        $member = $this->person('Mia', 'member');
        $boss = $this->person('Boss', 'leadership');
        [$chief, $chiefPerson] = $this->account('employee');
        $access = fn (string $person, string $level, ?User $u = null) => $this->actingAs($by)->put("/people/{$person}/access", ['level' => $level, 'user_id' => $u?->id]);

        $access($self, 'employee', $by)->assertForbidden();
        $access($member, 'employee')->assertForbidden();
        $access($member, 'member', $by)->assertStatus(422);   // schon mit der eigenen Person verknüpft
        $access($boss, 'leadership', $free)->assertForbidden();
        $access($chiefPerson, 'employee')->assertForbidden();   // Konto einer höheren Person abhängen
        $access($member, 'staff', $free)->assertRedirect();
        $this->assertSame('staff', $free->fresh()->level);
    }

    public function test_administratoren_sperrt_nur_ein_administrator(): void
    {
        [$by] = $this->account('staff');
        $this->specialRole(['admin.users'], $by);
        [$admin] = $this->account('employee', 'admin');
        $this->actingAs($by)->put("/admin/users/{$admin->id}/lock", ['locked' => 1])->assertStatus(422);
        $this->assertNull($admin->fresh()->locked_at);
    }
}
