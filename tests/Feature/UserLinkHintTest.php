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
}
