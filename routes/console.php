<?php

use Illuminate\Support\Facades\Schedule;

/*
 * Geplante Aufgaben. Ausführen mit `php artisan schedule:work` (lokal) bzw. einem Cron-Eintrag
 * `* * * * * php artisan schedule:run` (Server/Container).
 */
Schedule::command('easychurch:backup nightly')->dailyAt('02:30');
Schedule::command('audit:prune')->dailyAt('03:00');
Schedule::command('easychurch:update-check')->dailyAt('04:00');
Schedule::command('easychurch:plugin-check')->dailyAt('04:10');
Schedule::command('easychurch:synology-users')->dailyAt('04:20');
Schedule::command('easychurch:library-check')->dailyAt('04:30');
Schedule::command('easychurch:notify-messages')->everyMinute()->withoutOverlapping();
