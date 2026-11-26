<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Benutzerseite: Warum ist das Konto nicht verknüpft? Und manuelles Verknüpfen bei genau einer passenden Person. */
class UserLinkHintTest extends TestCase
{
    use DatabaseTransactions;

    private function user(array $extra = []): User
    {
        $u = new User;
        $u->forceFill(array_merge(['username' => 'lh-'.Str::random(8), 'name' => 'Lh', 'tier' => 'community', 'level' => 'visitor', 'email_verified_at' => now()], $extra))->save();

        return $u;
    }

    public function test_grund_und_manuelles_verknuepfen(): void
    {
        $admin = $this->user(['tier' => 'admin', 'level' => 'leadership']);
        $email = strtolower('gabi'.Str::random(6)).'@example.test';
        $u = $this->user(['email' => $email, 'oidc_sub' => 's-'.Str::random(5)]);

        $this->actingAs($admin)->get('/admin/users/'.$u->id)->assertOk()->assertSee('Keine Person mit der E-Mail-Adresse');

        $p = Person::create(['first_name' => 'Gabi', 'last_name' => 'Hint'.Str::random(4), 'status' => 'prospect']);
        DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $p->id, 'type' => 'email', 'value' => $email, 'created_at' => now(), 'updated_at' => now()]);
        Settings::set('auth', 'email_confirmation', true);
        Settings::flush();
        $this->get('/admin/users/'.$u->id)->assertSee('Passende Person: Gabi')->assertSee('eingeschaltet')->assertSee('Jetzt mit dieser Person verknüpfen');

        $this->post('/admin/users/'.$u->id.'/link-person')->assertRedirect();
        $this->assertSame($u->id, $p->refresh()->user_id);
        $this->post('/admin/users/'.$u->id.'/link-person')->assertStatus(422);   // schon verknüpft
    }

    /** Ehepaar mit gemeinsamer E-Mail: der Benutzername («franziskas») entscheidet; sonst wählt die Verwaltung. */
    public function test_gemeinsame_email_wird_ueber_den_namen_aufgeloest(): void
    {
        $email = strtolower('paar'.Str::random(6)).'@example.test';
        $mk = function (string $first, string $last) use ($email) {
            $p = Person::create(['first_name' => $first, 'last_name' => $last, 'status' => 'member']);
            DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $p->id, 'type' => 'email', 'value' => $email, 'created_at' => now(), 'updated_at' => now()]);

            return $p;
        };
        $oliver = $mk('Oliver', 'Schmid');
        $franziska = $mk('Franziska', 'Schmid');

        $u = $this->user(['email' => $email, 'username' => 'franziskas', 'name' => 'franziskas']);
        $this->assertSame($franziska->id, \App\Support\PersonMatch::resolve($u));   // Vorname im Benutzernamen
        $this->assertSame($oliver->id, \App\Support\PersonMatch::resolve($this->user(['email' => $email, 'username' => 'oliver', 'name' => 'Oliver Schmid'])));

        $unklar = $this->user(['email' => $email, 'username' => 'schmid', 'name' => 'Familie']);
        $this->assertNull(\App\Support\PersonMatch::resolve($unklar));              // nicht eindeutig: nichts automatisch

        $admin = $this->user(['tier' => 'admin', 'level' => 'leadership']);
        $this->actingAs($admin)->get('/admin/users/'.$unklar->id)->assertOk()->assertSee('steht bei 2 Personen')->assertSee('Mit Oliver Schmid verknüpfen')->assertSee('Mit Franziska Schmid verknüpfen');
        $this->post('/admin/users/'.$unklar->id.'/link-person', ['person_id' => $oliver->id])->assertRedirect();
        $this->assertSame($unklar->id, $oliver->refresh()->user_id);
        $this->post('/admin/users/'.$u->id.'/link-person', ['person_id' => $oliver->id])->assertStatus(422);   // schon vergeben
    }
}
