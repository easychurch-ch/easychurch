<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\LevelRules;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Regeln der Standardrollen: Konto still anlegen, Stufe aus Gruppen/Leitung/Feldern, Rückfall auf die nächsttiefere Rolle, Dialog-Speichern. */
class LevelRulesTest extends TestCase
{
    use DatabaseTransactions;

    private function person(string $first = 'Rita'): string
    {
        return Person::create(['first_name' => $first, 'last_name' => 'Regel'.Str::random(5), 'status' => 'prospect'])->id;
    }

    private function group(string $name, ?string $parent = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_groups')->insert(['id' => $id, 'parent_id' => $parent, 'name' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function join(string $group, string $person, string $role = 'member'): void
    {
        DB::table('people_group_members')->insert(['group_id' => $group, 'person_id' => $person, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
        LevelRules::sync($person);
    }

    private function leave(string $group, string $person): void
    {
        DB::table('people_group_members')->where(['group_id' => $group, 'person_id' => $person])->delete();
        LevelRules::sync($person);
    }

    private function user(string $person): ?User
    {
        $uid = DB::table('people_persons')->where('id', $person)->value('user_id');

        return $uid ? User::find($uid) : null;
    }

    public function test_mitglied_bekommt_still_ein_konto(): void
    {
        Mail::fake();
        $p = $this->person();
        $this->assertNull($this->user($p));   // keine Regel trifft: kein Konto
        $this->join($this->group('Mitglieder'), $p);

        $u = $this->user($p);
        $this->assertNotNull($u);
        $this->assertTrue((bool) $u->auto_created);
        $this->assertNull($u->password);
        $this->assertNull($u->email_verified_at);
        $this->assertSame('member', $u->level);
        Mail::assertNothingSent();
    }

    public function test_mitarbeiter_im_ganzen_baum_und_rueckfall_stufe_fuer_stufe(): void
    {
        $p = $this->person();
        $member = $this->group('Mitglieder');
        $staffRoot = $this->group('Mitarbeiter');
        $kiosk = $this->group('Kiosk', $staffRoot);
        $gl = $this->group('GL', $staffRoot);
        $emp = $this->group('Angestellte', $staffRoot);
        $any = $this->group('Irgendeine Gruppe');

        $this->join($member, $p);
        $this->assertSame('member', $this->user($p)->refresh()->level);
        $this->join($kiosk, $p);                       // irgendein Team unter «Mitarbeiter»
        $this->assertSame('staff', $this->user($p)->refresh()->level);
        $this->join($any, $p, 'leader');               // Leiter in irgendeiner Gruppe
        $this->assertSame('leader', $this->user($p)->refresh()->level);
        $this->join($emp, $p);
        $this->assertSame('employee', $this->user($p)->refresh()->level);
        $this->join($gl, $p);
        $this->assertSame('leadership', $this->user($p)->refresh()->level);

        // Fallback: eine Rolle fällt weg, die nächsttiefere zutreffende gilt
        $this->leave($gl, $p);
        $this->assertSame('employee', $this->user($p)->refresh()->level);
        $this->leave($emp, $p);
        $this->assertSame('leader', $this->user($p)->refresh()->level);
        $this->leave($any, $p);
        $this->assertSame('staff', $this->user($p)->refresh()->level);
        $this->leave($kiosk, $p);
        $this->assertSame('member', $this->user($p)->refresh()->level);
        $this->leave($member, $p);
        $this->assertSame('visitor', $this->user($p)->refresh()->level);   // das Konto bleibt, nur noch «Registriert»
    }

    public function test_stellvertreter_zaehlt_als_leiter_normales_mitglied_nicht(): void
    {
        $p = $this->person();
        $g = $this->group('Hauskreis '.Str::random(4));
        $this->join($g, $p);
        $this->assertNull($this->user($p));
        DB::table('people_group_members')->where(['group_id' => $g, 'person_id' => $p])->update(['role' => 'deputy']);
        LevelRules::sync($p);
        $this->assertSame('leader', $this->user($p)->refresh()->level);
    }

    public function test_dialog_speichert_regel_mit_personenfeld_und_rechnet_neu(): void
    {
        $admin = new User;
        $admin->forceFill(['username' => 'adm-'.Str::random(6), 'name' => 'Adm', 'tier' => 'admin', 'level' => 'visitor', 'email_verified_at' => now()])->save();
        $p = $this->person();
        DB::table('people_persons')->where('id', $p)->update(['company' => 'Testfirma-'.Str::random(5)]);
        $company = DB::table('people_persons')->where('id', $p)->value('company');
        $original = LevelRules::all()['member'];

        $this->actingAs($admin)->put('/admin/roles/rule/member', ['match' => 'any', 'conditions' => [
            ['type' => 'field', 'field' => 'company', 'op' => 'like', 'value' => 'testfirma-%'],
            ['type' => 'field', 'field' => 'password', 'op' => '=', 'value' => 'x'],   // unbekanntes Feld wird verworfen
        ]])->assertRedirect();
        $rule = LevelRules::all()['member'];
        $this->assertCount(1, $rule['conditions']);
        $this->assertSame('member', $this->user($p)->level);   // Regel trifft: Konto und Stufe sofort

        $this->put('/admin/roles/rule/member', ['match' => 'all', 'conditions' => [
            ['type' => 'field', 'field' => 'company', 'op' => '<>', 'value' => $company],
        ]])->assertRedirect();
        $this->assertSame('visitor', $this->user($p)->refresh()->level);   // Regel trifft nicht mehr: zurück auf Registriert
        $this->assertNotSame($original, LevelRules::all()['member']);
    }

    public function test_nur_administratoren_aendern_regeln(): void
    {
        $u = new User;
        $u->forceFill(['username' => 'st-'.Str::random(6), 'name' => 'St', 'tier' => 'staff', 'level' => 'leadership', 'email_verified_at' => now()])->save();
        $before = LevelRules::all();
        $this->actingAs($u)->put('/admin/roles/rule/member', ['match' => 'any', 'conditions' => []])->assertForbidden();
        $this->assertSame($before, LevelRules::all());
    }

    public function test_still_angelegtes_konto_wird_von_der_registrierung_uebernommen(): void
    {
        \App\Support\Settings::set('auth', 'registration_open', true);
        \App\Support\Settings::set('auth', 'email_confirmation', true);
        \App\Support\Settings::flush();
        config(['mail.default' => 'array']);
        $first = 'Reto';
        $p = $this->person($first);
        $last = DB::table('people_persons')->where('id', $p)->value('last_name');
        $email = strtolower('reto'.Str::random(5)).'@example.org';
        DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $p, 'type' => 'email', 'value' => $email, 'created_at' => now(), 'updated_at' => now()]);
        $this->join($this->group('Mitglieder'), $p);
        $auto = $this->user($p);
        $this->assertSame($email, $auto->email);   // E-Mail der Person übernommen

        $this->post('/register', ['first_name' => $first, 'last_name' => $last, 'email' => $email])->assertRedirect(route('register'));
        $this->assertSame($auto->id, $this->user($p)->id);   // kein zweites Konto
        $this->assertSame(1, DB::table('users')->where('email', $email)->count());
        $this->assertSame('linked', DB::table('core_registrations')->where('user_id', $auto->id)->value('status'));
    }
}
