<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\LoginGuard;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Mein Profil: Konto ansehen, Anzeigename/E-Mail ändern, Passwort ändern.
 * Passwörter gibt es nur für lokale Konten (Administrator, ADR-0006); Plattform-Konten (SSO) werden dort verwaltet.
 */
class AccountController extends Controller
{
    private function canChangePassword(object $user): bool
    {
        return TwoFactor::available($user);
    }

    public function show(Request $request): View
    {
        $user = $request->user();
        \App\Support\Avatar::recheck($user);

        $pid = DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->value('id');
        // «Mitglied werden»: nur für Konten, die noch nicht Mitglied sind (Stufe «Registriert»), mit Person und vorhandener Gruppe «Mitglieder»
        $memberGroup = $pid && ! $user->is_local && $user->tier !== 'admin' && ($user->level ?? 'visitor') === 'visitor' ? DB::table('people_groups')->whereRaw('lower(name) = ?', ['mitglieder'])->orderBy('created_at')->value('id') : null;

        return view('account.show', [
            'isStaff' => $user->tier === 'admin' || array_search($user->level ?? 'visitor', \App\Models\User::LEVELS, true) >= array_search('staff', \App\Models\User::LEVELS, true),
            'canBecomeMember' => (bool) $memberGroup,
            'membershipPending' => $memberGroup && DB::table('people_member_requests')->where(['kind' => 'group', 'target_id' => $memberGroup, 'person_id' => $pid, 'status' => 'pending'])->exists(),
            'user' => $user, 'canPassword' => $canPassword = $this->canChangePassword($user),
            'twoFactor' => $canPassword ? ['active' => TwoFactor::active($user), 'codes' => TwoFactor::remainingCodes($user)] : null,
            'personFull' => $pid ? DB::table('people_persons')->where('id', $pid)->first(['id', 'salutation', 'first_name', 'last_name', 'gender', 'status', 'household_id']) : null,
            'current' => $pid ? \App\Support\PersonChanges::current($pid) : [],
            'pendingChange' => $pid ? \App\Support\PersonChanges::pending($pid) : null,
            'person' => DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->first(['id', 'first_name', 'last_name']),
            'duties' => DB::table('rota_slots as s')->join('people_persons as p', 'p.id', '=', 's.person_id')->join('events_events as e', 'e.id', '=', 's.event_id')->where('p.user_id', $user->id)->where('e.starts_at', '>=', today())->count(),
            'contactRequests' => \App\Support\ContactRequests::forTarget($user),
        ]);
    }

