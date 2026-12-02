<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Identität eines Benutzers annehmen und wieder zurückgeben (nur Administratoren). */
class ImpersonationController extends Controller
{
    public function start(Request $request, string $id): RedirectResponse
    {
        $admin = $request->user();
        $target = User::findOrFail($id);
        if ($reason = Impersonation::blockedReason($admin, $target)) {
            abort(403, $reason);
        }
        Impersonation::start($request, $admin, $target);

        return redirect()->route('home')->with('status', "Du bist jetzt als {$target->name} angemeldet und hast genau dessen Rechte.");
    }

    public function stop(Request $request): RedirectResponse
    {
        abort_unless(Impersonation::active(), 404);
        $admin = Impersonation::stop($request);

        return $admin
            ? redirect()->route('admin.users')->with('status', 'Du bist wieder mit deinem eigenen Konto angemeldet.')
            : redirect()->route('login');
    }
}
