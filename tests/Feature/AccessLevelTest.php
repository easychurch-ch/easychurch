<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AccessLevel;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Kein anonymer Zugriff, E-Mail-Bestätigung, Besucher, Stufe aus dem Personendatensatz. */
class AccessLevelTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function account(array $v = []): User
    {
        return tap((new User)->forceFill($v + ['username' => 'al-'.Str::random(8), 'name' => 'Konto '.Str::random(3), 'email' => Str::random(6).'@example.org', 'tier' => 'community', 'level' => 'visitor']))->save();   // forceFill: email_verified_at ist nicht massenzuweisbar
    }

    private function person(): string
    {
        $id = (string) Str::uuid7();
        DB::table('people_persons')->insert(['id' => $id, 'first_name' => 'Pia', 'last_name' => 'Person', 'status' => 'member', 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_anonymous_gets_only_the_login(): void
    {
        foreach (['/', '/events', '/reservations', '/rota', '/overview', '/people', '/account', '/verify-email'] as $u) {
            $this->get($u)->assertRedirect('/login');
        }
        $this->enableSso();
        $this->get('/login')->assertOk();
        $this->get('/rota/ical/'.str_repeat('a', 40).'.ics')->assertNotFound();   // Dienstplan-Abo: geheimer Token, kein Login
    }

    public function test_unverified_account_must_confirm_email_first(): void
    {
        $u = $this->account(['email_verified_at' => null]);
        $this->actingAs($u)->get('/events')->assertRedirect(route('verification.notice'));
        $this->get('/verify-email')->assertOk()->assertSee($u->email);
        $this->post('/verify-email/send')->assertRedirect(route('verification.notice'));
        $this->assertSame(1, DB::table('core_audit_log')->where('entity_id', (string) $u->id)->where('action', 'verification_sent')->count());
        $this->post('/verify-email/send')->assertSessionHasErrors('email');   // höchstens eine Mail pro Minute

        $url = URL::temporarySignedRoute('verification.verify', now()->addDay(), ['id' => $u->id, 'hash' => sha1(Str::lower($u->email))]);
        auth()->logout();   // der Link funktioniert auch ohne Anmeldung (anderes Gerät)
        $this->get($url)->assertRedirect(route('home'));
        $this->assertNotNull($u->fresh()->email_verified_at);
        $this->actingAs($u->fresh())->get('/events')->assertOk();
    }

    public function test_verification_link_needs_valid_signature_and_matching_email(): void
    {
        $u = $this->account(['email_verified_at' => null]);
        $this->get("/verify-email/{$u->id}/".sha1(Str::lower($u->email)))->assertForbidden();   // ohne Signatur
        $old = URL::temporarySignedRoute('verification.verify', now()->addDay(), ['id' => $u->id, 'hash' => sha1('andere@example.org')]);
        $this->get($old)->assertRedirect('/login');
        $this->assertNull($u->fresh()->email_verified_at);
    }

    public function test_changing_the_email_resends_to_the_new_address(): void
    {
        $u = $this->account(['email_verified_at' => null]);
        $this->actingAs($u)->put('/verify-email', ['email' => 'Richtig@Example.org'])->assertRedirect(route('verification.notice'));
        $this->assertSame('richtig@example.org', $u->fresh()->email);
        $this->put('/verify-email', ['email' => 'kaputt'])->assertSessionHasErrors('email');
    }

    public function test_local_admin_needs_no_email_confirmation(): void
    {
        $root = User::create(['username' => 'rt-'.Str::random(6), 'name' => 'Root', 'tier' => 'admin', 'is_local' => true, 'email_verified_at' => null]);
        $this->actingAs($root)->get('/')->assertOk();
    }

    public function test_person_level_flows_to_the_linked_account(): void
    {
        $u = $this->account();
        $p = $this->person();
        $admin = $this->account(['tier' => 'admin', 'level' => 'leadership']);
        $this->actingAs($admin)->put("/people/$p/access", ['level' => 'leader', 'user_id' => $u->id])->assertRedirect();
        $this->assertSame($u->id, (int) DB::table('people_persons')->where('id', $p)->value('user_id'));
        $this->assertSame(['leader', 'staff'], [$u->fresh()->level, $u->fresh()->tier]);   // ab Mitarbeiter: grobe Stufe «staff»

        $this->put("/people/$p/access", ['level' => 'member', 'user_id' => $u->id]);
        $this->assertSame(['member', 'community'], [$u->fresh()->level, $u->fresh()->tier]);

        // Verknüpfung lösen: das Konto ist wieder Besucher
        $this->put("/people/$p/access", ['level' => 'leader', 'user_id' => null]);
        $this->assertSame(['visitor', 'community'], [$u->fresh()->level, $u->fresh()->tier]);
        $this->assertGreaterThanOrEqual(1, DB::table('core_audit_log')->where('entity_id', $p)->where('action', 'access_changed')->count());
    }

    public function test_only_user_admins_may_set_level_and_link(): void
    {
        $u = $this->account();
        $p = $this->person();
        $staff = $this->account(['tier' => 'staff', 'level' => 'staff']);
        $this->actingAs($staff)->put("/people/$p/access", ['level' => 'leadership', 'user_id' => $u->id])->assertForbidden();
        $this->assertSame('visitor', $u->fresh()->level);
    }

    public function test_one_account_per_person_and_local_admin_cannot_be_linked(): void
    {
        $u = $this->account();
        $p1 = $this->person();
        $p2 = $this->person();
        $root = User::create(['username' => 'rt-'.Str::random(6), 'name' => 'Root', 'tier' => 'admin', 'is_local' => true]);
        $admin = $this->account(['tier' => 'admin', 'level' => 'leadership']);
        $this->actingAs($admin)->put("/people/$p1/access", ['level' => 'member', 'user_id' => $u->id])->assertRedirect();
        $this->put("/people/$p2/access", ['level' => 'member', 'user_id' => $u->id])->assertStatus(422);
        $this->put("/people/$p2/access", ['level' => 'member', 'user_id' => $root->id])->assertStatus(422);
        $this->put("/people/$p2/access", ['level' => 'boss', 'user_id' => null])->assertSessionHasErrors('level');
    }

    public function test_platform_admin_tier_is_only_revoked_by_sso(): void
    {
        $u = $this->account(['tier' => 'admin', 'level' => 'visitor']);
        AccessLevel::apply($u);   // ohne SSO-Information bleibt Admin
        $this->assertSame('admin', $u->fresh()->tier);
        AccessLevel::apply($u, false);   // SSO meldet: nicht mehr in der Admin-Gruppe
        $this->assertSame('community', $u->fresh()->tier);
    }
}
