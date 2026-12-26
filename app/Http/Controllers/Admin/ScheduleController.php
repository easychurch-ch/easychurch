<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\ScheduledTasks;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Administration → System → Geplante Aufgaben. Ansehen wie die übrigen Seiten des Systems; Adresse, Meldungen und Knöpfe nur mit admin.system. */
class ScheduleController extends Controller
{
    private const PHP = 'sudo -u http php'.PHP_MAJOR_VERSION.PHP_MINOR_VERSION;

    public function index(): View
    {
        $edit = AdminAccess::view('admin.system');

        return view('admin.schedule', [
            'edit' => $edit, 'tasks' => ScheduledTasks::all(), 'trigger' => ScheduledTasks::trigger(), 'unmanaged' => ScheduledTasks::unmanaged(),
            'url' => $edit ? ScheduledTasks::url() : null,
            // Im Aufgabenplaner der Synology fehlt «http» in der Auswahl: als root starten, sudo wechselt den Benutzer
            'command' => $edit ? 'cd '.base_path().' && '.self::PHP.' artisan schedule:run' : null,
            'php' => self::PHP,
        ]);
    }

    public function run(string $key): RedirectResponse
    {
        Gate::authorize('admin.system');
        $task = ScheduledTasks::tasks()[$key] ?? null;
        abort_unless($task && ! $task['on_time_only'], 404);
        $title = $task['title'];
        $ok = ScheduledTasks::runNow($key);
        if ($ok === null) {
            return back()->with('error', "«{$title}» läuft gerade.");
        }
        Audit::log('scheduled_task', $key, 'started');

        return $ok ? back()->with('status', "«{$title}» ist erledigt.") : back()->with('error', "«{$title}» ist fehlgeschlagen. Der Grund steht bei der Aufgabe.");
    }

    /** Neue geheime Adresse; die alte gilt sofort nicht mehr. */
    public function renew(): RedirectResponse
    {
        Gate::authorize('admin.system');
        ScheduledTasks::newToken();

        return redirect()->to(route('admin.schedule').'#einrichten')->with('status', 'Neue Adresse erstellt. Bitte im Aufgabenplaner eintragen, die alte gilt nicht mehr.');
    }
}
