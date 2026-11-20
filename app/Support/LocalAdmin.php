<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Eingebauter Administrator (wie localadmin in myChurchPortal): einziges Konto mit lokalem Passwort,
 * Name und Startpasswort aus easychurch.cnf [site]. Das Passwort wird nur gehasht gespeichert.
 */
class LocalAdmin
{
    /** @return 'created'|'reset'|'exists'|'no-password' */
    public static function ensure(bool $resetPassword = false): string
    {
        $username = (string) config('easychurch.admin_user');
        $password = config('easychurch.admin_password');
        $user = User::where('username', $username)->first();

        if ($user && ! $resetPassword) {
            return 'exists';
        }
        if (! is_string($password) || $password === '') {
            return 'no-password';
        }
        if ($user) {
            $user->forceFill(['password' => Hash::make($password), 'tier' => 'admin', 'is_local' => true])->save();
            Audit::log('user', (string) $user->id, 'password_reset', null, null);

            return 'reset';
        }
        $user = User::create([
            'username' => $username,
            'name' => 'Administrator',
            'password' => $password, // Cast „hashed“
            'tier' => 'admin',
            'is_local' => true,
        ]);
        Audit::log('user', (string) $user->id, 'created', ['username' => $username, 'tier' => 'admin'], null);

        return 'created';
    }
}
