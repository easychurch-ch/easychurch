<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\Avatar;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Profilbilder: eigenes Bild vor Gravatar vor Initialen. */
class AvatarTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Permissions::flush();
        Http::preventStrayRequests();
    }

    private function user(string $level = 'staff'): User
    {
        $u = new User;
        $u->forceFill(['username' => 'av-'.Str::random(8), 'name' => 'Anna Muster', 'email' => Str::lower(Str::random(8)).'@example.test', 'email_verified_at' => now(),
            'tier' => $level === 'visitor' ? 'community' : 'staff', 'level' => $level])->save();

        return $u;
    }

    private function png(int $w = 40, int $h = 20): string
    {
        $i = imagecreatetruecolor($w, $h);
        ob_start();
        imagepng($i);

        return (string) ob_get_clean();
    }

    private function path(User $u): string
    {
        return "/avatar/{$u->id}/".Avatar::key($u->id);
    }

    public function test_gravatar_wird_vom_server_geholt_und_gemerkt(): void
    {
        $u = $this->user();
        Http::fake(['gravatar.com/*' => Http::response($this->png(), 200, ['Content-Type' => 'image/png'])]);

        $page = $this->actingAs($u)->get('/account')->assertOk()->assertSee('/avatar/'.$u->id.'/', false)->assertSee('Wir nehmen automatisch')->assertDontSee('Eigenes Bild entfernen');
        $this->assertStringNotContainsString(hash('sha256', $u->email), $page->getContent());   // der Hash steht nie in der Seite

        $this->get($this->path($u))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($this->path($u))->assertOk();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://gravatar.com/avatar/'.hash('sha256', $u->email).'?') && str_contains($r->url(), 'd=404'));

        // neue E-Mail-Adresse: das alte Bild gilt nicht mehr
        $u->forceFill(['email' => 'neu-'.$u->email])->save();
        $this->get($this->path($u))->assertOk();
        Http::assertSentCount(2);
    }

    public function test_ohne_gravatar_bleiben_die_initialen(): void
    {
        $u = $this->user();
        Http::fake(['gravatar.com/*' => Http::response('', 404)]);
        $this->actingAs($u)->get($this->path($u))->assertNotFound();
        $this->assertNull(Avatar::url($u->id));
        $this->assertStringContainsString('>AM<', (string) Avatar::html($u->id, $u->name));
        $this->assertStringNotContainsString('<img', (string) Avatar::html($u->id, $u->name));
    }

    public function test_gravatar_nicht_erreichbar_wird_nicht_dauernd_gefragt(): void
    {
        [$a, $b] = [$this->user(), $this->user()];
        Http::fake(['gravatar.com/*' => Http::response('', 503)]);
        $this->actingAs($a)->get($this->path($a))->assertNotFound();
        $this->get($this->path($b))->assertNotFound();
        Http::assertSentCount(1);
        $this->assertFalse(DB::table('core_avatars')->whereIn('user_id', [$a->id, $b->id])->exists());
    }

    public function test_eigenes_bild_hat_vorrang_und_laesst_sich_entfernen(): void
    {
        foreach (['staff', 'visitor'] as $level) {
            $u = $this->user($level);
            $this->actingAs($u)->post('/account/avatar', ['avatar' => UploadedFile::fake()->createWithContent('foto.png', $this->png(600, 300))])->assertSessionHasNoErrors()->assertRedirect();
            $res = $this->get($this->path($u))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
            $this->assertSame([256, 256], array_slice(getimagesizefromstring($res->getContent()), 0, 2));
            $this->get('/account')->assertOk()->assertSee('Eigenes Bild entfernen')->assertDontSee('@else')->assertDontSee('Wir nehmen automatisch');

            $this->delete('/account/avatar')->assertRedirect();
            $this->assertFalse(Avatar::hasOwn($u->id));
        }
        Http::assertNothingSent();
    }

    public function test_nur_echte_bilder(): void
    {
        $u = $this->user();
        $this->actingAs($u)->post('/account/avatar', ['avatar' => UploadedFile::fake()->createWithContent('x.jpg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>')])->assertSessionHasErrors('avatar');
        $this->assertFalse(Avatar::hasOwn($u->id));
    }

    public function test_bild_nur_angemeldet_und_mit_richtigem_schluessel(): void
    {
        $u = $this->user();
        $this->assertNotSame(200, $this->get($this->path($u))->getStatusCode());
        $this->actingAs($u)->get("/avatar/{$u->id}/".str_repeat('0', 24))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_personen_zeigen_das_bild_ihres_kontos(): void
    {
        $admin = $this->user();
        $admin->forceFill(['tier' => 'admin'])->save();
        $u = $this->user();
        $name = 'Bild'.Str::random(6);
        $with = Person::create(['first_name' => 'Anna', 'last_name' => $name, 'status' => 'member', 'user_id' => $u->id]);
        $without = Person::create(['first_name' => 'Beat', 'last_name' => $name, 'status' => 'member']);
        $this->assertStringContainsString("/avatar/{$u->id}/", (string) Avatar::forPerson($with->id, 'Anna '.$name));
        $this->assertStringNotContainsString('<img', (string) Avatar::forPerson($without->id, 'Beat '.$name));

        $this->actingAs($admin)->get('/people?q='.$name)->assertOk()->assertSee("/avatar/{$u->id}/", false);
        $this->get('/people/'.$with->id)->assertOk()->assertSee("/avatar/{$u->id}/", false);
        $this->get('/people/'.$with->id.'/edit')->assertOk()->assertSee("/avatar/{$u->id}/", false);
        $this->get('/people/lookup?q='.$name)->assertOk()->assertSee('avatar', false);
        $this->get('/admin/users/'.$u->id)->assertOk()->assertSee("/avatar/{$u->id}/", false);
    }
}
