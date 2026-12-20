<?php

namespace App\Http\Controllers;

use App\Support\Help;
use Illuminate\Http\Request;

/** Hilfe für Anwender: ganze Hilfe (/help) und ein Thema im Fenster (/help/{topic}). */
class HelpController extends Controller
{
    public function index(Request $request)
    {
        return view('help.index', ['areas' => Help::grouped($request->user()), 'current' => (string) $request->query('t', '')]);
    }

    public function show(string $topic)
    {
        $t = Help::topic($topic);
        abort_unless($t, 404);

        return view('help.topic', ['t' => $t, 'modal' => true]);
    }
}
