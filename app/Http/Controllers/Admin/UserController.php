<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminLists;
use App\Support\Audit;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Administration → Benutzer: Liste, Detail, Freischalten/Zurückstufen, Sperren, Rollen zuweisen.
 * Stufe kommt eigentlich aus den Plattform-Gruppen; ohne Plattform mit Gruppenverwaltung führt die App sie selbst.
 */
class UserController extends Controller
{
    private function list(Request $request): ListQuery
    {
        $def = AdminLists::users();

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    public function index(Request $request): View
    {
        Gate::authorize('admin.users');
        $list = $this->list($request);

        return view('admin.users.index', ['list' => $list, 'result' => $list->page()]);
    }

    /** Neuen Benutzer mit Passwort anlegen (solange es kein SSO gibt). Administratoren nur über die Plattform-Gruppe. */
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('admin.users');
        $min = (int) (\App\Http\Controllers\Admin\AuthSettingsController::get('password_min') ?: 10);
        $d = $request->validate([
            'username' => ['required', 'regex:/^[A-Za-z0-9._-]{2,32}$/', 'unique:users,username'], 'name' => ['required', 'string', 'max:190'],
            'email' => ['nullable', 'email', 'max:190'], 'password' => ['required', 'string', 'min:'.max($min, 8), 'max:200'], 'tier' => ['required', 'in:community,staff'],
        ], ['username.regex' => 'Benutzername: 2–32 Zeichen, Buchstaben, Ziffern, Punkt, Bindestrich, Unterstrich.', 'username.unique' => 'Dieser Benutzername ist schon vergeben.']);
        $u = User::create(['username' => $d['username'], 'name' => trim($d['name']), 'email' => $d['email'] ?? null, 'password' => $d['password'], 'tier' => $d['tier']]);
        // Von der Administration angelegt: E-Mail gilt als bestätigt; Stufe passend zur grossen Stufe, danach kommt sie aus der Person
        $u->forceFill(['email_verified_at' => now(), 'level' => $d['tier'] === 'staff' ? 'staff' : 'member'])->save();
        Audit::log('user', (string) $u->id, 'created', ['username' => ['from' => null, 'to' => $u->username], 'tier' => ['from' => null, 'to' => $d['tier']]]);

        return redirect()->route('admin.users.show', $u->id)->with('status', 'Benutzer angelegt.');
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('admin.users');

        return $this->list($request)->export((string) $request->query('format', 'xlsx'), 'benutzer');
    }

    public function show(string $id): View
    {
        Gate::authorize('admin.users');
        $user = User::findOrFail($id);

        return view('admin.users.show', [
            'user' => $user,
            'roles' => DB::table('core_roles')->orderBy('name')->get(),
            'assigned' => DB::table('core_user_roles')->where('user_id', $user->id)->pluck('role_id')->all(),
            'person' => DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->first(['id', 'first_name', 'last_name']),
            'canRoles' => Gate::allows('admin.roles'),
            'deleteBlock' => self::deleteBlock(request()->user(), $user),
            'ssoName' => \App\Support\Oidc::displayName(),
            'held' => \App\Support\AccessLevel::held($user->id),
            'roleGroups' => DB::table('people_group_members as m')->join('people_groups as g', 'g.id', '=', 'm.group_id')->join('people_persons as p', 'p.id', '=', 'm.person_id')
                ->where('p.user_id', $user->id)->where('g.is_active', true)->where('g.is_role', true)->orderBy('g.name')->pluck('g.name'),
            'personFull' => self::personData($user),
            'linkHint' => self::linkHint($user),
        ]);
    }

