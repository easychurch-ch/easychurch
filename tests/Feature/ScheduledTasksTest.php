<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Permissions;
use App\Support\ScheduledTasks;
use App\Support\Settings;
use App\Support\Todos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Administration → System → Geplante Aufgaben: Anstoss, Zeitplan, Überwachung. */
class ScheduledTasksTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('core_scheduled_tasks')->delete();
        DB::table('core_schedule_triggers')->delete();
        DB::table('core_settings')->where('key', 'cron_token')->delete();
        Settings::flush();
        Permissions::flush();
        Todos::flush();
        $this->travelTo('2027-03-10 12:00:30');
    }

    private function user(string $tier = 'admin'): User
    {
        $u = new User;
        $u->forceFill(['username' => 'plan-'.Str::random(8), 'name' => 'Paula Plan', 'tier' => $tier, 'level' => 'employee'])->save();

        return $u;
    }

    /** Befehle nicht wirklich ausführen. @param array<string, int|\Throwable> $results */
    private function fakeCommands(array $results = [], string $output = 'Gut.'): void
    {
        Artisan::shouldReceive('call')->andReturnUsing(function (string $command) use ($results) {
            $r = $results[$command] ?? 0;

            return $r instanceof \Throwable ? throw $r : $r;
        });
        Artisan::shouldReceive('output')->andReturn($output);
    }

    private function task(string $key): array
    {
        return collect(ScheduledTasks::all())->firstWhere('key', $key);
    }

    private function todo(User $u): ?array
    {
        Todos::flush();

        return Todos::forRoute($u, 'admin.schedule');
    }

    public function test_alle_befehle_gibt_es(): void
    {
        foreach (ScheduledTasks::TASKS as [$command]) {
            $this->assertArrayHasKey(strtok($command, ' '), Artisan::all());
        }
    }

    public function test_faelliges_laeuft_einmal_und_verpasstes_wird_nachgeholt(): void
    {
        $this->fakeCommands();
        $this->assertSame([], ScheduledTasks::tick('cli'), 'der erste Anstoss legt nur den Zeitplan an');
        $this->travelTo('2027-03-10 12:01:00');
        $this->assertSame(['messages' => true], ScheduledTasks::tick('cli'));
        $this->assertSame([], ScheduledTasks::tick('url'), 'gleichzeitiger zweiter Anstoss');

        $this->travelTo('2027-03-12 08:17:00');   // zwei Nächte verpasst: jede Aufgabe einmal nachholen
        $this->assertSame(array_keys(ScheduledTasks::TASKS), array_keys(ScheduledTasks::tick('url')));
        $this->assertSame('2027-03-13 02:30', $this->task('backup')['next']->format('Y-m-d H:i'));
        $this->assertSame(['ok', 'url', 'Gut.'], [$this->task('backup')['state'], $this->task('backup')['source'], $this->task('backup')['message']]);
    }

    public function test_fehler_und_abbruch(): void
    {
        $admin = $this->user();
        $this->fakeCommands(['easychurch:update-check' => 1, 'easychurch:backup nightly' => new \RuntimeException('Passwort geheim')]);
        ScheduledTasks::tick('cli');
        $this->travelTo('2027-03-11 05:00');
        $done = ScheduledTasks::tick('cli');
        $this->assertSame([false, false, true], [$done['backup'], $done['update'], $done['libraries']], 'ein Fehler hält die übrigen nicht auf');
        $this->assertStringNotContainsString('geheim', $this->task('backup')['message']);
        $this->travel(1)->minutes();
        ScheduledTasks::tick('cli');   // Anstoss kommt wieder jede Minute
        $this->assertSame([2, 'orange'], [$this->todo($admin)['count'], $this->todo($admin)['level']]);

        // Server mitten in der Aufgabe abgeschaltet
        DB::table('core_scheduled_tasks')->where('key', 'audit')->update(['status' => 'running', 'locked_until' => now()->addMinutes(5)]);
        $this->assertSame('running', $this->task('audit')['state']);
        $this->assertNull(ScheduledTasks::runNow('audit'));
        $this->travel(6)->minutes();
        $this->assertSame('aborted', $this->task('audit')['state']);
        $this->assertTrue(ScheduledTasks::runNow('audit'));
    }

    public function test_ampel_zum_anstoss(): void
    {
        $this->fakeCommands();
        $admin = $this->user();
        $this->assertSame(['never', 'red'], [ScheduledTasks::trigger()['state'], $this->todo($admin)['level']]);
        $this->assertNull($this->todo($this->user('staff')));

        ScheduledTasks::tick('cli');
        $this->travel(1)->minutes();
        ScheduledTasks::tick('cli');
        $this->assertSame(['ok', 1], [ScheduledTasks::trigger()['state'], ScheduledTasks::trigger()['minutes']]);
        $this->assertNull($this->todo($admin));

        $this->travel(61)->minutes();
        $this->assertSame(['lost', 'red'], [ScheduledTasks::trigger()['state'], $this->todo($admin)['level']]);
        ScheduledTasks::tick('url');
        $this->travel(30)->minutes();
        ScheduledTasks::tick('url');
        $this->assertSame(['rare', 'orange'], [ScheduledTasks::trigger()['state'], $this->todo($admin)['level']]);
    }

    public function test_ampel_der_karten(): void
    {
        $this->fakeCommands(['audit:prune' => 1]);
        $lights = fn () => array_column(ScheduledTasks::all(), 'light', 'key');
        $this->assertSame(['stopped'], array_values(array_unique($lights())), 'ohne Anstoss ist alles rot');
        $this->actingAs($this->user())->get('/admin/schedule')->assertSee('läuft nicht')->assertDontSee('wartet auf den ersten Lauf');

        ScheduledTasks::tick('url');
        $this->travel(1)->minutes();
        ScheduledTasks::tick('url');
        $this->assertSame(['ok', 'waiting'], [$lights()['messages'], $lights()['backup']]);

        $this->travelTo('2027-03-11 05:00');
        $this->assertSame('stopped', $lights()['messages'], 'der Anstoss blieb aus, auch was schon lief, ist rot');
        ScheduledTasks::tick('url');
        $this->travel(1)->minutes();
        ScheduledTasks::tick('url');
        $this->assertSame(['ok', 'ok', 'failed'], [$lights()['messages'], $lights()['backup'], $lights()['audit']]);

        $this->travel(30)->minutes();
        ScheduledTasks::tick('url');
        $this->assertSame(['rare', 'ok'], [$lights()['messages'], $lights()['backup']], 'zu selten nur für häufige Aufgaben');

        $before = ScheduledTasks::failures();
        DB::table('core_scheduled_tasks')->where('key', 'backup')->update(['next_at' => now()->subHours(2)]);
        $this->assertSame(['overdue', $before + 1], [$lights()['backup'], ScheduledTasks::failures()]);
    }

    public function test_adresse(): void
    {
        $this->fakeCommands();
        $this->get('/api/cron/'.str_repeat('a', 40))->assertNotFound();
        $this->assertSame('never', ScheduledTasks::trigger()['state']);

        $url = ScheduledTasks::url();
        $this->assertSame($url, ScheduledTasks::url());
        $this->get($url)->assertOk()->assertSee('OK, der Anstoss ist angekommen.');
        $this->travel(1)->minutes();
        $this->get($url)->assertOk()->assertSee('E-Mails zu neuen Nachrichten: erledigt')->assertDontSee('Gut.');
        $token = basename($url);
        $this->assertStringNotContainsString($token, (string) DB::table('core_settings')->where('key', 'cron_token')->value('value'));
        $this->assertStringNotContainsString($token, DB::table('core_audit_log')->orderByDesc('id')->limit(5)->pluck('diff')->implode(' '));

        $this->actingAs($this->user())->post('/admin/schedule/renew')->assertRedirect();
        $this->get($url)->assertNotFound();
        $this->get(ScheduledTasks::url())->assertOk();
    }

    public function test_seite_und_rechte(): void
    {
        $this->fakeCommands(output: 'Meldung für Admins');
        $this->actingAs($this->user())->post('/admin/schedule/backup/run')->assertSessionHas('status');
        $this->get('/admin/schedule')->assertOk()->assertSee('Der Anstoss kam noch nie')->assertSee(ScheduledTasks::url())->assertSee('Meldung für Admins')->assertSee('(von Hand)')->assertSee('sudo -u http php');
        $this->post('/admin/schedule/gibtsnicht/run')->assertNotFound();

        $this->actingAs($this->user('staff'));
        $this->post('/admin/schedule/backup/run')->assertForbidden();
        $this->post('/admin/schedule/renew')->assertForbidden();
        DB::table('core_level_grants')->insertOrIgnore(['level' => 'employee', 'key' => 'menu.admin.schedule']);
        Permissions::flush();
        $this->get('/admin/schedule')->assertOk()->assertSee('Backup der Datenbank')->assertDontSee(basename(ScheduledTasks::url()))->assertDontSee('Meldung für Admins')->assertDontSee('Jetzt ausführen')->assertDontSee('sudo -u http');
    }
}
