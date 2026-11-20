<?php

/*
 * Datums-Helfer wie im Prototyp (legacy/src/helpers.php), damit die Vorlagen gleich aussehen.
 * Zeitzone: config('app.timezone') (Europe/Zurich).
 */

use Illuminate\Support\Carbon;

const EC_WEEKDAYS = ['Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag'];
const EC_WEEKDAYS_SHORT = ['So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa'];
const EC_MONTHS = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

if (! function_exists('dt')) {
    function dt(string|DateTimeInterface $d): Carbon
    {
        return $d instanceof DateTimeInterface ? Carbon::instance($d) : Carbon::parse($d);
    }

    /** „Freitag, 20. November 2026“ */
    function date_long(string|DateTimeInterface $d): string
    {
        $d = dt($d);

        return EC_WEEKDAYS[$d->dayOfWeek].', '.$d->format('j').'. '.EC_MONTHS[$d->month].' '.$d->format('Y');
    }

    /** „November 2026“ */
    function month_label(string|DateTimeInterface $d): string
    {
        $d = dt($d);

        return EC_MONTHS[$d->month].' '.$d->format('Y');
    }

    /** „Fr, 20.11.2026“ */
    function date_short(string|DateTimeInterface $d): string
    {
        $d = dt($d);

        return EC_WEEKDAYS_SHORT[$d->dayOfWeek].', '.$d->format('d.m.Y');
    }

    /** „19:30 – 21:00“ oder „ganztägig“ */
    function time_range(object|array $ev): string
    {
        $ev = (object) $ev;
        if (! empty($ev->all_day)) {
            return 'ganztägig';
        }
        $s = dt($ev->starts_at);
        $e = ! empty($ev->ends_at) ? dt($ev->ends_at) : null;
        if (! $e || $e->equalTo($s)) {
            return $s->format('H:i');
        }

        return $s->format('H:i').' – '.($e->isSameDay($s) ? $e->format('H:i') : $e->format('d.m. H:i'));
    }

    /** Monat aus ?m=JJJJ-MM (sonst aktueller Monat), erster Tag. */
    function month_from_query(?string $m): Carbon
    {
        return is_string($m) && preg_match('/^\d{4}-\d{2}$/', $m) ? Carbon::parse($m.'-01')->startOfDay() : today()->startOfMonth();
    }
}
