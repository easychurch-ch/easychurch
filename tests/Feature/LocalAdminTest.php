<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\LocalAdmin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Passwort des eingebauten Administrators: steht eines in der .env (EASYCHURCH_ADMIN_PASSWORD), wird es beim nächsten Login
 * übernommen und dort geleert. Ältere Installationen: dasselbe mit easychurch.cnf ([site] admin_password).
 */
class LocalAdminTest extends TestCase
{
    use DatabaseTransactions;

    private string $cnf;

    private ?string $backup = null;

    private string $env;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cnf = base_path('easychurch.cnf');
        $this->backup = is_file($this->cnf) ? file_get_contents($this->cnf) : null;
        // Nie die echte .env anfassen: eine Wegwerf-Datei dient als .env
        $this->env = tempnam(sys_get_temp_dir(), 'ecenv');
        file_put_contents($this->env, "APP_KEY=base64:abc\nEASYCHURCH_ADMIN_PASSWORD=\nAPP_URL=http://x\n");
        config(['easychurch.env_file' => $this->env]);
        User::create(['username' => 'tstadmin', 'name' => 'Administrator', 'password' => 'Altes-Passwort', 'tier' => 'admin', 'is_local' => true]);
        config(['easychurch.admin_user' => 'tstadmin']);
    }

    protected function tearDown(): void
    {
        @unlink($this->env);
        if ($this->backup !== null) {
            file_put_contents($this->cnf, $this->backup);
        }
        parent::tearDown();
    }

    /** Passwort in die (Wegwerf-)`.env` schreiben, so wie es ein Benutzer täte. */
    private function envPassword(string $value): void
    {
        file_put_contents($this->env, "APP_KEY=base64:abc\nEASYCHURCH_ADMIN_PASSWORD={$value}\nAPP_URL=http://x\n");
        config(['easychurch.admin_password' => trim($value, "'\"")]);
    }

    /** Altes Format: Passwort in easychurch.cnf; die .env enthält dann keinen Eintrag. */
    private function cnf(string $password): void
    {
        file_put_contents($this->env, "APP_KEY=base64:abc\n");
        file_put_contents($this->cnf, "[site]\nname = Test\nadmin_user = tstadmin\nadmin_password = {$password}\n");
        config(['easychurch.admin_password' => $password]);
    }

    private function dbPassword(): string
    {
        return (string) User::where('username', 'tstadmin')->value('password');
    }

    public function test_password_in_env_is_taken_at_next_login_and_cleared(): void
    {
        $this->envPassword('Neu#Passwort1');
        $this->post('/login', ['username' => 'tstadmin', 'password' => 'Neu#Passwort1'])->assertRedirect();
        $this->assertAuthenticated();
        $text = file_get_contents($this->env);
        $this->assertStringNotContainsString('Neu#Passwort1', $text);
        $this->assertMatchesRegularExpression('/^EASYCHURCH_ADMIN_PASSWORD=$/m', $text);
        $this->assertStringContainsString('APP_KEY=base64:abc', $text, 'andere Zeilen bleiben');
        $this->assertStringContainsString('APP_URL=http://x', $text);
        $this->assertTrue(Hash::check('Neu#Passwort1', $this->dbPassword()));
        $this->assertFalse(Hash::check('Altes-Passwort', $this->dbPassword()));
    }

    public function test_quoted_password_with_special_characters_in_env(): void
    {
        $this->envPassword("'Pa\$\$w0rd #1 mit Leerzeichen'");
        $this->post('/login', ['username' => 'tstadmin', 'password' => 'Pa$$w0rd #1 mit Leerzeichen'])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertMatchesRegularExpression('/^EASYCHURCH_ADMIN_PASSWORD=$/m', file_get_contents($this->env));
        $this->assertTrue(Hash::check('Pa$$w0rd #1 mit Leerzeichen', $this->dbPassword()));
    }

    public function test_ready_made_hash_in_env_is_accepted_and_cleared(): void
    {
        $hash = Hash::make('Hash-Passwort');
        $this->envPassword("'{$hash}'");
        $this->assertTrue(LocalAdmin::isHash($hash));
        $this->post('/login', ['username' => 'tstadmin', 'password' => 'Hash-Passwort'])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertTrue(Hash::check('Hash-Passwort', $this->dbPassword()));
        $this->assertStringNotContainsString($hash, file_get_contents($this->env));
    }

    public function test_empty_env_value_leaves_password_alone(): void
    {
        $this->envPassword('');
        $this->post('/login', ['username' => 'tstadmin', 'password' => 'Altes-Passwort'])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertTrue(Hash::check('Altes-Passwort', $this->dbPassword()));
    }

    public function test_other_usernames_do_not_trigger_the_reset(): void
    {
        $this->envPassword('Neu#Passwort1');
        $this->post('/login', ['username' => 'jemand', 'password' => 'x'])->assertSessionHasErrors('username');
        $this->assertStringContainsString('Neu#Passwort1', file_get_contents($this->env));
        $this->assertTrue(Hash::check('Altes-Passwort', $this->dbPassword()));
    }

    public function test_legacy_cnf_password_is_still_taken_and_cleared(): void
    {
        $this->cnf('Neu#Passwort1');
        $this->post('/login', ['username' => 'tstadmin', 'password' => 'Neu#Passwort1'])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertStringNotContainsString('Neu#Passwort1', file_get_contents($this->cnf));
        $this->assertMatchesRegularExpression('/^admin_password\s*=\s*$/m', file_get_contents($this->cnf));
        $this->assertTrue(Hash::check('Neu#Passwort1', $this->dbPassword()));
    }

    public function test_legacy_cnf_hash_is_accepted(): void
    {
        $hash = Hash::make('Hash-Passwort');
        $this->cnf($hash);
        $this->post('/login', ['username' => 'tstadmin', 'password' => 'Hash-Passwort'])->assertRedirect();
        $this->assertAuthenticated();
        $this->assertTrue(Hash::check('Hash-Passwort', $this->dbPassword()));
        $this->assertStringNotContainsString($hash, file_get_contents($this->cnf));
    }
}
