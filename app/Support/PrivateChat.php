<?php

namespace App\Support;

use App\Models\User;
use App\Modules\Reservations\ReservationsRepo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Private Unterhaltungen im Austausch: Rückfragen (z. B. zu einer Reservation) und freie Chats mit einer oder mehreren Personen.
 * Sehen und schreiben dürfen nur die Beteiligten – auch Besucher, unabhängig vom Recht chat.use. Einen freien Chat beginnt, wer
 * chat.use hat. Chats ohne Thema (subject leer) heissen wie ihre Beteiligten. Ungelesenes zeigt die Glocke oben rechts. Per E-Mail meldet ein Sammelmail
 * die neuen Nachrichten, spätestens nach der Zeit, die die Person im Profil wählt (NOTIFY_MINUTES).
 */
class PrivateChat
{
    /** Wählbare Abstände für das Sammelmail in Minuten. */
    public const NOTIFY_MINUTES = [5 => '5 Minuten', 15 => '15 Minuten', 30 => '30 Minuten', 60 => '1 Stunde', 180 => '3 Stunden'];

    /** So viele Personen (ohne sich selbst) kann man zu einem Chat einladen. */
    public const MAX_RECIPIENTS = 20;

    private static ?bool $ready = null;

    /** @var array<int, int> pro Request */
    private static array $unread = [];