    /**
     * Warum ist das Konto (noch) nicht mit einer Person verknüpft? Grund, die eindeutig passende Person (falls es sie gibt) und die freien Kandidaten.
     *
     * @return array{reason: string, person: ?string, candidates: list<array{id: string, name: string}>}|null null = verknüpft
     */
    private static function linkHint(User $user): ?array
    {
        if (DB::table('people_persons')->where('user_id', $user->id)->exists() || $user->is_local) {
            return null;
        }
        $email = \App\Support\PersonMatch::email($user);
        if ($email === '') {
            return ['reason' => 'Das Konto hat keine E-Mail-Adresse (der SSO-Anbieter hat keine gemeldet). Ohne E-Mail kann nichts automatisch verknüpft werden.', 'person' => null, 'candidates' => []];
        }
        $all = \App\Support\PersonMatch::byEmail($email);
        $free = \App\Support\PersonMatch::candidates($user);
        $cand = $free->map(fn ($p) => ['id' => $p->id, 'name' => trim("{$p->first_name} {$p->last_name}")])->all();
        if ($all->isEmpty()) {
            return ['reason' => "Keine Person mit der E-Mail-Adresse «{$email}» gefunden. Die Adresse im Konto muss genau der bei der Person gespeicherten entsprechen.", 'person' => null, 'candidates' => []];
        }
        if ($free->isEmpty()) {
            return ['reason' => 'Alle Personen mit dieser E-Mail-Adresse sind schon mit einem Konto verknüpft.', 'person' => null, 'candidates' => []];
        }
        $person = \App\Support\PersonMatch::resolve($user);
        if ($person) {
            $name = collect($cand)->firstWhere('id', $person)['name'];
            $why = \App\Http\Controllers\Admin\AuthSettingsController::emailConfirmation()
                ? 'Die automatische Verknüpfung ist aus, weil unter Anmeldung &amp; SSO «E-Mail-Adresse bestätigen lassen» eingeschaltet ist.'
                : 'Die Person passt zur E-Mail (und zum Namen), wurde aber noch nicht verknüpft, z. B. weil das Konto vor der Einstellung angelegt wurde.';

            return ['reason' => "Passende Person: {$name}. ".$why, 'person' => $person, 'candidates' => $cand];
        }

        return ['reason' => "Die E-Mail-Adresse «{$email}» steht bei ".$free->count().' Personen (z. B. gemeinsame Adresse in einer Familie), und der Name des Kontos entscheidet nicht eindeutig. Deshalb wird nichts automatisch verknüpft. Bitte die Person wählen:', 'person' => null, 'candidates' => $cand];
    }

    /** Konto mit einer Person verknüpfen: der eindeutig passenden oder einer gewählten aus den freien Kandidaten (Verwaltung). */
    public function linkPerson(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        $user = User::findOrFail($id);
        $hint = self::linkHint($user);
        abort_unless($hint && $hint['candidates'], 422, 'Keine passende Person.');
        $chosen = $request->input('person_id') ?: $hint['person'];
        abort_unless($chosen && in_array($chosen, array_column($hint['candidates'], 'id'), true), 422, 'Bitte eine der passenden Personen wählen.');
        DB::table('people_persons')->where('id', $chosen)->update(['user_id' => $user->id, 'updated_at' => now()]);
        \App\Support\AccessLevel::apply($user);
        \App\Support\LevelRules::sync($chosen);
        Audit::log('user', (string) $user->id, 'person_linked', ['person' => ['from' => null, 'to' => $chosen], 'via' => ['from' => null, 'to' => 'admin']]);

        return back()->with('status', 'Konto mit der Person verknüpft.');
    }

    /** Personendaten zum Konto (nur lesen, ohne sensible Felder). */
    private static function personData(User $user): ?object
    {
        $p = DB::table('people_persons')->where('user_id', $user->id)->first(['id', 'salutation', 'first_name', 'last_name', 'gender', 'status', 'company', 'department', 'mailing_preference', 'household_id', 'deleted_at']);
        if (! $p) {
            return null;
        }
        $p->contacts = DB::table('people_contacts')->where('person_id', $p->id)->where('sensitivity', '<>', 'sensitive')->orderByDesc('preferred')->orderBy('type')->get(['type', 'value']);
        $p->groups = DB::table('people_group_members as m')->join('people_groups as g', 'g.id', '=', 'm.group_id')->where('m.person_id', $p->id)->orderBy('g.name')->pluck('g.name');

        return $p;
    }

    /**
     * Darf der Benutzer gelöscht werden? null = ja, sonst der Grund.
     * Administratoren dürfen jedes Konto löschen (ausser den eingebauten Administrator und das eigene). Alle anderen mit dem Recht «Benutzer verwalten» nur Konten
     * unterhalb der Stufe Administration, und nur wenn die verknüpfte Person gelöscht oder inaktiv (Status «Ehemalig», anonymisiert) ist. Konten ohne Person sind frei.
     */
    public static function deleteBlock(User $actor, User $target): ?string
    {
        if ($target->is_local) {
            return 'Der eingebaute Administrator kann nicht gelöscht werden.';
        }
        if ($target->id === $actor->id) {
            return 'Das eigene Konto kann nicht gelöscht werden.';
        }
        if ($actor->tier === 'admin') {
            return null;
        }
        if ($target->tier === 'admin') {
            return 'Konten der Stufe Administration löschen nur Administratoren.';
        }
        $p = DB::table('people_persons')->where('user_id', $target->id)->first(['deleted_at', 'status']);
        if ($p && ! $p->deleted_at && ! in_array($p->status, ['former', 'anonymized'], true)) {
            return 'Die verknüpfte Person ist noch aktiv. Zuerst die Person löschen oder auf «Ehemalig» setzen.';
        }

        return null;
    }

