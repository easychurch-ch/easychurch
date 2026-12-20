<?php

namespace App\Http\Controllers;

use App\Support\Synology;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Rahmen-Seite /synology/<dienst>: Kopf und Menü von easychurch, darin der Dienst der Synology (iframe).
 * Die Anmeldung dort läuft über dasselbe SSO. Die Synology muss das Einbetten erlauben (DSM → Systemsteuerung → Sicherheit).
 */
class SynologyController extends Controller
{
    public function show(Request $request, string $service): View
    {
        abort_unless(isset(Synology::SERVICES[$service]) && in_array($service, Synology::selected(), true) && Synology::availableFor($request->user()), 404);
        abort_if($request->user()->isVisitor(), 403);

        return view('synology.show', ['label' => Synology::SERVICES[$service][0], 'src' => Synology::url($service)]);
    }
}
