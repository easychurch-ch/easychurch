<?php

namespace App\Http\Controllers;

use App\Support\CustomMenu;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Rahmen-Seite /seiten/<menüpunkt>/<tab>: eigene Menüpunkte (Darstellung → Menü), die Seite eingebettet im Rahmen von easychurch. */
class LinkPageController extends Controller
{
    public function show(Request $request, string $item, ?string $tab = null): View
    {
        $i = CustomMenu::find($item);
        abort_unless($i && CustomMenu::canView($request->user(), $i), 404);
        $t = $tab === null ? $i['tabs'][0] : (collect($i['tabs'])->firstWhere('id', $tab) ?? abort(404));

        return view('links.show', ['item' => $i, 'tab' => $t]);
    }
}
