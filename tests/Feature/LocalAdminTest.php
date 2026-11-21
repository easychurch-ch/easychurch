<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LocalAdmin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Passwort des eingebauten Administrators: steht eines in easychurch.cnf, wird es beim nächsten Login übernommen und dort geleert. */
class LocalAdminTest extends TestCase
{
    use DatabaseTransactions;

    private string $cnf;

    private ?string $backup = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cnf = base_path('easychurch.cnf');
        $this->backup = is_file($this->cnf) ? file_get_contents($this->cnf) : null;
        User::create(['username' => 'tstadmin', 'name' => 'Administrator', 'password' => 'Altes-Passwort', 'tier' => 'admin', 'is_local' => true]);
        config(['easychurch.admin_user' => 'tstadmin']);
    }

    protected function tearDown(): void
    {
        if ($this->backup !== null) {
            file_put_contents($this->cnf, $this->backup);
        }
        parent::tearDown();
    }

    private function cnf(string $password): void
    {
        file_put_contents($this->cnf, "[site]\nname = Test\nadmin_user = tstadmin\nadmin_password = {$password}\n");
        config(['easychurch.admin_password' => $password]);
    }

    private function dbPassword(): string
    {
        return (string) User::where('username', 'tstadmin')->value('password');
    }

    public function test_password_in_cnf_is_taken_at_next_login_and_cleared(): void
    {
        $this->cnf('Neu#Passwort1');
        $this->post('/login', ['username' => 'tstadmin', 'password' => 'Neu#Passwort1'])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertStringNotContainsString('Neu#Passwort1', file_get_contents($this->cnf));
        $this->assertMatchesRegularExpression('/^admin_password\s*=\s*$/m', file_get_contents($this->cnf));
        $this->assertTrue(Hash::check('Neu#Passwort1', $this->dbPassword()));
        $this->assertFalse(Hash::check('Altes-Passwort', $this->dbPassword()));
    }

    public function test_empty_cnf_leaves_password_alone(): void
    {
        $this->cnf('');
        $this->post('/login', ['username' => 'tstadmin', 'password' => 'Altes-Passwort'])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertTrue(Hash::check('Altes-Passwort', $this->dbPassword()));
    }

    public function test_other_usernames_do_not_trigger_the_reset(): void
    {
        $this->cnf('Neu#Passwort1');
        $this->post('/login', ['username' => 'jemand', 'password' => 'x'])->assertSessionHasErrors('username');
        $this->assertStringContainsString('Neu#Passwort1', file_get_contents($this->cnf));
        $this->assertTrue(Hash::check('Altes-Passwort', $this->dbPassword()));
    }

    public function test_ready_made_hash_in_cnf_is_accepted(): void
    {
        $hash = Hash::make('Hash-Passwort');
        $this->cnf($hash);
        $this->assertTrue(LocalAdmin::isHash($hash));
        $this->post('/login', ['username' => 'tstadmin', 'password' => 'Hash-Passwort'])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertTrue(Hash::check('Hash-Passwort', $this->dbPassword()));
        $this->assertStringNotContainsString($hash, file_get_contents($this->cnf));
    }
}
