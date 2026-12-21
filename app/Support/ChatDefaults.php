<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Standard-Kanäle des Austauschs (Feedback, Ideen, Support) wie nach der Installation. */
class ChatDefaults
{
    private const CHANNELS = [
        ['Feedback', 'feedback', 'chat', 'Was gefällt dir, was nicht? Rückmeldungen zu easychurch.'],
        ['Ideen', 'ideen', 'ideas', 'Was soll easychurch können? Stimme mit Daumen hoch oder runter und kommentiere.'],
        ['Support', 'support', 'tickets', 'Etwas klappt nicht oder du brauchst Hilfe? Eröffne ein Ticket.'],
    ];

    /** Alle Kanäle und Kategorien löschen (Beiträge gehen mit) und die Standard-Kanäle anlegen. @return int gelöschte Kanäle und Kategorien */
    public static function reset(): int
    {
        $deleted = DB::table('chat_categories')->delete() + DB::table('chat_channels')->delete();
        $now = now();
        foreach (self::CHANNELS as $i => [$name, $slug, $type, $description]) {
            $id = (string) Str::uuid7();
            DB::table('chat_channels')->insert(['id' => $id, 'name' => $name, 'slug' => $slug, 'type' => $type, 'description' => $description, 'sort_order' => $i + 1, 'created_at' => $now, 'updated_at' => $now]);
            if ($type === 'tickets') {
                DB::table('chat_categories')->insert(['id' => (string) Str::uuid7(), 'channel_id' => $id, 'name' => 'easychurch', 'is_default' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        return $deleted;
    }
}
