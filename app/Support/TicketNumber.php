<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Ticketnummern «Jahr + laufende Nummer», z. B. #20270001: Am Jahr sieht man, wie alt ein Ticket ist. Die Zählung beginnt jedes Jahr neu;
 * eine vergebene Nummer wird nie wieder verwendet, auch wenn das Ticket gelöscht wird.
 */
class TicketNumber
{
    public static function next(int $year): int
    {
        return DB::transaction(function () use ($year) {
            DB::table('chat_ticket_counters')->insertOrIgnore(['year' => $year, 'last_number' => 0]);
            $next = (int) DB::table('chat_ticket_counters')->where('year', $year)->lockForUpdate()->value('last_number') + 1;
            DB::table('chat_ticket_counters')->where('year', $year)->update(['last_number' => $next]);

            return $year * 10000 + $next;
        });
    }
}
