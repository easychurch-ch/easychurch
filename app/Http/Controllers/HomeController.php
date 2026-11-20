<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Portal-Startseite (Gerüst): Begrüssung und Kennzahlen. */
class HomeController extends Controller
{
    public function __invoke(): View
    {
        return view('home', [
            'people' => DB::table('people_persons')->whereNull('deleted_at')->count(),
            'households' => DB::table('people_households')->whereNull('deleted_at')->count(),
        ]);
    }
}
