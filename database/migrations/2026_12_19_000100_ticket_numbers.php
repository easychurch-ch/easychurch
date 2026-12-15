<?php

use App\Support\TicketNumber;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Support-Tickets erhalten eine Nummer (Jahr + laufende Nummer); bestehende Tickets in der Reihenfolge ihrer Eröffnung. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_ticket_counters', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->unsignedInteger('number')->nullable()->unique()->after('channel_id');
        });

        $tickets = DB::table('chat_messages as m')->join('chat_channels as ch', 'ch.id', '=', 'm.channel_id')->where('ch.type', 'tickets')
            ->whereNull('m.parent_id')->whereNotNull('m.title')->orderBy('m.created_at')->orderBy('m.id')->get(['m.id', 'm.created_at']);
        foreach ($tickets as $t) {
            DB::table('chat_messages')->where('id', $t->id)->update(['number' => TicketNumber::next((int) substr((string) $t->created_at, 0, 4))]);
        }
    }

    public function down(): void
    {
        // vorwärts-only
    }
};
