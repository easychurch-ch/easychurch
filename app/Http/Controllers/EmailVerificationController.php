<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** E-Mail-Adresse bestätigen: Erst danach dürfen registrierte Benutzer die Seiten benutzen. */
class EmailVerificationController extends Controller
{
    public function notice(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->is_local || $user->email_verified_at) {
            return redirect()->route('home');
        }

        return view('auth.verify-email', ['user' => $user, 'sent' => session('sent')]);
    }

    /** Bestätigungsmail senden (höchstens eine pro Minute, vier pro Stunde). */
    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();
        if ($user->email_verified_at || ! $user->email) {
            return redirect()->route('verification.notice');
        }
        $min = 'verify-min:'.$user->id;
        $hour = 'verify-hour:'.$user->id;
        if (RateLimiter::tooManyAttempts($min, 1) || RateLimiter::tooManyAttempts($hour, 4)) {
            return back()->withErrors(['email' => 'Bitte warte kurz, bevor du das E-Mail nochmals anforderst.']);
        }
        RateLimiter::hit($min, 60);
        RateLimiter::hit($hour, 3600);
        self::sendMail($user);

        return redirect()->route('verification.notice')->with('sent', true);
    }

    /** Falsche Adresse korrigieren: setzt die Bestätigung zurück und schickt das E-Mail an die neue Adresse. */
    public function change(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->email_verified_at || $user->is_local, 422);
        $email = Str::lower(trim($request->validate(['email' => ['required', 'email:rfc', 'max:190']], ['email.*' => 'Bitte eine gültige E-Mail-Adresse angeben.'])['email']));
        $user->forceFill(['email' => $email])->save();
        Audit::log('user', (string) $user->id, 'updated', ['email' => ['from' => '***', 'to' => '***']]);
        RateLimiter::clear('verify-min:'.$user->id);
        RateLimiter::hit('verify-hour:'.$user->id, 3600);
        self::sendMail($user);

        return redirect()->route('verification.notice')->with('sent', true);
    }

    /** Bestätigungslink aus dem E-Mail (signiert, 3 Tage gültig). Gilt nur, solange die Adresse noch dieselbe ist. */
    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::find($id);
        if (! $user || ! $user->email || ! hash_equals(sha1(Str::lower($user->email)), $hash)) {
            return redirect()->route('login')->withErrors(['username' => 'Dieser Bestätigungslink ist nicht mehr gültig. Bitte melde dich an und fordere ein neues E-Mail an.']);
        }
        if (! $user->email_verified_at) {
            $user->forceFill(['email_verified_at' => now()])->save();
            Audit::log('user', (string) $user->id, 'email_verified');
        }

        return redirect()->route('home')->with('status', 'Danke, deine E-Mail-Adresse ist bestätigt.');
    }

    /** Bestätigungsmail an das Konto schicken (auch nach dem ersten SSO-Login). */
    public static function sendMail(User $user): void
    {
        if (! $user->email) {
            return;
        }
        $site = site_name();
        $url = URL::temporarySignedRoute('verification.verify', now()->addDays(3), ['id' => $user->id, 'hash' => sha1(Str::lower($user->email))]);
        try {
            Mail::raw("Hallo {$user->name}\n\nBitte bestätige deine E-Mail-Adresse für {$site}:\n\n{$url}\n\nDer Link ist 3 Tage gültig. Danach siehst du den öffentlichen Kalender und die Raumreservierung. Weitere Bereiche schaltet das Sekretariat frei.\n\nWenn du dich nicht bei {$site} angemeldet hast, kannst du diese Nachricht ignorieren.",
                function ($m) use ($user, $site) {
                    \App\Support\MailTestMode::registration($m);
                    $m->to($user->email)->subject("Bitte bestätige deine E-Mail-Adresse für {$site}");
                });
            Audit::log('user', (string) $user->id, 'verification_sent');
        } catch (\Throwable $e) {
            Audit::log('user', (string) $user->id, 'verification_failed', ['error' => ['from' => null, 'to' => mb_substr($e->getMessage(), 0, 120)]]);
        }
    }
}
