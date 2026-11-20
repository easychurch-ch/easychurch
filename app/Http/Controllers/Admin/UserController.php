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
        ]);
    }

    /** Freischalten (community → staff) oder Zurückstufen. Admins werden nicht hier verwaltet. */
    public function tier(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        $user = User::findOrFail($id);
        $data = $request->validate(['tier' => ['required', Rule::in(['community', 'staff'])]]);
        abort_if($user->tier === 'admin' || $user->is_local, 422, 'Administratoren werden über die Plattform-Admin-Gruppe verwaltet.');
        if ($user->tier !== $data['tier']) {
            $before = $user->tier;
            $user->forceFill(['tier' => $data['tier']])->save();
            Audit::log('user', (string) $user->id, $data['tier'] === 'staff' ? 'approved' : 'demoted', ['tier' => ['from' => $before, 'to' => $data['tier']]]);
        }

        return back()->with('status', 'Gespeichert.');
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
