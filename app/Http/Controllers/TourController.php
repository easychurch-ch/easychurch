<?php

namespace App\Http\Controllers;

use App\Support\Tour;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Tutorial durch das Portal: merkt sich, dass die Person es beendet oder übersprungen hat. */
class TourController extends Controller
{
    public function seen(Request $request): Response
    {
        Tour::markSeen($request->user());

        return response()->noContent();
    }
}
