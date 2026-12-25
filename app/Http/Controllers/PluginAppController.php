<?php

namespace App\Http\Controllers;

use App\Support\Plugins\Manifest;
use App\Support\Plugins\Plugins;
use App\Support\Plugins\Ticket;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Rahmen-Seite /apps/<id>/<pfad>: Kopf und Menü von easychurch, darin das Plugin über die volle Breite (iframe, gleiche Domain).
 * Beim Öffnen geht ein frisches Start-Ticket mit (ec_ticket), dazu der gewünschte Pfad im Plugin (ec_path).
 * ?window=1 öffnet das Plugin ohne Rahmen im ganzen Fenster (z. B. zum Drucken).
 */
class PluginAppController extends Controller
{
    public function show(Request $request, string $id, string $path = ''): View|RedirectResponse
    {
        $p = Plugins::find($id);
        abort_unless($p && $p->active, 404);
        abort_unless(Plugins::canView($p, $request->user()), 403);
        abort_unless($path === '' || Manifest::relativePath($path), 404);
        Plugins::refreshAddress($p);
        $src = Plugins::entryUrl($p, ['ec_ticket' => Ticket::issue($p, $request->user()), 'ec_path' => $path]);
        if ($request->boolean('window')) {
            return redirect()->away($src);
        }

        return view('apps.show', ['p' => $p, 'src' => $src, 'path' => $path]);
    }
}
