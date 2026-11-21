<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Infoseiten (Markdown), externe Links im Portal, Profil und Passwort. */
class PortalPagesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
    }

    private function user(string $tier): User
    {
        return User::create(['username' => 'pp-'.Str::random(8), 'name' => 'Test '.Str::random(3), 'tier' => $tier]);
    }

    private function visitor(): User
    {
        return User::create(['username' => 'pv-'.Str::random(8), 'name' => 'Besucher', 'tier' => 'community', 'level' => 'visitor']);
    }

    public function test_page_crud_with_markdown_sanitized(): void
    {
        $slug = 'seite-'.Str::lower(Str::random(6));
        $this->actingAs($this->user('admin'))->post('/admin/pages', ['title' => 'Willkommen', 'slug' => $slug, 'visibility' => 'public', 'published' => 1,
            'content_markdown' => "# Hallo\n\n**fett** <script>alert(1)</script> [böse](javascript:alert(1)) [gut](https://example.org)"])->assertRedirect();
        $id = DB::table('portal_pages')->where('slug', $slug)->value('id');
        $this->assertNotNull($id);
        $html = $this->get("/info/$slug")->assertOk()->getContent();
        $this->assertStringContainsString('<strong>fett</strong>', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('javascript:alert', $html);
        $this->assertStringContainsString('https://example.org', $html);
        $this->post('/admin/pages', ['title' => 'Doppelt', 'slug' => $slug, 'visibility' => 'public'])->assertSessionHasErrors('slug');
        $this->post('/admin/pages', ['title' => 'Schlecht', 'slug' => 'Böser Slug', 'visibility' => 'public'])->assertSessionHasErrors('slug');
        $this->delete("/admin/pages/$id")->assertRedirect();
        $this->assertSame(0, DB::table('portal_pages')->where('id', $id)->count());
    }

    public function test_visibility_and_published(): void
    {
        $make = fn (string $vis, bool $pub) => tap('p-'.Str::lower(Str::random(6)), fn ($s) => DB::table('portal_pages')->insert(['id' => (string) Str::uuid7(), 'slug' => $s, 'title' => 'T '.$s,
            'visibility' => $vis, 'published' => $pub, 'created_at' => now(), 'updated_at' => now()]));
        [$public, $community, $staff, $draft] = [$make('public', true), $make('community', true), $make('staff', true), $make('public', false)];
        $this->get("/info/$public")->assertRedirect('/login');   // kein anonymer Zugriff mehr
        $this->actingAs($this->user('community'));
        $this->get("/info/$public")->assertOk();
        $this->get("/info/$community")->assertOk();
        $this->get("/info/$draft")->assertNotFound();
        $this->get("/info/$staff")->assertNotFound();
        $this->actingAs($this->user('staff'))->get("/info/$staff")->assertOk();
    }

    public function test_admin_pages_need_permission_and_links_validate(): void
    {
        $this->actingAs($this->user('community'))->get('/admin/pages')->assertForbidden();
        $admin = $this->user('admin');
        Permissions::flush();
        $this->actingAs($admin)->get('/admin/pages')->assertOk();
        $this->post('/admin/links', ['title' => 'X', 'url' => 'javascript:alert(1)', 'visibility' => 'public'])->assertSessionHasErrors('url');
        $this->post('/admin/links', ['title' => 'Homepage-'.Str::random(4), 'url' => 'https://example.org', 'visibility' => 'public'])->assertRedirect();
    }

    public function test_home_shows_page_and_link_tiles_by_visibility(): void
    {
        $t = 'Kachel'.Str::random(5);
        DB::table('portal_pages')->insert(['id' => (string) Str::uuid7(), 'slug' => 'k-'.Str::lower(Str::random(5)), 'title' => $t, 'visibility' => 'public', 'published' => true, 'created_at' => now(), 'updated_at' => now()]);
        $l = 'Extern'.Str::random(5);
        DB::table('portal_links')->insert(['id' => (string) Str::uuid7(), 'title' => $l, 'url' => 'https://example.org', 'visibility' => 'staff', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->user('community'))->get('/')->assertOk()->assertSee($t)->assertDontSee($l);
        $this->actingAs($this->user('staff'))->get('/')->assertSee($l)->assertSee('target="_blank"', false);
        // Besucher sehen weder Infoseiten noch Links
        $this->actingAs($this->visitor())->get('/')->assertOk()->assertDontSee($t)->assertDontSee($l);
    }

    public function test_profile_update_and_password_change(): void
    {
        $u = $this->user('community');
        $u->forceFill(['password' => Hash::make('Altes-Passwort-1')])->save();
        $this->actingAs($u)->get('/account')->assertOk()->assertSee('Passwort ändern');
        $this->put('/account', ['name' => 'Neuer Name', 'email' => 'neu@example.org'])->assertRedirect(route('verification.notice'));
        $this->assertSame('Neuer Name', $u->fresh()->name);
        $this->assertNull($u->fresh()->email_verified_at);   // neue Adresse: erst bestätigen
        $u->forceFill(['email_verified_at' => now()])->save();
        $this->put('/account/password', ['current_password' => 'falsch', 'password' => 'Neues-Passwort-22', 'password_confirmation' => 'Neues-Passwort-22'])->assertSessionHasErrors('current_password');
        $this->put('/account/password', ['current_password' => 'Altes-Passwort-1', 'password' => 'kurz', 'password_confirmation' => 'kurz'])->assertSessionHasErrors('password');
        $this->put('/account/password', ['current_password' => 'Altes-Passwort-1', 'password' => 'Neues-Passwort-22', 'password_confirmation' => 'Neues-Passwort-22'])->assertRedirect();
        $this->assertTrue(Hash::check('Neues-Passwort-22', $u->fresh()->password));
        $log = DB::table('core_audit_log')->where('action', 'password_changed')->latest('created_at')->value('diff');
        $this->assertNull($log);   // kein Passwort im Protokoll
    }

    public function test_sso_account_has_no_password_form(): void
    {
        $u = $this->user('community');   // ohne Passwort
        $this->actingAs($u)->get('/account')->assertOk()->assertDontSee('Passwort ändern');
        $this->put('/account/password', ['current_password' => 'x', 'password' => 'Neues-Passwort-22', 'password_confirmation' => 'Neues-Passwort-22'])->assertForbidden();
    }

    public function test_news_are_colored_tiles_on_portal_with_modal(): void
    {
        $long = str_repeat('Langer Text. ', 40);
        $id = (string) Str::uuid7();
        DB::table('portal_news')->insert(['id' => $id, 'title' => 'Kachel-News', 'body_html' => "<p>{$long}</p>", 'is_visible' => true, 'published_on' => today(), 'sort_order' => -999, 'created_at' => now(), 'updated_at' => now()]);
        $html = $this->actingAs($this->user('community'))->get('/')->assertOk()->assertSee('Kachel-News')->assertSee('data-news-open="n-'.$id.'"', false)->getContent();
        $this->assertStringContainsString('<dialog class="news-modal" id="n-'.$id.'"', $html);
        $this->assertMatchesRegularExpression('/app-card c-n\d/', $html);
        $this->assertStringContainsString('…', $html);                           // Kachel zeigt gekürzten Text
        $this->assertStringNotContainsString('Kachel-News', $this->get('/overview')->getContent());   // News nicht mehr auf der Übersicht
    }

    public function test_overview_week_tiles_rooms_by_day_and_floor(): void
    {
        $g = (string) Str::uuid7();
        DB::table('events_groups')->insert(['id' => $g, 'name' => 'ÜGruppe', 'color' => '#336699', 'created_at' => now(), 'updated_at' => now()]);
        $e = (string) Str::uuid7();
        DB::table('events_events')->insert(['id' => $e, 'group_id' => $g, 'title' => 'Übersicht-Termin', 'starts_at' => now()->addDay()->setTime(10, 0), 'ends_at' => now()->addDay()->setTime(11, 0), 'location' => 'Kirche Waldau',
            'description' => 'Alle Details hier', 'is_published' => true, 'created_at' => now(), 'updated_at' => now()]);
        $rid = (string) Str::uuid7();
        DB::table('reservations_resources')->insert(['id' => $rid, 'name' => 'O99 Testraum', 'color' => '#aa3300', 'floor' => 'Obergeschoss', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reservations_reservations')->insert(['id' => (string) Str::uuid7(), 'resource_id' => $rid, 'starts_at' => now()->addDay()->setTime(14, 0), 'ends_at' => now()->addDay()->setTime(15, 0), 'purpose' => 'Sitzung Vorstand',
            'contact_name' => 'Hans Geheim', 'status' => 'confirmed', 'created_at' => now(), 'updated_at' => now()]);
        $guest = $this->actingAs($this->user('community'))->get('/overview')->assertOk()->assertSee('Übersicht-Termin')->assertSee('ev-badge', false)->assertSee('data-ev-open="e-'.$e.'"', false)
            ->assertSee('Alle Details hier')->assertSee('Obergeschoss')->assertSee('Beschreibung: Sitzung Vorstand')->getContent();
        $this->assertLessThan(strpos($guest, 'Reservierte Räume'), strpos($guest, 'Nächste 2 Wochen'));
        $this->assertStringContainsString('Reserviert von: Hans Geheim', $guest);
    }

    public function test_news_input_limits(): void
    {
        $this->actingAs($this->user('admin'));
        Permissions::flush();
        $this->post('/admin/news', ['title' => str_repeat('T', 71), 'body_html' => 'x'])->assertSessionHasErrors('title');
        $this->post('/admin/news', ['title' => 'Ok', 'body_html' => '<p>'.str_repeat('a', 1501).'</p>'])->assertSessionHasErrors('body_html');
        $this->post('/admin/news', ['title' => 'Ok-'.Str::random(4), 'body_html' => '<p>kurz</p>', 'is_visible' => 1])->assertSessionHasNoErrors();
    }
}
