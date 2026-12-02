<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Identität annehmen (Support wie in kOOL): Ein Administrator meldet sich als ein anderer Benutzer an und hat dann genau dessen Rechte.
 * Die ID des Administrators steht in der Session; jedes Protokoll-Ereignis trägt sie als impersonator_id (Audit::log), Änderungen
 * fragt die Oberfläche vorher nach. Nicht möglich: andere Administratoren, der eingebaute Administrator, gesperrte Konten, sich selbst.
 */
class Impersonation
{
    public const KEY = 'impersonated_by';

    public static function active(): bool
    {
        return session()->has(self::KEY) && auth()->check();
    }

    public static function impersonatorId(): ?int
    {
        return self::active() ? (int) session(self::KEY) : null;
    }

    public static function impersonator(): ?User
    {
        return ($id = self::impersonatorId()) ? User::find($id) : null;
    }

    /** Grund, warum der Administrator diese Identität nicht annehmen kann (null = möglich). */
    public static function blockedReason(User $admin, User $target): ?string
    {
        return match (true) {
            $admin->tier !== 'admin' => 'Nur Administratoren können eine Identität annehmen.',
            self::active() => 'Du hast bereits eine Identität angenommen.',
            $admin->id === $target->id => 'Das bist du selbst.',
            $target->tier === 'admin' || $target->is_local => 'Die Identität eines Administrators kann nicht angenommen werden.',
            $target->locked_at !== null => 'Das Konto ist gesperrt.',
            default => null,
        };
    }

    public static function start(Request $request, User $admin, User $target): void
    {
        Audit::log('user', (string) $target->id, 'impersonation_started', ['as' => ['from' => $admin->username, 'to' => $target->username]], $admin->id);
        Log::info('Identität angenommen', ['admin' => $admin->username, 'user' => $target->username]);
        Auth::login($target);
        $request->session()->regenerate();
        $request->session()->put(self::KEY, $admin->id);
        Permissions::flush();
    }

    /** Zurück zum eigenen Konto. @return ?User der Administrator */
    public static function stop(Request $request): ?User
    {
        $admin = self::impersonator();
        $target = $request->user();
        $request->session()->forget(self::KEY);
        if (! $admin || $admin->locked_at || $admin->tier !== 'admin') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return null;
        }
        Auth::login($admin);
        $request->session()->regenerate();
        Permissions::flush();
        Audit::log('user', (string) $target?->id, 'impersonation_stopped', ['as' => ['from' => $target?->username, 'to' => $admin->username]], $admin->id);
        Log::info('Identität zurückgegeben', ['admin' => $admin->username, 'user' => $target?->username]);

        return $admin;
    }
}
