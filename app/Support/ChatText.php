<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Beiträge im Chat: Text mit Erwähnungen (@Name) darstellen und die Erwähnungen speichern. */
class ChatText
{
    /** Beitrag als sicheres HTML; erwähnte Personen werden hervorgehoben. @param list<string> $names */
    public static function html(string $body, array $names = []): string
    {
        $html = e($body);
        usort($names, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($names as $n) {
            $html = str_replace('@'.e($n), '<span class="chat-mention">@'.e($n).'</span>', $html);
        }

        return $html;
    }

    /** Namen der in einem Beitrag erwähnten Personen. @return list<string> */
    public static function names(string $messageId): array
    {
        return DB::table('chat_mentions as m')->join('users as u', 'u.id', '=', 'm.user_id')->where('m.message_id', $messageId)->pluck('u.name')->all();
    }

    /** Erwähnungen speichern: nur Personen, die es gibt und deren @Name im Text steht. @param list<int|string> $ids */
    public static function saveMentions(string $messageId, string $body, array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (! $ids) {
            return;
        }
        foreach (DB::table('users')->whereIn('id', $ids)->whereNull('locked_at')->get(['id', 'name']) as $u) {
            if (str_contains($body, '@'.$u->name)) {
                DB::table('chat_mentions')->insertOrIgnore(['message_id' => $messageId, 'user_id' => $u->id]);
            }
        }
    }
}
