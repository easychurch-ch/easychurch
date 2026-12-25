<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ScheduledTasks;
use Illuminate\Http\Response;

/** Anstoss der geplanten Aufgaben über die geheime Adresse, z. B. aus dem Aufgabenplaner der Synology. Antwortet ohne Einzelheiten. */
class CronController extends Controller
{
    public function __invoke(string $token): Response
    {
        abort_unless(ScheduledTasks::validToken($token), 404);
        $tasks = ScheduledTasks::tasks();
        $lines = ['OK, der Anstoss ist angekommen.'];
        foreach (ScheduledTasks::tick('url') as $key => $ok) {
            $lines[] = $tasks[$key]['title'].': '.($ok ? 'erledigt' : 'fehlgeschlagen');
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
