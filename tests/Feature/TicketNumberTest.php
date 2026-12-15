<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\TicketNumber;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Ticketnummern: Jahr + laufende Nummer. */
class TicketNumberTest extends TestCase
{
    use DatabaseTransactions;

    public function test_numbers_restart_each_year_and_are_not_reused(): void
    {
        DB::table('chat_ticket_counters')->whereIn('year', [2091, 2092])->delete();
        $this->assertSame(20910001, TicketNumber::next(2091));
        $this->assertSame(20910002, TicketNumber::next(2091));
        $this->assertSame(20920001, TicketNumber::next(2092));
        $this->assertSame(20910003, TicketNumber::next(2091));
    }

    public function test_new_ticket_shows_its_number_in_board_list_and_detail(): void
    {
        $u = new User;
        $u->forceFill(['username' => 'tn-'.Str::random(8), 'name' => 'Admin', 'tier' => 'admin', 'level' => 'leadership', 'email_verified_at' => now()])->save();
        $cat = DB::table('chat_categories as c')->join('chat_channels as ch', 'ch.id', '=', 'c.channel_id')->where('ch.slug', 'support')->value('c.id');
        $title = 'Nummer '.Str::random(6);
        $this->actingAs($u)->post('/chat/support/items', ['title' => $title, 'body' => 'Test', 'category_id' => $cat])->assertRedirect();

        $t = DB::table('chat_messages')->where('title', $title)->first();
        $this->assertSame(now()->format('Y'), substr((string) $t->number, 0, 4));
        $no = '#'.$t->number;
        $this->actingAs($u)->get('/chat/support')->assertSee($no);
        $this->actingAs($u)->get("/chat/items/{$t->id}")->assertSee($no);
        $this->actingAs($u)->get('/chat/support/tickets?q='.urlencode($no))->assertSee($title)->assertSee($no);
    }
}
