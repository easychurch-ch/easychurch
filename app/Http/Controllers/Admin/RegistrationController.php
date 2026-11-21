<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Registrierung: öffentliches Formular (wenn eingeschaltet unter Anmeldung & SSO) und Verwaltung
 * (Freischalten legt ein Konto mit vorläufigem Passwort an, das nur einmal angezeigt wird).
 */
class RegistrationController extends Controller
{
    public function form(): View
    {
        return view('register', ['open' => Settings::get('auth', 'registration_open', false), 'sent' => session('sent')]);
    }

    public function submit(Request $request): RedirectResponse
    {
        abort_unless(Settings::get('auth', 'registration_open', false), 404);
        if ($request->filled('website')) { // Honeypot
            return redirect()->route('register');
        }
        $d = $request->validate(['first_name' => ['required', 'string', 'max:120'], 'last_name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:190'],
            'username' => ['nullable', 'regex:/^[A-Za-z0-9._-]{2,32}$/'], 'message' => ['nullable', 'string', 'max:2000']],
            ['first_name.required' => 'Bitte Vorname, Nachname und eine gültige E-Mail angeben.', 'last_name.required' => 'Bitte Vorname, Nachname und eine gültige E-Mail angeben.', 'email.*' => 'Bitte Vorname, Nachname und eine gültige E-Mail angeben.',
                'username.regex' => 'Benutzername: 2–32 Zeichen, Buchstaben, Ziffern, Punkt, Bindestrich, Unterstrich.']);
        $id = (string) Str::uuid7();
        DB::table('core_registrations')->insert(['id' => $id, 'first_name' => trim($d['first_name']), 'last_name' => trim($d['last_name']), 'email' => $d['email'], 'username' => $d['username'] ?? null,
            'message' => $d['message'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('core_registration', $id, 'created', ['email' => ['from' => null, 'to' => $d['email']]]);

        return redirect()->route('register')->with('sent', true);
    }

    public function index(): View
    {
        Gate::authorize('admin.users');

        return view('admin.registrations', [
            'pending' => DB::table('core_registrations')->where('status', 'pending')->orderBy('created_at')->get(),
            'done' => DB::table('core_registrations as r')->leftJoin('users as u', 'u.id', '=', 'r.decided_by')->where('r.status', '<>', 'pending')->orderByDesc('r.decided_at')->limit(50)->get(['r.*', 'u.username as decided_name']),
            'open' => (bool) Settings::get('auth', 'registration_open', false),
        ]);
    }

    public function approve(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        $r = DB::table('core_registrations')->where(['id' => $id, 'status' => 'pending'])->first() ?? abort(404);
        $tier = $request->validate(['tier' => ['required', 'in:community,staff']])['tier'];
        $base = preg_replace('/[^a-z0-9._-]/', '', strtolower($r->username ?: "{$r->first_name}.{$r->last_name}")) ?: 'benutzer';
        $name = $base;
        for ($i = 2; User::where('username', $name)->exists(); $i++) {
            $name = $base.$i;
        }
        $pw = Str::password(12, symbols: false);
        $user = User::create(['username' => $name, 'name' => trim("{$r->first_name} {$r->last_name}"), 'email' => $r->email, 'password' => $pw, 'tier' => $tier]);
        $user->forceFill(['email_verified_at' => now(), 'level' => $tier === 'staff' ? 'staff' : 'member'])->save();   // vom Sekretariat geprüft
        DB::table('core_registrations')->where('id', $id)->update(['status' => 'approved', 'user_id' => $user->id, 'decided_by' => $request->user()->id, 'decided_at' => now(), 'updated_at' => now()]);
        Audit::log('core_registration', $id, 'approved', ['username' => ['from' => null, 'to' => $name], 'tier' => ['from' => null, 'to' => $tier]]);

        // Das Passwort wird nur jetzt angezeigt (Flash), nie gespeichert oder protokolliert.
        return back()->with('status', "Zugang erstellt: Benutzer «{$name}», vorläufiges Passwort «{$pw}». Bitte der Person mitteilen (wird nur jetzt angezeigt).");
    }

    public function reject(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        DB::table('core_registrations')->where(['id' => $id, 'status' => 'pending'])->update(['status' => 'rejected', 'decided_by' => $request->user()->id, 'decided_at' => now(), 'updated_at' => now()]);
        Audit::log('core_registration', $id, 'discarded', ['status' => ['from' => 'pending', 'to' => 'rejected']]);

        return back()->with('status', 'Registrierung abgelehnt.');
    }
}
