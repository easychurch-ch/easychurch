<?php

namespace App\Http\Controllers\People;

use App\Http\Controllers\Controller;
use App\Support\ContactRequests;
use App\Support\Todos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Kontaktanfragen für Personen ohne Konto: Das Sekretariat (Recht people.contact.approve) gibt E-Mail und Handy frei oder lehnt ab. */
class ContactRequestController extends Controller
{
    public function index(): View
    {
        Gate::authorize('people.contact.approve');

        return view('people.contact-requests', ['rows' => ContactRequests::pendingOffice()]);
    }

    public function decide(Request $request, string $id, string $decision): RedirectResponse
    {
        Gate::authorize('people.contact.approve');
        $ok = ContactRequests::decideOffice($request->user(), $id, $decision);
        Todos::flush();

        return back()->with('status', ! $ok ? 'Die Anfrage ist schon entschieden.' : ($decision === 'approve' ? 'Freigegeben.' : 'Abgelehnt.'));
    }
}
