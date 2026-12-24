<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminLists;
use App\Support\Audit;
use App\Support\Invitation;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use App\Support\MailSettings;
use App\Support\MailTestMode;
use App\Support\Permissions;
use App\Support\RightsGuard;
use App\Support\SynologyPersonMatch;
use App\Support\SynologyUsers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Administration → Benutzer: Liste, Detail, Sperren, Spezialrollen zuweisen, Administratorrolle vergeben.
 * Die Freischaltstufen kommen aus Person, Regeln und Gruppen und sind nie von Hand setzbar; nur «Administration» kann ein Administrator vergeben.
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

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize('admin.users');

        return $this->list($request)->export((string) $request->query('format', 'xlsx'), 'benutzer');
    }

    private function synologyList(Request $request): ListQuery
    {
        Gate::authorize('admin.users');
        abort_unless(SynologyUsers::available(), 404);
        SynologyPersonMatch::refresh();
        $def = AdminLists::synologyUsers();

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    /** Tab «Synology-Benutzer»: nur wenn das SSO über eine Synology läuft. */
    public function synology(Request $request): View
    {
        $list = $this->synologyList($request);

        return view('admin.users.synology', ['list' => $list, 'result' => $list->page(), 'configured' => SynologyUsers::configured(), 'state' => SynologyUsers::state()]);
    }

    public function synologyExport(Request $request): StreamedResponse
    {
        return $this->synologyList($request)->export((string) $request->query('format', 'xlsx'), 'synology-benutzer');
    }

    /** Benutzer und letzte Logins jetzt von der Synology einlesen (sonst täglich). */
    public function synologySync(): RedirectResponse
    {
        Gate::authorize('admin.users');
        abort_unless(SynologyUsers::configured(), 404);
        set_time_limit(180);
        $s = SynologyUsers::sync();

        return $s['error'] ? back() : back()->with('status', 'Synology-Benutzer eingelesen.');
    }

    /** Gewählte Zeilen der Mehrfachauswahl (Synology-Benutzer). */
    private function selectedSynology(Request $request): \Illuminate\Support\Collection
    {
        abort_unless(SynologyUsers::available(), 404);
        $ids = $request->validate(['ids' => ['required', 'array', 'max:250'], 'ids.*' => ['integer']], ['ids.required' => 'Bitte zuerst Benutzer auswählen.', 'ids.max' => 'Höchstens 250 auf einmal.'])['ids'];
        SynologyPersonMatch::refresh();

        return DB::table('core_synology_users')->whereIn('id', $ids)->orderBy('username')->get();
    }

    /** Gewählte Synology-Benutzer einladen, sich in easychurch anzumelden. */
    public function synologyInvite(Request $request): RedirectResponse
    {
        Gate::authorize('admin.users');
        $rows = $this->selectedSynology($request);
        if (! MailSettings::configured()) {
            return back()->withErrors(['invite' => 'Es ist noch kein E-Mail-Versand eingerichtet (Verwaltung → Einstellungen → E-Mail-Versand). Es wurde nichts verschickt.']);
        }
        set_time_limit(600);
        $sent = 0;
        $skipped = [];
        foreach ($rows as $row) {
            [$ok, $reason] = Invitation::sendSynology($row);
            $ok ? $sent++ : $skipped[$row->username] = $reason;
        }
        $note = $sent && MailTestMode::active() ? ' Testmodus: Die E-Mails gingen an '.MailTestMode::address().'.' : '';

        return $this->bulkResult($sent, 'Einladung verschickt', 'Einladungen verschickt', $skipped, $note);
    }

    /** Rückfrage vor dem Löschen auf der Synology: zeigt, wer gelöscht wird und wer geschützt ist. */
    public function synologyDelete(Request $request): View|RedirectResponse
    {
        abort_unless($request->user()->tier === 'admin', 403);
        $rows = $this->selectedSynology($request);
        try {
            $blocks = SynologyUsers::deleteBlocks($rows->pluck('username')->all(), $request->user());
        } catch (\RuntimeException $e) {
            return redirect()->route('admin.users.synology')->withErrors(['delete' => $e->getMessage()]);
        }
        $persons = DB::table('people_persons')->whereIn('id', $rows->pluck('person_id')->filter())->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $logins = DB::table('users')->whereNotNull('oidc_sub')->whereIn('username', $rows->pluck('username'))->pluck('last_login_at', DB::raw('lower(username)'));
        $rows->each(fn ($r) => $r->last = max($r->last_login_at, $logins[mb_strtolower($r->username)] ?? null) ?? $r->home_active_at);

        return view('admin.users.synology-delete', ['rows' => $rows->reject(fn ($r) => isset($blocks[$r->username])), 'blocks' => $blocks, 'persons' => $persons]);
    }

    /** Auf der Synology löschen, nach der Rückfrage. Nur Administratoren. */
    public function synologyDestroy(Request $request): RedirectResponse
    {
        abort_unless($request->user()->tier === 'admin', 403);
        if (! $request->boolean('confirm')) {
            return redirect()->route('admin.users.synology')->withErrors(['delete' => 'Das Löschen wurde nicht bestätigt. Es wurde nichts gelöscht.']);
        }
        $rows = $this->selectedSynology($request);
        set_time_limit(600);
        try {
            $r = SynologyUsers::delete($rows->pluck('username')->all(), $request->user());
        } catch (\RuntimeException $e) {
            return redirect()->route('admin.users.synology')->withErrors(['delete' => $e->getMessage()]);
        }

        return $this->bulkResult(count($r['deleted']), 'Benutzer auf der Synology gelöscht', 'Benutzer auf der Synology gelöscht', $r['failed'], '', redirect()->route('admin.users.synology'));
    }

    /** Meldung nach einer Aktion auf mehrere Zeilen. @param array<string, string> $skipped Name => Grund */
    private function bulkResult(int $done, string $one, string $many, array $skipped, string $note = '', ?RedirectResponse $to = null): RedirectResponse
    {
        $to ??= back();
        if ($done) {
            $to->with('status', "{$done} ".($done === 1 ? $one : $many).'.'.$note);
        }

        return $skipped ? $to->withErrors(['bulk' => 'Übersprungen: '.collect($skipped)->map(fn ($reason, $name) => "{$name} (".rtrim($reason, '.').')')->implode(', ').'.']) : $to;
    }

    /** Mehrere easychurch-Konten sperren, entsperren oder austragen; es gelten dieselben Regeln wie beim einzelnen Konto. */
    public function bulk(Request $request): RedirectResponse
    {
        Gate::authorize('admin.users');
        $d = $request->validate(['action' => ['required', Rule::in(['lock', 'unlock', 'destroy'])], 'ids' => ['required', 'array', 'max:250'], 'ids.*' => ['integer']], ['ids.required' => 'Bitte zuerst Benutzer auswählen.', 'ids.max' => 'Höchstens 250 auf einmal.']);
        $done = 0;
        $skipped = [];
        foreach (User::whereIn('id', $d['ids'])->orderBy('name')->get() as $user) {
            $reason = $d['action'] === 'destroy' ? self::deleteBlock($request->user(), $user) : self::lockBlock($request->user(), $user);
            if ($reason !== null) {
                $skipped[$user->username] = $reason;
                continue;
            }
            $d['action'] === 'destroy' ? $this->remove($user) : $this->setLock($user, $d['action'] === 'lock');
            $done++;
        }

        return match ($d['action']) {
            'lock' => $this->bulkResult($done, 'Konto gesperrt', 'Konten gesperrt', $skipped),
            'unlock' => $this->bulkResult($done, 'Konto entsperrt', 'Konten entsperrt', $skipped),
            'destroy' => $this->bulkResult($done, 'Konto ausgetragen', 'Konten ausgetragen', $skipped),
        };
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
            'canRoles' => $canRoles = Gate::allows('admin.roles') && (request()->user()->tier === 'admin' || $user->id !== request()->user()->id),
            'secondFactor' => \App\Support\TwoFactor::active($user),
            'fixedRoles' => $canRoles ? DB::table('core_roles')->pluck('id')->reject(fn ($r) => RightsGuard::mayAssignRole(request()->user(), $r))->all() : [],
            'deleteBlock' => self::deleteBlock(request()->user(), $user),
            'adminBlock' => self::adminBlock(request()->user(), $user),
            'platformAdmin' => self::platformAdmin($user),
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
                ? 'Die automatische Verknüpfung ist aus, weil unter Anmeldung & SSO «E-Mail-Adresse bestätigen lassen» eingeschaltet ist.'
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
        $reason = RightsGuard::accessBlock($request->user(), $chosen, null, (int) $user->id);
        abort_if($reason !== null, 403, (string) $reason);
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
     * Administratoren dürfen jedes Konto austragen (ausser den eingebauten Administrator und das eigene). Alle anderen mit dem Recht «Benutzer verwalten» nur Konten
     * unterhalb der Stufe Administration, und nur wenn die verknüpfte Person gelöscht oder inaktiv (Status «Ehemalig», anonymisiert) ist. Konten ohne Person sind frei.
     */
    public static function deleteBlock(User $actor, User $target): ?string
    {
        if ($target->is_local) {
            return 'Der eingebaute Administrator kann nicht ausgetragen werden.';
        }
        if ($target->id === $actor->id) {
            return 'Das eigene Konto kann nicht ausgetragen werden.';
        }
        if ($actor->tier === 'admin') {
            return null;
        }
        if ($target->tier === 'admin') {
            return 'Konten der Stufe Administration tragen nur Administratoren aus.';
        }
        $p = DB::table('people_persons')->where('user_id', $target->id)->first(['deleted_at', 'status']);
        if ($p && ! $p->deleted_at && ! in_array($p->status, ['former', 'anonymized'], true)) {
            return 'Die verknüpfte Person ist noch aktiv. Zuerst die Person löschen oder auf «Ehemalig» setzen.';
        }

        return null;
    }

    /** Konto austragen: nur aus easychurch entfernen. Die Person bleibt erhalten (nur die Verknüpfung wird gelöst), das SSO-Konto bleibt bestehen. */
    public function destroy(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        $user = User::findOrFail($id);
        $reason = self::deleteBlock($request->user(), $user);
        abort_if($reason !== null, 403, $reason);
        $name = $user->username;
        $sso = (bool) $user->oidc_sub;
        $this->remove($user);

        return redirect()->route('admin.users')->with('status', "Konto «{$name}» ausgetragen. Die Person bleibt bestehen.".($sso ? ' Das SSO-Konto bleibt bestehen; bei der nächsten Anmeldung entsteht das Konto hier neu.' : ''));
    }

    private function remove(User $user): void
    {
        $id = (string) $user->id;
        DB::transaction(function () use ($user) {
            DB::table('people_persons')->where('user_id', $user->id)->update(['user_id' => null]);
            DB::table('sessions')->where('user_id', $user->id)->delete();
            DB::table('core_user_roles')->where('user_id', $user->id)->delete();
            $user->delete();
        });
        Audit::log('user', $id, 'deleted', ['username' => ['from' => $user->username, 'to' => null]]);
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
        $reason = self::lockBlock($request->user(), $user);
        abort_if($reason !== null, 422, $reason);
        $this->setLock($user, $lock);

        return back()->with('status', $lock ? 'Gesperrt.' : 'Entsperrt.');
    }

    /** Darf das Konto gesperrt oder entsperrt werden? null = ja, sonst der Grund. */
    private static function lockBlock(User $actor, User $target): ?string
    {
        return match (true) {
            $target->id === $actor->id => 'Eigenes Konto kann nicht gesperrt werden.',
            (bool) $target->is_local => 'Der eingebaute Administrator kann nicht gesperrt werden.',
            $target->tier === 'admin' && $actor->tier !== 'admin' => 'Administratoren sperrt nur ein Administrator.',
            default => null,
        };
    }

    private function setLock(User $user, bool $lock): void
    {
        if ($lock === ($user->locked_at !== null)) {
            return;   // schon so
        }
        $user->forceFill(['locked_at' => $lock ? now() : null])->save();
        if ($lock) {
            DB::table('sessions')->where('user_id', $user->id)->delete(); // sofort abmelden
        }
        Audit::log('user', (string) $user->id, $lock ? 'locked' : 'unlocked');
    }

    /** Ist das Konto schon über die Plattform-Admin-Gruppe (SSO) Administrator? Dann lässt sich die Rolle nur dort entziehen. */
    private static function platformAdmin(User $user): bool
    {
        return $user->oidc_sub && \App\Support\Oidc::tierFor((array) $user->platform_groups) === 'admin';
    }

    /**
     * Darf die Administratorrolle dieses Kontos geändert werden? null = ja, sonst der Grund. Nur Administratoren vergeben oder entziehen sie.
     * Eine verknüpfte Person ist nicht nötig.
     */
    public static function adminBlock(User $actor, User $target): ?string
    {
        return match (true) {
            $actor->tier !== 'admin' => 'Nur Administratoren können die Administratorrolle vergeben oder entziehen.',
            (bool) $target->is_local => 'Der eingebaute Administrator bleibt immer Administrator.',
            $target->id === $actor->id => 'Die eigene Administratorrolle kann nicht geändert werden.',
            self::platformAdmin($target) => 'Sie kommt aus der Admin-Gruppe von '.\App\Support\Oidc::displayName().' und wird dort entzogen.',
            $target->tier !== 'admin' && $target->locked_at !== null => 'Das Konto ist gesperrt.',
            // still angelegtes, nie benutztes Konto: Wer sich später damit registriert, wäre sonst gleich Administrator
            $target->tier !== 'admin' && $target->auto_created && ! $target->password && ! $target->oidc_sub => 'Das Konto wurde noch nie benutzt.',
            default => null,
        };
    }

    /** Administratorrolle vergeben oder entziehen. Alle anderen Rollen ergeben sich aus Person, Regeln und Gruppen. */
    public function admin(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        $user = User::findOrFail($id);
        $reason = self::adminBlock($request->user(), $user);
        abort_if($reason !== null, 403, $reason);
        $make = $request->boolean('admin');
        $user->forceFill(['admin_manual' => $make])->save();
        \App\Support\AccessLevel::apply($user, $make);
        Permissions::flush();
        Audit::log('user', (string) $user->id, $make ? 'admin_granted' : 'admin_revoked');

        return back()->with('status', $make ? "«{$user->name}» ist jetzt Administrator." : "«{$user->name}» ist nicht mehr Administrator.");
    }

    /** Zweiten Faktor eines anderen Kontos entfernen (Handy verloren): nur Administratoren; das eigene schaltet man im Profil aus. */
    public function resetSecondFactor(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.users');
        $user = User::findOrFail($id);
        abort_unless($request->user()->tier === 'admin' && $user->id !== $request->user()->id && ! $user->is_local, 403);
        \App\Support\TwoFactor::disable($user, 'admin');

        return back()->with('status', 'Zweiter Faktor entfernt. Die Person kann ihn in ihrem Profil neu einrichten.');
    }

    /** Rollen des Benutzers festlegen (Recht admin.roles): nur solche, deren Rechte man selbst hat, und nie die eigenen (ausser Administratoren). */
    public function roles(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.roles');
        $user = User::findOrFail($id);
        $wanted = array_values(array_intersect((array) $request->input('roles', []), DB::table('core_roles')->pluck('id')->all()));
        $current = DB::table('core_user_roles')->where('user_id', $user->id)->pluck('role_id')->all();
        $by = $request->user();
        abort_if($by->tier !== 'admin' && $user->id === $by->id, 403, 'Die eigenen Rollen ändert nur ein Administrator.');
        abort_if(collect($wanted)->diff($current)->contains(fn ($r) => ! RightsGuard::mayAssignRole($by, $r)), 403, 'Diese Rolle enthält Rechte, die du selbst nicht hast. Sie vergibt nur ein Administrator.');
        // Rollen, die man nicht vergeben darf, sind im Formular gesperrt und fehlen darum in der Auswahl: sie bleiben
        $wanted = array_values(array_unique([...$wanted, ...array_filter($current, fn ($r) => ! RightsGuard::mayAssignRole($by, $r))]));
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