    /** Datenbank-Anpassung vorhanden? (Vor dem Update soll die Glocke keine Seite kaputt machen.) */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasColumn('chat_private_members', 'archived_at');
    }

    public static function isMember(string $threadId, int $userId): bool
    {
        return DB::table('chat_private_members')->where('thread_id', $threadId)->where('user_id', $userId)->exists();
    }

    /** Anzahl Unterhaltungen mit ungelesenen Nachrichten anderer (für die Glocke). */
    public static function unreadCount(?User $user): int
    {
        if (! $user || ! self::ready()) {
            return 0;
        }

        return self::$unread[$user->id] ??= (int) DB::table('chat_private_members as b')
            ->where('b.user_id', $user->id)
            ->whereExists(fn ($q) => $q->from('chat_private_messages as m')->whereColumn('m.thread_id', 'b.thread_id')->where('m.user_id', '<>', $user->id)->whereNull('m.event')
                ->where(fn ($w) => $w->whereNull('b.last_read_at')->orWhereColumn('m.created_at', '>', 'b.last_read_at')))
            ->count();
    }

    /** Glocke oben rechts: immer da; mit ungelesenen Unterhaltungen (höchstens fünf) für das Fenster. @return array{unread: int, threads: Collection}|null */
    public static function bell(User $user): ?array
    {
        if (! self::ready()) {
            return null;
        }
        $unread = self::unreadCount($user);

        return ['unread' => $unread, 'threads' => $unread ? self::threadsFor($user)->where('unread', true)->take(5)->values() : collect()];
    }

    /** Darf diese Person von sich aus einen Chat beginnen? (Besucher nicht; sie stellen Rückfragen und antworten.) */
    public static function canStart(User $user): bool
    {
        return self::ready() && Permissions::can($user, 'chat.use');
    }

    /** Konten, die man anschreiben kann: wie bei @-Erwähnungen ohne Besucher und gesperrte, dazu ohne nie benutzte Konten. */
    public static function contacts(User $user): \Illuminate\Database\Eloquent\Builder
    {
        return User::query()->whereNull('locked_at')->whereKeyNot($user->id)
            ->where(fn ($w) => $w->where('level', '<>', 'visitor')->orWhere('tier', 'admin'))
            ->where(fn ($w) => $w->where('auto_created', false)->orWhereNotNull('password')->orWhereNotNull('oidc_sub'));
    }

    /** Bestehender Chat ohne Thema nur zwischen diesen zwei Personen (wird weitergeführt statt doppelt angelegt). */
    public static function direct(int $a, int $b): ?string
    {
        return DB::table('chat_private_threads as t')->where('t.subject', '')->whereNull('t.reservation_id')
            ->whereExists(fn ($q) => $q->from('chat_private_members')->whereColumn('thread_id', 't.id')->where('user_id', $a))
            ->whereExists(fn ($q) => $q->from('chat_private_members')->whereColumn('thread_id', 't.id')->where('user_id', $b))
            ->whereNotExists(fn ($q) => $q->from('chat_private_members')->whereColumn('thread_id', 't.id')->whereNotIn('user_id', [$a, $b]))
            ->orderByDesc('t.updated_at')->value('t.id');
    }

    /** Kurze Zeitangabe für die Liste: heute und gestern mit Uhrzeit, sonst das Datum. */
    public static function when(string $at): string
    {
        $d = dt($at);

        return match (true) {
            $d->isToday() => 'Heute, '.$d->format('H:i'),
            $d->isYesterday() => 'Gestern, '.$d->format('H:i'),
            default => $d->format('d.m.Y'),
        };
    }

    /** Anzeigename: Thema, sonst die Namen der anderen. @param  list<string>  $with */
    public static function title(string $subject, array $with): string
    {
        return $subject !== '' ? $subject : (implode(', ', $with) ?: 'Gelöschtes Konto');
    }

    public static function flush(): void
    {
        self::$unread = [];
    }

    /** Unterhaltungen der Person, neueste zuerst, mit Gesprächspartnern und «ungelesen». */
    public static function threadsFor(User $user): Collection
    {
        $rows = DB::table('chat_private_threads as t')->join('chat_private_members as b', 'b.thread_id', '=', 't.id')->where('b.user_id', $user->id)
            ->orderByRaw('b.archived_at is not null')->orderByDesc('t.updated_at')->limit(200)
            ->get(['t.id', 't.subject', 't.updated_at', 'b.last_read_at', 'b.archived_at']);
        $others = DB::table('chat_private_members as b')->join('users as u', 'u.id', '=', 'b.user_id')->whereIn('b.thread_id', $rows->pluck('id'))->where('b.user_id', '<>', $user->id)
            ->orderBy('u.name')->get(['b.thread_id', 'u.id', 'u.name'])->groupBy('thread_id');
        $last = DB::table('chat_private_messages')->whereIn('thread_id', $rows->pluck('id'))->where('user_id', '<>', $user->id)->whereNull('event')->groupBy('thread_id')
            ->selectRaw('thread_id, max(created_at) as last_at')->pluck('last_at', 'thread_id');

        return $rows->map(function ($t) use ($others, $last) {
            $t->with = ($others[$t->id] ?? collect())->pluck('name')->all();
            $t->title = self::title($t->subject, $t->with);
            $t->last = self::when($t->updated_at);   // letzte Nachricht (Umbenennen und Archivieren zählen nicht)
            $t->partner = $t->subject === '' && count($t->with) === 1 ? (int) $others[$t->id]->first()->id : null;   // Chat zu zweit: mit Bild
            $t->unread = isset($last[$t->id]) && ($t->last_read_at === null || $last[$t->id] > $t->last_read_at);

            return $t;
        });
    }

    /**
     * Neue Unterhaltung mit erster Nachricht. Die Person, die fragt, ist immer dabei.
     *
     * @param  list<int>  $recipients
     * @param  list<int>  $mentions  mit @ erwähnte Konten
     * @param  list<string>  $refs  Verweise mit # (ChatRefs)
     */
    public static function start(User $from, string $subject, array $recipients, string $body, ?string $reservationId = null, array $mentions = [], array $refs = []): string
    {
        $id = (string) Str::uuid7();
        $now = now();
        DB::transaction(function () use ($id, $from, $subject, $recipients, $body, $reservationId, $now, $mentions, $refs) {
            DB::table('chat_private_threads')->insert(['id' => $id, 'subject' => Str::limit($subject, 185), 'reservation_id' => $reservationId, 'created_by' => $from->id,
                'status' => 'open', 'created_at' => $now, 'updated_at' => $now]);
            foreach (array_unique([$from->id, ...$recipients]) as $uid) {
                DB::table('chat_private_members')->insert(['thread_id' => $id, 'user_id' => $uid, 'last_read_at' => $uid === $from->id ? $now : null]);
            }
            self::insertMessage($id, $from->id, $body, $now, self::refs($id, $from, $body, $mentions, $refs));
        });
        Audit::log('chat_private', $id, 'created', ['recipients' => ['from' => null, 'to' => count(array_diff($recipients, [$from->id]))]]);   // ohne Inhalt

        return $id;
    }

    /**
     * Nachricht in einer bestehenden Unterhaltung; wer sie archiviert hat, sieht sie damit wieder. Mit @ erwähnte Personen, die noch nicht
     * dabei sind, kommen dazu und sehen den Chat ab hier, nicht den früheren Verlauf.
     *
     * @param  list<int>  $mentions
     * @param  list<string>  $refs
     * @return list<string> Namen der neu Hinzugefügten
     */
    public static function reply(string $threadId, User $from, string $body, array $mentions = [], array $refs = []): array
    {
        $now = now();

        return DB::transaction(function () use ($threadId, $from, $body, $mentions, $refs, $now) {
            $added = self::addMentioned($threadId, $from, $body, $mentions, $now);
            self::insertMessage($threadId, $from->id, $body, $now, self::refs($threadId, $from, $body, $mentions, $refs));
            DB::table('chat_private_threads')->where('id', $threadId)->update(['updated_at' => $now]);
            DB::table('chat_private_members')->where('thread_id', $threadId)->update(['archived_at' => null]);
            DB::table('chat_private_members')->where('thread_id', $threadId)->where('user_id', $from->id)->update(['last_read_at' => $now]);

            return $added;
        });
    }

    /** Thema ändern (leer = wieder nach den Beteiligten benannt); steht als Hinweis im Verlauf. */
    public static function rename(string $threadId, User $by, string $subject): void
    {
        DB::transaction(function () use ($threadId, $by, $subject) {
            DB::table('chat_private_threads')->where('id', $threadId)->update(['subject' => $subject]);
            self::insertMessage($threadId, $by->id, $subject !== '' ? "hat den Chat in «{$subject}» umbenannt" : 'hat den Namen des Chats entfernt', now(), null, 'renamed');
        });
    }

    /** Archivieren gilt nur für die Person selbst. */
    public static function archive(string $threadId, int $userId, bool $on): void
    {
        DB::table('chat_private_members')->where('thread_id', $threadId)->where('user_id', $userId)->update(['archived_at' => $on ? now() : null]);
    }

    /**
     * Personen für @: zuerst die Beteiligten, dann (wer selbst Chats beginnen darf) weitere, die damit dazukommen.
     *
     * @return list<array{id: int, name: string, hint: string, avatar: string}>
     */
    public static function mentionable(string $threadId, User $user, string $q): array
    {
        $like = addcslashes($q, '%_\\');
        $members = DB::table('chat_private_members')->where('thread_id', $threadId)->pluck('user_id');
        $find = fn ($query) => $query->where('name', 'like', "%{$like}%")->orderByRaw('name like ? desc', ["{$like}%"])->orderBy('name')->limit(8)->get(['id', 'name']);
        $in = $find(User::query()->whereKey($members)->whereKeyNot($user->id));
        $new = self::canStart($user) ? $find(self::contacts($user)->whereKeyNot($members)) : collect();
        $row = fn (string $hint) => fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'hint' => $hint, 'avatar' => (string) Avatar::html($u->id, $u->name, 22)];

        return $in->toBase()->map($row(''))->concat($new->toBase()->map($row('wird hinzugefügt')))->take(8)->values()->all();
    }

    /** @param  list<int>  $mentions @return list<string> */
    private static function addMentioned(string $threadId, User $from, string $body, array $mentions, \DateTimeInterface $now): array
    {
        if (! $mentions || ! self::canStart($from)) {
            return [];
        }
        $members = DB::table('chat_private_members')->where('thread_id', $threadId)->lockForUpdate()->pluck('user_id');
        $new = self::contacts($from)->whereKey($mentions)->whereKeyNot($members)->orderBy('name')->get(['id', 'name'])->filter(fn (User $u) => str_contains($body, '@'.$u->name));
        if ($new->isEmpty()) {
            return [];
        }
        if ($members->count() - 1 + $new->count() > self::MAX_RECIPIENTS) {
            throw ValidationException::withMessages(['body' => 'In einem Chat können höchstens '.self::MAX_RECIPIENTS.' weitere Personen dabei sein.']);
        }
        $names = $new->pluck('name')->all();
        $first = self::insertMessage($threadId, $from->id, 'hat '.implode(', ', $names).' hinzugefügt', $now, null, 'added');
        DB::table('chat_private_members')->insert($new->map(fn (User $u) => ['thread_id' => $threadId, 'user_id' => $u->id, 'visible_from' => $first])->values()->all());
        Audit::log('chat_private', $threadId, 'members_added', ['recipients' => ['from' => null, 'to' => count($names)]]);   // ohne Inhalt

        return $names;
    }

    /** Verweise einer Nachricht: erwähnte Beteiligte (Art «user») und #-Ziele. */
    private static function refs(string $threadId, User $from, string $body, array $mentions, array $refs): ?string
    {
        $users = $mentions ? DB::table('chat_private_members as b')->join('users as u', 'u.id', '=', 'b.user_id')->where('b.thread_id', $threadId)->whereIn('u.id', $mentions)->get(['u.id', 'u.name'])
            ->filter(fn ($u) => str_contains($body, '@'.$u->name))->map(fn ($u) => ['k' => 'user', 'id' => (string) $u->id, 'n' => $u->name])->values()->all() : [];

        return ChatRefs::encode([...$users, ...ChatRefs::clean($from, $body, $refs)]);
    }

    public static function markRead(string $threadId, int $userId): void
    {
        DB::table('chat_private_members')->where('thread_id', $threadId)->where('user_id', $userId)->update(['last_read_at' => now()]);
        unset(self::$unread[$userId]);
    }

    /** Nachrichten einer Unterhaltung, älteste zuerst (gleiche Form wie im Kanal-Chat). @return list<array<string, mixed>> */
    public static function messages(string $threadId, User $user): array
    {
        $me = $user->id;
        $from = DB::table('chat_private_members')->where('thread_id', $threadId)->where('user_id', $me)->value('visible_from');
        $rows = DB::table('chat_private_messages as m')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->where('m.thread_id', $threadId)
            ->when($from, fn ($q) => $q->where('m.id', '>=', $from))
            ->orderBy('m.created_at')->orderBy('m.id')->get(['m.id', 'm.body', 'm.created_at', 'm.user_id', 'm.event', 'm.refs', 'u.name']);
        $links = ChatRefs::links($user, $rows->pluck('refs', 'id'));

        return $rows->map(fn ($r) => [
                'id' => $r->id, 'name' => $r->name ?: 'Gelöschtes Konto', 'avatar' => (string) Avatar::html($r->user_id, $r->name ?: '?', 32), 'body' => $r->body, 'mine' => (int) $r->user_id === $me, 'can_delete' => false, 'event' => $r->event,
                'mentions' => array_column(array_filter($r->refs ? json_decode($r->refs, true) : [], fn ($x) => $x['k'] === 'user'), 'n'), 'links' => $links[$r->id] ?? [],
                'time' => dt($r->created_at)->format('d.m.Y H:i'), 'day' => dt($r->created_at)->translatedFormat('l, j. F Y'),
            ])->all();
    }

    /**
     * Wer bei einer Reservation eine Rückfrage bekommt: das Konto der Person unter «Gebucht von»; gibt es keines (mehr),
     * das Sekretariat (alle mit dem Recht reservations.manage). Die fragende Person selbst nie.
     *
     * @return array{0: list<int>, 1: string} [Konten, Bezeichnung für die Anzeige]
     */
    public static function reservationRecipients(object $reservation, User $asker): array
    {
        $ownerId = ReservationsRepo::ownerId($reservation);
        $owner = $ownerId ? User::query()->whereKey($ownerId)->whereNull('locked_at')->first() : null;
        if ($owner && $owner->id !== $asker->id) {
            return [[$owner->id], $owner->name];
        }
        $office = User::query()->whereNull('locked_at')->where('id', '<>', $asker->id)->orderBy('name')->get()
            ->filter(fn (User $u) => $u->tier !== 'admin' && Permissions::can($u, 'reservations.manage'));
        if ($office->isEmpty()) {   // niemand ausser der Administration hat das Recht
            $office = User::query()->whereNull('locked_at')->where('id', '<>', $asker->id)->where('tier', 'admin')->get();
        }

        return [$office->pluck('id')->map(fn ($v) => (int) $v)->values()->all(), 'Sekretariat'];
    }

    /**
     * Sammelmails verschicken (läuft jede Minute): an jede Person mit ungelesenen Nachrichten, die seit dem letzten Sammelmail
     * dazugekommen sind, sobald die älteste davon so alt ist wie der gewählte Abstand. Inhalt der Nachrichten steht nicht im Mail.
     *
     * @return int Anzahl verschickte Mails
     */
    public static function sendDigests(): int
    {
        if (! self::ready()) {
            return 0;
        }
        $pending = DB::table('chat_private_members as b')->join('users as u', 'u.id', '=', 'b.user_id')
            ->join('chat_private_messages as m', 'm.thread_id', '=', 'b.thread_id')->join('chat_private_threads as t', 't.id', '=', 'b.thread_id')
            ->leftJoin('users as s', 's.id', '=', 'm.user_id')
            ->whereNull('m.event')->where(fn ($w) => $w->whereNull('b.visible_from')->orWhereColumn('m.id', '>=', 'b.visible_from'))
            ->whereNull('u.locked_at')->whereNotNull('u.email')->whereColumn('m.user_id', '<>', 'b.user_id')
            ->where(fn ($w) => $w->whereNull('b.last_read_at')->orWhereColumn('m.created_at', '>', 'b.last_read_at'))
            ->where(fn ($w) => $w->whereNull('u.notified_at')->orWhereColumn('m.created_at', '>', 'u.notified_at'))
            ->get(['u.id as user_id', 'u.name', 'u.email', 'u.notify_minutes', 'm.created_at', 't.id as thread_id', 't.subject', 's.name as sender'])
            ->groupBy('user_id');

        $sent = 0;
        $site = site_name();
        foreach ($pending as $userId => $rows) {
            $first = $rows->first();
            $minutes = array_key_exists((int) $first->notify_minutes, self::NOTIFY_MINUTES) ? (int) $first->notify_minutes : 60;
            if (dt($rows->min('created_at'))->gt(now()->subMinutes($minutes))) {
                continue;   // noch sammeln
            }
            $n = $rows->count();
            $lines = $rows->groupBy('thread_id')->map(fn ($g) => '- '.($g->first()->subject !== '' ? $g->first()->subject : 'Privater Chat').' (von '.$g->pluck('sender')->filter()->unique()->implode(', ').')')->implode("\n");
            $body = "Hallo {$first->name}\n\nDu hast ".($n === 1 ? 'eine neue Nachricht' : "{$n} neue Nachrichten")." in {$site}:\n\n{$lines}\n\n"
                ."Bitte lies und beantworte sie dort:\n".route('chat.private.index')."\n\n"
                .'Wie oft du diese E-Mail höchstens bekommst, stellst du unter «Mein Profil» ein.';
            try {
                Mail::raw($body, fn ($m) => $m->to($first->email)->subject(($n === 1 ? 'Neue Nachricht' : 'Neue Nachrichten')." in {$site}"));
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            DB::table('users')->where('id', $userId)->update(['notified_at' => now()]);
            $sent++;
        }

        return $sent;
    }

    private static function insertMessage(string $threadId, int $userId, string $body, \DateTimeInterface $at, ?string $refs = null, ?string $event = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('chat_private_messages')->insert(['id' => $id, 'thread_id' => $threadId, 'user_id' => $userId, 'body' => $body, 'event' => $event, 'refs' => $refs, 'created_at' => $at, 'updated_at' => $at]);

        return $id;
    }
}
