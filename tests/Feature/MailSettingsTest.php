<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MailSettings;
use App\Support\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** E-Mail-Versand in der Administration einrichten. */
class MailSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private function account(string $tier, string $level): User
    {
        $u = User::create(['username' => 'ms-'.Str::random(7), 'name' => 'U', 'tier' => $tier]);
        $u->forceFill(['level' => $level, 'email_verified_at' => now(), 'nda_accepted_at' => now()])->save();

        return $u;
    }

    public function test_administrator_speichert_passwort_verschluesselt_und_es_wird_verwendet(): void
    {
        $admin = $this->account('admin', 'employee');
        $data = ['host' => 'smtp.example.test', 'port' => 465, 'encryption' => 'ssl', 'username' => 'absender@example.test',
            'password' => 'Sehr-Geheim-1', 'from_address' => 'absender@example.test', 'from_name' => ''];

        $this->actingAs($admin)->put('/admin/settings/mail', $data)->assertRedirect()->assertSessionHasNoErrors();
        $stored = DB::table('core_settings')->where(['namespace' => 'mail', 'key' => 'password'])->value('value');
        $this->assertStringNotContainsString('Sehr-Geheim-1', $stored);
        $this->get('/admin/settings')->assertOk()->assertSee('smtp.example.test')->assertDontSee('Sehr-Geheim-1');

        // leeres Passwortfeld behält das Passwort
        $this->put('/admin/settings/mail', ['password' => ''] + $data)->assertSessionHasNoErrors();
        Settings::flush();
        MailSettings::apply();
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('Sehr-Geheim-1', config('mail.mailers.smtp.password'));
        $this->assertSame('absender@example.test', config('mail.from.address'));
    }

    public function test_nur_administratoren_und_testmail(): void
    {
        Mail::fake();
        $this->actingAs($this->account('staff', 'employee'))->put('/admin/settings/mail', ['port' => 587, 'encryption' => 'tls'])->assertForbidden();
        $this->actingAs($this->account('staff', 'employee'))->post('/admin/settings/mail/test', ['to' => 'a@example.test'])->assertForbidden();

        Settings::set(MailSettings::NS, 'host', '');
        config(['mail.default' => 'log']);
        $this->actingAs($this->account('admin', 'employee'))->post('/admin/settings/mail/test', ['to' => 'a@example.test'])->assertSessionHasErrors('to');
        config(['mail.default' => 'array']);
        $this->post('/admin/settings/mail/test', ['to' => 'a@example.test'])->assertSessionHas('status');
    }
}
