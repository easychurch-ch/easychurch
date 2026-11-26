<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** «419 Page Expired» führt zurück zur Anmeldung (bzw. zur vorigen Seite) mit einer verständlichen Meldung. */
class SessionExpiredTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->post('/_abgelaufen', fn () => throw new TokenMismatchException);
    }

    public function test_gast_landet_mit_hinweis_auf_der_anmeldung(): void
    {
        $this->post('/_abgelaufen')->assertRedirect(route('login'))->assertSessionHas('notice', 'Die Sitzung ist abgelaufen. Bitte melde dich neu an.');
        $this->get('/syslogin')->assertOk();   // Anmeldeseiten rendern auch ohne Hinweis
    }

    public function test_angemeldeter_geht_zurueck_mit_meldung(): void
    {
        $u = new User;
        $u->forceFill(['username' => 'se-'.Str::random(8), 'name' => 'Se', 'tier' => 'staff', 'level' => 'staff', 'email_verified_at' => now()])->save();
        $this->actingAs($u)->from('/account')->post('/_abgelaufen')->assertRedirect('/account')->assertSessionHas('error');
    }
}
