<?php

namespace Tests\Feature;

use App\Http\Controllers\EmailVerificationController;
use App\Models\User;
use App\Support\MailSettings;
use App\Support\MailTestMode;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** E-Mail-Testmodus: nur Registrierung nach aussen, alles andere an die Testadresse, jede Mail als .eml. */
class MailTestModeTest extends TestCase
{
    use DatabaseTransactions;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/ec-mail-'.Str::random(8);
        config(['easychurch.mail_test_dir' => $this->dir, 'mail.default' => 'array']);
        Settings::set(MailSettings::NS, 'test_mode', true);
        Settings::set(MailSettings::NS, 'test_address', 'test@example.test');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        Settings::flush();
        parent::tearDown();
    }

    private function account(string $email, string $tier = 'community'): User
    {
        $u = User::create(['username' => 'mt-'.Str::random(7), 'name' => 'U', 'tier' => $tier]);
        $u->forceFill(['email' => $email, 'level' => $tier === 'admin' ? 'employee' : 'visitor', 'email_verified_at' => now(), 'nda_accepted_at' => now()])->save();

        return $u;
    }

    /** @return list<\Symfony\Component\Mime\Email> */
    private function sent(): array
    {
        return app('mailer')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage())->all();
    }

    private function files(): array
    {
        return is_dir($this->dir) ? array_map(fn ($f) => $f->getFilename(), File::files($this->dir)) : [];
    }

    public function test_andere_mails_gehen_an_die_testadresse_und_werden_abgelegt(): void
    {
        $email = 'mt-'.Str::lower(Str::random(8)).'@example.test';
        $user = $this->account($email);

        Mail::raw('Inhalt', fn ($m) => $m->to($email)->cc('cc@example.test')->bcc('bcc@example.test')->subject('Rolle'));

        $mail = $this->sent()[0];
        $this->assertSame(['test@example.test'], array_map(fn ($a) => $a->getAddress(), $mail->getTo()));
        $this->assertSame([], $mail->getCc());
        $this->assertSame([], $mail->getBcc());
        $this->assertStringContainsString($email, $mail->getSubject());
        $files = $this->files();
        $this->assertCount(1, $files);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}_\d{6}_'.preg_quote($user->username, '/').'\.eml$/', $files[0]);
        $this->assertStringContainsString('X-Original-To: '.$email, File::get($this->dir.'/'.$files[0]));
    }

    public function test_registrierung_geht_an_die_echte_adresse(): void
    {
        $user = $this->account('mt-'.Str::lower(Str::random(8)).'@example.test');

        EmailVerificationController::sendMail($user);

        $mail = $this->sent()[0];
        $this->assertSame([$user->email], array_map(fn ($a) => $a->getAddress(), $mail->getTo()));
        $this->assertFalse($mail->getHeaders()->has('X-Easychurch-Registration'));
        $this->assertCount(1, $this->files());
    }

    public function test_ohne_testmodus_bleibt_alles_wie_es_ist(): void
    {
        Settings::set(MailSettings::NS, 'test_mode', false);

        Mail::raw('Inhalt', fn ($m) => $m->to('a@example.test')->subject('Rolle'));

        $this->assertSame('a@example.test', $this->sent()[0]->getTo()[0]->getAddress());
        $this->assertSame('Rolle', $this->sent()[0]->getSubject());
        $this->assertSame([], $this->files());
    }

    public function test_administrator_schaltet_den_testmodus(): void
    {
        $admin = $this->account('mt-'.Str::lower(Str::random(8)).'@example.test', 'admin');
        $base = ['port' => 587, 'encryption' => 'tls'];

        $this->actingAs($admin)->put('/admin/settings/mail', $base + ['test_mode' => '1', 'test_address' => ''])->assertSessionHasErrors('test_address');
        $this->put('/admin/settings/mail', $base)->assertSessionHasNoErrors();
        $this->assertFalse(MailTestMode::active());
        $this->put('/admin/settings/mail', $base + ['test_mode' => '1', 'test_address' => 'post@example.test'])->assertSessionHasNoErrors();
        $this->assertTrue(MailTestMode::active());
        $this->get('/admin/settings')->assertOk()->assertSee('Testmodus ist eingeschaltet')->assertSee('post@example.test');
    }
}
