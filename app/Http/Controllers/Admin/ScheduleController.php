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
    public function index(): View
    {
        $edit = AdminAccess::view('admin.system');

        return view('admin.schedule', [
            'edit' => $edit, 'tasks' => ScheduledTasks::all(), 'trigger' => ScheduledTasks::trigger(), 'plugins' => ScheduledTasks::pluginJobs(),
            'url' => $edit ? ScheduledTasks::url() : null,
            'command' => $edit ? 'cd '.base_path().' && php'.PHP_MAJOR_VERSION.PHP_MINOR_VERSION.' artisan schedule:run' : null,
        ]);
    }

    public function run(string $key): RedirectResponse
    {
        Gate::authorize('admin.system');
        abort_unless(isset(ScheduledTasks::TASKS[$key]), 404);
        $title = ScheduledTasks::TASKS[$key][3];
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
