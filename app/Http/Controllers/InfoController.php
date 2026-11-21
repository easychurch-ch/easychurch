<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Admin\PageController;
use App\Modules\Portal\PortalLists;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Infoseite im Portal (/info/{slug}): nur veröffentlichte, für die Stufe der Person sichtbare Seiten. */
class InfoController extends Controller
{
    public function show(string $slug): View
    {
        $user = auth()->user();
        $page = DB::table('portal_pages')->where('slug', $slug)->where('published', true)->whereIn('visibility', PortalLists::visibleFor($user))->first();
        abort_if($page === null, 404);

        return view('info.show', ['page' => $page, 'html' => PageController::markdown((string) $page->content_markdown), 'others' => PortalLists::pagesFor($user)]);
    }
}
