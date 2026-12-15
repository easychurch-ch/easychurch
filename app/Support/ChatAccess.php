<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Wer im Chat was darf. Lesen und Schreiben: Recht chat.use. Verwalten (Kanäle, Kategorien, Ideen-Status, alles löschen):
 * chat.manage (Administrator). Tickets bearbeitet, wer zur Moderator-Gruppe der Kategorie gehört.
 */
class ChatAccess
{
    public static function manager(?User $user): bool
    {
        return $user !== null && Gate::forUser($user)->allows('chat.manage');
    }

    /** IDs der Kategorien, deren Moderator-Gruppe die Person angehört. @return list<string> */
    public static function moderatedCategories(User $user): array
    {
        $persons = DB::table('people_persons')->where('user_id', $user->id)->pluck('id');
        if ($persons->isEmpty()) {
            return [];
        }
        $groups = DB::table('people_group_members')->whereIn('person_id', $persons)->pluck('group_id');

        return $groups->isEmpty() ? [] : DB::table('chat_categories')->whereIn('moderator_group_id', $groups)->pluck('id')->all();
    }

    public static function moderates(User $user, ?string $categoryId): bool
    {
        return self::manager($user) || ($categoryId !== null && in_array($categoryId, self::moderatedCategories($user), true));
    }

    /** Tickets einschränken auf die, die die Person sehen darf: eigene, die der moderierten Kategorien, alle für den Administrator. */
    public static function visibleTickets(Builder $q, User $user, string $alias = 'm'): void
    {
        if (self::manager($user)) {
            return;
        }
        $cats = self::moderatedCategories($user);
        $q->where(fn ($w) => $w->where("$alias.user_id", $user->id)->when($cats, fn ($x) => $x->orWhereIn("$alias.category_id", $cats)));
    }

    public static function canSeeTicket(User $user, object $ticket): bool
    {
        return (int) $ticket->user_id === (int) $user->id || self::moderates($user, $ticket->category_id);
    }
}