    /** Konto löschen. Die Person bleibt erhalten (nur die Verknüpfung wird gelöst); das Konto in der Synology löschst du dort. */
    public function destroy(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        $user = User::findOrFail($id);
        $reason = self::deleteBlock($request->user(), $user);
        abort_if($reason !== null, 403, $reason);
        $name = $user->username;
        DB::transaction(function () use ($user) {
            DB::table('people_persons')->where('user_id', $user->id)->update(['user_id' => null]);
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('core_user_roles')->where('user_id', $user->id)->delete();
            $user->delete();
        });
        Audit::log('user', (string) $id, 'deleted', ['username' => ['from' => $name, 'to' => null]]);

        return redirect()->route('admin.users')->with('status', "Konto «{$name}» gelöscht. Die Person bleibt bestehen; das Konto in der Synology musst du dort separat löschen, sonst entsteht es beim nächsten SSO-Login neu.");
    }

    /** E-Mail-Abweichung zwischen Konto und SSO-Anbieter lösen: Adresse des Anbieters übernehmen (muss neu bestätigt werden) oder die des Kontos behalten. */
    public function email(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        $user = User::findOrFail($id);
        $choice = $request->validate(['choice' => ['required', Rule::in(['adopt', 'keep'])]])['choice'];
        abort_unless($user->sso_email && mb_strtolower($user->sso_email) !== mb_strtolower((string) $user->email), 422, 'Es gibt keine Abweichung.');
        if ($choice === 'adopt') {
            $before = $user->email;
            $user->forceFill(['email' => $user->sso_email, 'email_verified_at' => $user->email_verified_at ?? now()])->save();   // Adresse des Anbieters ist vertrauenswürdig
            Audit::log('user', (string) $user->id, 'email_resolved', ['email' => ['from' => '***', 'to' => '***'], 'choice' => ['from' => null, 'to' => 'adopt']]);

            return back()->with('status', 'Adresse vom Anbieter übernommen.');
        }
        $user->forceFill(['sso_email' => $user->email])->save();   // Abweichung bewusst akzeptiert
        Audit::log('user', (string) $user->id, 'email_resolved', ['choice' => ['from' => null, 'to' => 'keep']]);

        return back()->with('status', 'Adresse des Kontos bleibt. Die Abweichung ist erledigt.');
    }

    public function lock(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        $user = User::findOrFail($id);
        $lock = $request->boolean('locked');
        abort_if($user->id === $request->user()->id, 422, 'Eigenes Konto kann nicht gesperrt werden.');
        abort_if($user->is_local, 422, 'Der eingebaute Administrator kann nicht gesperrt werden.');
        $user->forceFill(['locked_at' => $lock ? now() : null])->save();
        if ($lock) {
            DB::table('sessions')->where('user_id', $user->id)->delete(); // sofort abmelden
        }
        Audit::log('user', (string) $user->id, $lock ? 'locked' : 'unlocked');

        return back()->with('status', $lock ? 'Gesperrt.' : 'Entsperrt.');
    }

    /** Rollen des Benutzers festlegen (Recht admin.roles). */
    public function roles(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.roles');
        $user = User::findOrFail($id);
        $wanted = array_values(array_intersect((array) $request->input('roles', []), DB::table('core_roles')->pluck('id')->all()));
        $current = DB::table('core_user_roles')->where('user_id', $user->id)->pluck('role_id')->all();
        DB::transaction(function () use ($user, $wanted, $current) {
            foreach (array_diff($wanted, $current) as $r) {
                DB::table('core_user_roles')->insert(['user_id' => $user->id, 'role_id' => $r]);
                Audit::log('user', (string) $user->id, 'role_assigned', ['role' => ['from' => null, 'to' => DB::table('core_roles')->where('id', $r)->value('name')]]);
            }
            foreach (array_diff($current, $wanted) as $r) {
                DB::table('core_user_roles')->where(['user_id' => $user->id, 'role_id' => $r])->delete();
                Audit::log('user', (string) $user->id, 'role_removed', ['role' => ['from' => DB::table('core_roles')->where('id', $r)->value('name'), 'to' => null]]);
            }
        });
        Permissions::flush();

        return back()->with('status', 'Rollen gespeichert.');
    }
}
