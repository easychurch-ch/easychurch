<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Beiträge im Chat: Text mit Erwähnungen (@Name) und Verweisen (#Name) darstellen und die Erwähnungen speichern. */
class ChatText
{
    /**
     * Beitrag als sicheres HTML: erwähnte Personen hervorgehoben, Verweise (#) als Link.
     *
     * @param  list<string>  $names
     * @param  list<array{name: string, url: ?string, title: string}>  $links  aus ChatRefs::links()
     */
    public static function html(string $body, array $names = [], array $links = []): string
    {
        $marks = [];
        foreach ($names as $n) {
            $marks['@'.$n] = '<span class="chat-mention">@'.e($n).'</span>';
        }
        foreach ($links as $l) {
            $marks['#'.$l['name']] ??= $l['url'] ? '<a class="chat-mention" href="'.e($l['url']).'" title="'.e($l['title']).'">#'.e($l['name']).'</a>'
                : '<span class="chat-mention" title="'.e($l['title']).'">#'.e($l['name']).'</span>';
        }
        if (! $marks) {
            return e($body);
        }
        $keys = array_map('strval', array_keys($marks));
        usort($keys, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));   // längere Namen zuerst
        $parts = preg_split('/('.implode('|', array_map(fn ($k) => preg_quote($k, '/'), $keys)).')/u', $body, -1, PREG_SPLIT_DELIM_CAPTURE);

        return implode('', array_map(fn ($p, $i) => $i % 2 ? $marks[$p] : e($p), $parts, array_keys($parts)));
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
