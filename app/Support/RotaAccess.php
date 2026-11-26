<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Dienstplan nur für Beteiligte: Menü und Portal-Kachel erscheinen nur, wenn die Person Dienste hat (eingeteilt), einem Dienst direkt zugeordnet ist
 * oder in einer Gruppe/einem Team ist, das einem Dienst zugeteilt wurde. Wer den Dienstplan pflegt (Recht rota.write) sieht ihn immer.
 */
class RotaAccess
{
    /** @var array<int, bool> */
    private static array $cache = [];

    public static function flush(): void
    {
        self::$cache = [];
    }

    public static function involved(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if (isset(self::$cache[$user->id])) {
            return self::$cache[$user->id];
        }
        $result = $user->tier === 'admin' || Gate::forUser($user)->allows('rota.write');
        if (! $result) {
            $pid = DB::table('people_persons')->where('user_id', $user->id)->whereNull('deleted_at')->value('id');
            $result = $pid && (
                DB::table('rota_slots')->where('person_id', $pid)->exists()
                || DB::table('rota_duty_people')->where('person_id', $pid)->exists()
                || DB::table('people_group_members as m')->join('rota_duty_groups as dg', 'dg.group_id', '=', 'm.group_id')->where('m.person_id', $pid)->exists()
            );
        }

        return self::$cache[$user->id] = (bool) $result;
    }
}
