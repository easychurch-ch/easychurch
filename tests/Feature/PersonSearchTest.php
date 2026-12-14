<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\People\Models\Person;
use App\Support\LevelMatrix;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Stark eingeschränkte Personensuche für Registrierte und Mitarbeiter. */
class PersonSearchTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $level): User
    {
        $u = User::create(['username' => 'u-'.Str::random(7), 'name' => 'U', 'tier' => 'community']);
        $u->forceFill(['level' => $level, 'email_verified_at' => now(), 'nda_accepted_at' => now()])->save();

        return $u;
    }

    private function person(string $first, string $last, string $status = 'member', array $extra = []): Person
    {
        return Person::create(['first_name' => $first, 'last_name' => $last, 'status' => $status] + $extra);
    }

    public function test_registrierte_und_mitarbeiter_suchen_nur_namen(): void
    {
        $this->person('Maria', 'Muster', 'member', ['notes' => 'GEHEIM']);
        $this->person('Marianne', 'Ehemalig', 'former');
        $this->person('Max', 'Gelöscht')->delete();
        foreach (['visitor', 'staff'] as $level) {
            $r = $this->actingAs($this->user($level))->get('/search/people?q=Mari')->assertOk();
            $r->assertSee('Maria Muster')->assertDontSee('Ehemalig')->assertDontSee('GEHEIM');
        }
        $this->get('/search/people?q=Max')->assertSee('Keine Person gefunden');
    }

    public function test_mindestens_zwei_buchstaben_und_keine_liste(): void
    {
        $this->person('Anna', 'Alt');
        $r = $this->actingAs($this->user('visitor'))->get('/search/people?q=A')->assertOk();
        $r->assertSee('mindestens zwei Buchstaben')->assertDontSee('Anna Alt');
        $this->get('/search/people')->assertOk()->assertDontSee('Anna Alt');
    }

    public function test_gaeste_werden_zur_anmeldung_geleitet(): void
    {
        $this->get('/search/people?q=Maria')->assertRedirect('/login');
    }

    public function test_standardstufen_systemadmin_ab_angestellte_suche_ab_registriert(): void
    {
        $d = collect(LevelMatrix::defaults())->pluck('level', 'key');
        $this->assertSame('visitor', $d['people.search']);
        $this->assertSame('visitor', $d['menu.search']);
        foreach (['menu.admin.system', 'menu.admin.roles', 'menu.admin.import', 'menu.admin.settings', 'menu.admin.event-groups'] as $k) {
            $this->assertSame('leadership', $d[$k], $k);
        }
        $this->assertSame('member', $d['menu.admin.users']);
    }
}