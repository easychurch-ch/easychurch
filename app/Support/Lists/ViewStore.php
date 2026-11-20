<?php

namespace App\Support\Lists;

use App\Models\User;
use App\Support\Audit;
use App\Support\Permissions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gespeicherte Ansichten (core_views).
 *  Namenskonzept: «Gegenstand – Zweck» (z. B. «Mitglieder Waldau – Newsletter»), 3–60 Zeichen, Buchstaben, Ziffern, Leerzeichen und - – . , / ( ).
 *   · Eigene Namen sind pro Liste eindeutig, Namen für alle pro Liste insgesamt (auch gegenüber offenen Vorschlägen).
 *   · «Standardansicht» ist reserviert.
 *  Teilen: Besitzer schlägt vor (pending) → Systemadministration (Recht admin.views) bewilligt oder lehnt ab.
 *   Änderungen an einer bewilligten Ansicht liegen als proposed_state bereit; bis zur Bewilligung gilt der bewilligte Stand.
 */
final class ViewStore
{
    public const RESERVED = ['standardansicht', 'standard'];

    public const NAME_PATTERN = '/^[\p{L}\p{N}][\p{L}\p{N} \-–.,\/()]{1,58}[\p{L}\p{N})]$/u';

    public static function hint(): string
    {
        return 'Gegenstand – Zweck, z. B. «Mitglieder Waldau – Newsletter». 3–60 Zeichen.';
    }

    /** Ansicht, die dieser Benutzer verwenden darf (eigene oder bewilligte für alle), sonst null. */
    public static function visible(string $list, ?User $user, mixed $id): ?object
    {
        if (! $user || ! is_string($id) || ! Str::isUuid($id)) {
            return null;
        }

        return DB::table('core_views')->where(['id' => $id, 'list' => $list])
            ->where(fn ($w) => $w->where('owner_id', $user->id)->orWhere('share_status', 'approved'))->first();
    }

    /** @return array{own: Collection, shared: Collection} */
    public static function forUser(string $list, ?User $user): array
    {
        if (! $user) {
            return ['own' => collect(), 'shared' => collect()];
        }
        $rows = DB::table('core_views as v')->join('users as u', 'u.id', '=', 'v.owner_id')->where('v.list', $list)
            ->where(fn ($w) => $w->where('v.owner_id', $user->id)->orWhere('v.share_status', 'approved'))
            ->orderByRaw('lower(v.name)')->get(['v.*', 'u.name as owner_name']);

        return ['own' => $rows->where('owner_id', $user->id)->values(), 'shared' => $rows->where('share_status', 'approved')->values()];
    }

    /** Darf der Benutzer diese Liste sehen (und damit Ansichten dazu speichern)? */
    public static function mayUse(string $list, ?User $user): bool
    {
        $perm = config('lists')[$list]['permission'] ?? null;
        if (! $user || $perm === null) {
            return false;
        }
        if ($perm === []) {
            return true; // jede angemeldete Person
        }
        foreach ($perm as $p) {
            if (Permissions::can($user, $p)) {
                return true;
            }
        }

        return false;
    }

    /** @throws ValidationException */
    public static function validateName(string $name, string $list, ?string $exceptId, bool $shared, int $ownerId): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        $fail = fn (string $m) => throw ValidationException::withMessages(['name' => $m]);
        if (mb_strlen($name) < 3 || mb_strlen($name) > 60 || ! preg_match(self::NAME_PATTERN, $name)) {
            $fail('Name: '.self::hint());
        }
        if (in_array(mb_strtolower($name), self::RESERVED, true)) {
            $fail('«'.$name.'» ist reserviert.');
        }
        $q = DB::table('core_views')->where('list', $list)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($exceptId, fn ($x) => $x->where('id', '<>', $exceptId));
        if ((clone $q)->where('owner_id', $ownerId)->exists()) {
            $fail('Du hast schon eine Ansicht «'.$name.'».');
        }
        if ($shared && (clone $q)->whereIn('share_status', ['approved', 'pending'])->exists()) {
            $fail('Eine Ansicht «'.$name.'» für alle gibt es (oder wird vorgeschlagen). Bitte einen anderen Namen wählen.');
        }

