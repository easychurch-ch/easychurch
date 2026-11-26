<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Benutzerseite: Personendaten (nur lesen), Standardrolle, Name des SSO-Anbieters. */
class UserShowTest extends TestCase
{
    use DatabaseTransactions;

    private function user(array $extra = []): User
    {
        $u = new User;
        $u->forceFill(array_merge(['username' => 'us-'.Str::random(8), 'name' => 'Us', 'tier' => 'community', 'level' => 'visitor', 'email_verified_at' => now()], $extra))->save();

        return $u;
    }

    public function test_benutzerseite_zeigt_personendaten_standardrolle_und_anbietername(): void
    {
        \App\Support\Settings::set('auth', 'sso_display_name', 'Synology');
        \App\Support\Settings::flush();
        $admin = $this->user(['tier' => 'admin', 'level' => 'leadership']);
        $u = $this->user(['oidc_sub' => 'sub-'.Str::random(6), 'platform_groups' => ['users']]);
        $p = Person::create(['first_name' => 'Gabi', 'last_name' => 'Zeige'.Str::random(4), 'status' => 'prospect', 'user_id' => $u->id]);
        DB::table('people_contacts')->insert(['id' => (string) Str::uuid7(), 'person_id' => $p->id, 'type' => 'email', 'value' => 'gabi@example.org', 'created_at' => now(), 'updated_at' => now()]);

        $html = $this->actingAs($admin)->get('/admin/users/'.$u->id)->assertOk()->getContent();
        $this->assertStringContainsString('Synology-Konto', $html);
        $this->assertStringContainsString('Synology-Gruppen', $html);
        $this->assertStringContainsString('Personendaten', $html);
        $this->assertStringContainsString('gabi@example.org', $html);
        $this->assertStringContainsString('Standardrolle:', $html);
        $this->assertStringContainsString('Registriert', $html);
        $this->assertStringContainsString(route('people.show', $p->id), $html);   // Link zur Person

        $this->get('/people/'.$p->id)->assertOk()->assertSee(route('admin.users.show', $u->id), false)->assertSee('Zum Benutzer');
    }

    public function test_konto_ohne_person_zeigt_hinweis(): void
    {
        $admin = $this->user(['tier' => 'admin', 'level' => 'leadership']);
        $u = $this->user();
        $this->actingAs($admin)->get('/admin/users/'.$u->id)->assertOk()->assertSee('keine Person verknüpft');
    }

    public function test_benutzerliste_zeigt_die_rolle_statt_der_groben_stufe(): void
    {
        $admin = $this->user(['tier' => 'admin', 'level' => 'leadership']);
        $u = $this->user(['level' => 'visitor', 'name' => 'Rolle Registriert '.Str::random(5)]);
        $html = $this->actingAs($admin)->get('/admin/users?q='.urlencode($u->name))->assertOk()->getContent();
        $this->assertStringContainsString('Rolle', $html);
        $this->assertStringContainsString('Registriert', $html);
        $this->assertStringNotContainsString('Community', strip_tags(explode('<tbody', $html)[1] ?? ''));
    }

    public function test_status_kontakt_ist_waehlbar(): void
    {
        $admin = $this->user(['tier' => 'admin', 'level' => 'leadership']);
        $this->actingAs($admin)->get('/people/new')->assertOk()->assertSee('value="contact"', false)->assertSee('Kontakt');
        $this->assertContains('contact', \App\Modules\People\Models\Person::STATUS);
    }
}
