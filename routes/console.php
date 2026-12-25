<?php

use App\Support\ScheduledTasks;
use Illuminate\Support\Facades\Schedule;

/*
 * Was wann läuft, steht in App\Support\ScheduledTasks::TASKS (Administration → System → Geplante Aufgaben).
 * Anstoss: `* * * * * php artisan schedule:run`, lokal `php artisan schedule:work`, oder über die Adresse /api/cron/….
 * Bewusst im selben Prozess statt mit Schedule::command: So braucht es kein proc_open.
 */
Schedule::call(fn () => ScheduledTasks::tick('cli'))->name('easychurch')->everyMinute();
