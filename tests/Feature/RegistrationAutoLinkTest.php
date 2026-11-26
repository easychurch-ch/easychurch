<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Registrierung: Name + E-Mail stimmen mit genau einer Person überein → Konto verknüpft, Link, Passwort. Sonst Sekretariat. */
class RegistrationAutoLinkTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::set('auth', 'registration_open', true);
        Settings::flush();
        config(['mail.default' => 'array']);
    }

    private function person(string $first, string $last, string $email): Person
    {
        $p = Person::create(['first_name' => $first, 'last_name' => $last, 'status' => 'member']);
        DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $p->id, 'type' => 'email', 'value' => $email, 'created_at' => now(), 'updated_at' => now()]);

        return $p;
    }

    private function register(string $first, string $last, string $email): void
    {
        $this->post('/register', ['first_name' => $first, 'last_name' => $last, 'email' => $email])->assertRedirect(route('register'))->assertSessionHas('sent');
    }

    private function mails(): array
    {
        return app('mail.manager')->mailer('array')->getSymfonyTransport()->messages()->all();
    }

    public function test_treffer_verknuepft_mailt_link_und_erlaubt_passwort(): void
    {
        $email = 'erika'.Str::random(5).'@example.org';
        $p = $this->person('Erika', 'Muster'.Str::random(4), $email);
        $this->register(' erika ', mb_strtoupper($p->last_name), mb_strtoupper($email));   // Gross-/Kleinschreibung egal

        $u = User::find($p->refresh()->user_id);
        $this->assertNotNull($u);
        $this->assertNull($u->password);
        $this->assertNull($u->email_verified_at);
        $this->assertSame('linked', DB::table('core_registrations')->where('user_id', $u->id)->value('status'));

        $mails = $this->mails();
        $this->assertCount(1, $mails);
        $body = $mails[0]->getOriginalMessage()->getTextBody();
        preg_match('#https?://\S+/register/complete/\S+#', $body, $m);
        $this->assertNotEmpty($m);
        $url = $m[0];

        $this->get($url)->assertOk()->assertSee('Passwort wählen')->assertSee($u->username);
        $this->assertNotNull($u->refresh()->email_verified_at);
        $this->post($url, ['password' => 'kurz', 'password_confirmation' => 'kurz'])->assertSessionHasErrors('password');
        $this->post($url, ['password' => 'Sicheres-Passwort-1', 'password_confirmation' => 'Sicheres-Passwort-1'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($u);
        $this->assertTrue(Hash::check('Sicheres-Passwort-1', $u->refresh()->password));
        // Link ist verbraucht
        $this->post('/logout');
        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_link_ohne_gueltige_signatur_wird_abgelehnt(): void
    {
        $u = User::create(['username' => 'x'.Str::random(6), 'name' => 'X', 'tier' => 'community']);
        $this->get('/register/complete/'.$u->id)->assertForbidden();
    }

    public function test_falscher_name_oder_unbekannte_mail_landet_im_sekretariat(): void
    {
        $email = 'hans'.Str::random(5).'@example.org';
        $p = $this->person('Hans', 'Beispiel'.Str::random(4), $email);
        $this->register('Hans', 'Anders', $email);                       // Nachname passt nicht
        $this->register('Hans', $p->last_name, 'andere@example.org');   // E-Mail unbekannt
        $this->assertNull($p->refresh()->user_id);
        $this->assertCount(0, $this->mails());
        $this->assertSame(2, DB::table('core_registrations')->where('status', 'pending')->whereIn('last_name', ['Anders', $p->last_name])->count());
    }

    public function test_mehrdeutig_oder_schon_verknuepft_geht_ans_sekretariat(): void
    {
        $last = 'Doppel'.Str::random(4);
        $email = 'doppel'.Str::random(5).'@example.org';
        $this->person('Dora', $last, $email);
        $this->person('Dora', $last, $email);
        $this->register('Dora', $last, $email);
        $this->assertCount(0, $this->mails());

        $q = $this->person('Quirin', 'Konto'.Str::random(4), 'q'.Str::random(5).'@example.org');
        $u = User::create(['username' => 'q'.Str::random(6), 'name' => 'Q', 'tier' => 'community']);
        $q->update(['user_id' => $u->id]);
        $this->register('Quirin', $q->last_name, DB::table('people_contacts')->where('person_id', $q->id)->value('value'));
        $this->assertCount(0, $this->mails());
    }

    public function test_geloeschte_person_wird_nicht_verknuepft(): void
    {
        $email = 'weg'.Str::random(5).'@example.org';
        $p = $this->person('Willi', 'Weg'.Str::random(4), $email);
        $p->delete();
        $this->register('Willi', $p->last_name, $email);
        $this->assertCount(0, $this->mails());
    }
    public function test_ohne_bestaetigung_fuehrt_treffer_direkt_zum_passwort(): void
    {
        Settings::set('auth', 'email_confirmation', false);
        Settings::flush();
        $email = 'direkt'.Str::random(5).'@example.org';
        $p = $this->person('Dora', 'Direkt'.Str::random(4), $email);

        $res = $this->post('/register', ['first_name' => 'Dora', 'last_name' => $p->last_name, 'email' => $email]);
        $res->assertRedirect();
        $this->assertStringContainsString('/register/complete/', $res->headers->get('Location'));
        $this->assertCount(0, $this->mails());   // keine Bestätigungsmail
        $this->assertNotNull($p->refresh()->user_id);
    }
}