        return $name;
    }

    /** Neue private Ansicht. */
    public static function create(string $list, User $user, string $name, array $state): string
    {
        $name = self::validateName($name, $list, null, false, $user->id);
        $id = (string) Str::uuid7();
        DB::table('core_views')->insert(['id' => $id, 'list' => $list, 'name' => $name, 'owner_id' => $user->id, 'state' => json_encode($state), 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('core_view', $id, 'created', ['name' => ['from' => null, 'to' => $name], 'list' => ['from' => null, 'to' => $list]]);

        return $id;
    }

    /** Änderungen speichern: privat direkt, bewilligte (für alle) als Vorschlag zur erneuten Bewilligung. */
    public static function overwrite(object $view, array $state): string
    {
        if ($view->share_status === 'approved') {
            DB::table('core_views')->where('id', $view->id)->update(['proposed_state' => json_encode($state), 'share_status' => 'approved', 'updated_at' => now()]);
            Audit::log('core_view', $view->id, 'updated', ['proposed' => ['from' => null, 'to' => $view->name]]);

            return 'proposed';
        }
        DB::table('core_views')->where('id', $view->id)->update(['state' => json_encode($state), 'updated_at' => now()]);
        Audit::log('core_view', $view->id, 'updated', ['name' => ['from' => $view->name, 'to' => $view->name]]);

        return 'saved';
    }

    /** Ansicht für alle vorschlagen. */
    public static function propose(object $view): void
    {
        self::validateName($view->name, $view->list, $view->id, true, $view->owner_id);
        DB::table('core_views')->where('id', $view->id)->update(['share_status' => 'pending', 'reject_reason' => null, 'updated_at' => now()]);
        Audit::log('core_view', $view->id, 'waiting_for_admin', ['name' => ['from' => null, 'to' => $view->name]]);
    }

    public static function withdraw(object $view): void
    {
        DB::table('core_views')->where('id', $view->id)->update(['share_status' => 'none', 'proposed_state' => null, 'updated_at' => now()]);
        Audit::log('core_view', $view->id, 'archived', ['name' => ['from' => $view->name, 'to' => null]]);
    }

    public static function approve(object $view, User $admin): void
    {
        self::validateName($view->name, $view->list, $view->id, true, $view->owner_id);
        $state = $view->proposed_state ?: $view->state;
        DB::table('core_views')->where('id', $view->id)->update(['state' => $state, 'proposed_state' => null, 'share_status' => 'approved', 'reject_reason' => null,
            'decided_by' => $admin->id, 'decided_at' => now(), 'updated_at' => now()]);
        Audit::log('core_view', $view->id, 'approved', ['name' => ['from' => null, 'to' => $view->name]]);
    }

    public static function reject(object $view, User $admin, ?string $reason): void
    {
        // Abgelehnte Änderung einer bewilligten Ansicht: die bewilligte bleibt, der Vorschlag verfällt
        DB::table('core_views')->where('id', $view->id)->update($view->proposed_state && $view->share_status === 'approved'
            ? ['proposed_state' => null, 'reject_reason' => $reason, 'decided_by' => $admin->id, 'decided_at' => now(), 'updated_at' => now()]
            : ['share_status' => 'rejected', 'proposed_state' => null, 'reject_reason' => $reason, 'decided_by' => $admin->id, 'decided_at' => now(), 'updated_at' => now()]);
        Audit::log('core_view', $view->id, 'discarded', ['name' => ['from' => $view->name, 'to' => null], 'reason' => ['from' => null, 'to' => $reason]]);
    }

    public static function delete(object $view): void
    {
        DB::table('core_views')->where('id', $view->id)->delete();
        Audit::log('core_view', $view->id, 'deleted', ['name' => ['from' => $view->name, 'to' => null]]);
    }
}