    /** Anfrage nach den eigenen Kontaktangaben (E-Mail, Handy) freigeben, ablehnen oder die Freigabe zurückziehen. */
    public function contactRequest(Request $request, string $id, string $decision): RedirectResponse
    {
        abort_unless(\App\Support\ContactRequests::decide($request->user(), $id, $decision), 404);
        \App\Support\Todos::flush();

        return back()->with('status', ['approve' => 'Freigegeben.', 'reject' => 'Abgelehnt.', 'revoke' => 'Freigabe zurückgezogen.'][$decision]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $d = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:190']], ['name.required' => 'Bitte einen Namen angeben.', 'email.email' => 'Bitte eine gültige E-Mail-Adresse angeben.']);
        $before = ['name' => $user->name, 'email' => $user->email];
        $email = $d['email'] ? \Illuminate\Support\Str::lower(trim($d['email'])) : null;
        $emailChanged = $email !== ($user->email ? \Illuminate\Support\Str::lower($user->email) : null);
        // Bestätigen muss nur, wer sich selbst registriert hat; Konten vom SSO-Anbieter und der eingebaute Administrator sind vertrauenswürdig
        $needsConfirm = $emailChanged && $email && ! $user->is_local && ! $user->oidc_sub;
        $user->forceFill(['name' => trim($d['name']), 'email' => $email] + ($needsConfirm ? ['email_verified_at' => null] : []))->save();
        if ($needsConfirm) {
            \App\Http\Controllers\EmailVerificationController::sendMail($user);
            \Illuminate\Support\Facades\RateLimiter::hit('verify-min:'.$user->id, 60);

            return redirect()->route('verification.notice')->with('sent', true);
        }
        if ($diff = Audit::diff($before, ['name' => $user->name, 'email' => $user->email])) {
            Audit::log('user', (string) $user->id, 'profile_updated', $diff);
        }

        return back()->with('status', 'Profil gespeichert.');
    }

    /** Wie oft höchstens ein Sammelmail für neue private Nachrichten kommt (5 Minuten bis 3 Stunden). */
    public function notify(Request $request): RedirectResponse
    {
        $min = (int) $request->validate(['notify_minutes' => ['required', 'integer', \Illuminate\Validation\Rule::in(array_keys(\App\Support\PrivateChat::NOTIFY_MINUTES))]])['notify_minutes'];
        $request->user()->forceFill(['notify_minutes' => $min])->save();

        return back()->with('status', 'Benachrichtigung gespeichert: spätestens nach '.\App\Support\PrivateChat::NOTIFY_MINUTES[$min].'.');
    }

    /** «Mitglied werden»: schlägt die eigene Aufnahme in die Gruppe «Mitglieder» vor; das Sekretariat bestätigt unter Gruppen → Aufnahmen bestätigen. */
    public function membershipRequest(Request $request): RedirectResponse
    {
        $user = $request->user();
        $pid = DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->value('id') ?? abort(404);
        $group = DB::table('people_groups')->whereRaw('lower(name) = ?', ['mitglieder'])->orderBy('created_at')->value('id') ?? abort(404);
        abort_unless(($user->level ?? 'visitor') === 'visitor' && $user->tier !== 'admin', 403);

        return back()->with('status', \App\Support\MemberRequests::propose('group', $group, $pid, $user));
    }

    /** Eigene Personendaten ändern: wird als Antrag gespeichert und von Angestellten übernommen (wer das Recht selbst hat, übernimmt sofort). */
    public function personChange(Request $request): RedirectResponse
    {
        $user = $request->user();
        $pid = DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->value('id') ?? abort(404);
        $d = $request->validate([
            'email' => ['nullable', 'email', 'max:190'], 'mobile' => ['nullable', 'regex:/^[+0-9 ()\/.-]{6,30}$/'], 'phone' => ['nullable', 'regex:/^[+0-9 ()\/.-]{6,30}$/'],
            'street' => ['nullable', 'string', 'max:120'], 'street2' => ['nullable', 'string', 'max:120'], 'postal_code' => ['nullable', 'string', 'max:10'],
            'city' => ['nullable', 'string', 'max:80'], 'country' => ['nullable', 'string', 'size:2'],
        ], ['email.email' => 'Bitte eine gültige E-Mail-Adresse angeben.', 'mobile.regex' => 'Ungültige Telefonnummer.', 'phone.regex' => 'Ungültige Telefonnummer.', 'country.size' => 'Land: zwei Buchstaben (z. B. CH).']);
        $state = \App\Support\PersonChanges::submit($pid, $user, $d, \Illuminate\Support\Facades\Gate::allows('people.changes.approve'));

        return back()->with('status', match ($state) {
            'none' => 'Keine Änderung.',
            'applied' => 'Deine Daten sind gespeichert.',
            default => 'Danke! Deine Änderung wartet auf die Bestätigung durch das Sekretariat.',
        });
    }

    public function password(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($this->canChangePassword($user), 403);
        $d = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ], ['current_password.required' => 'Bitte das aktuelle Passwort eingeben.', 'password.confirmed' => 'Die beiden neuen Passwörter stimmen nicht überein.', 'password.min' => 'Das neue Passwort braucht mindestens 10 Zeichen.']);
        $keys = ['confirm' => (string) $user->id];
        if ($wait = LoginGuard::wait($keys)) {
            return back()->withErrors(['current_password' => LoginGuard::message($wait)]);
        }
        if (! Hash::check($d['current_password'], (string) $user->password)) {
            LoginGuard::failed($keys);

            return back()->withErrors(['current_password' => 'Das aktuelle Passwort stimmt nicht.']);
        }
        LoginGuard::clear($keys);
        $user->forceFill(['password' => Hash::make($d['password'])])->save();
        $request->session()->regenerate();
        DB::table('sessions')->where('user_id', $user->id)->where('id', '<>', $request->session()->getId())->delete();   // auf allen anderen Geräten abmelden
        Audit::log('user', (string) $user->id, 'password_changed');   // nie das Passwort selbst protokollieren

        return back()->with('status', 'Passwort geändert.');
    }
}
