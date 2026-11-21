<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\FactoryReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Administration → Werkreset (nur Stufe Admin): System auf den Zustand nach der ersten Einrichtung zurücksetzen.
 * Die Datenbank ganz löschen (Einrichtung von null) geht nur auf der Konsole: `php artisan easychurch:factory-reset --drop`.
 */
class FactoryResetController extends Controller
{
    public function index(): View
    {
        return view('admin.reset', ['confirmWord' => FactoryReset::CONFIRM_WORD]);
    }

    public function run(Request $request): RedirectResponse
    {
        $data = $request->validate(['keep_settings' => ['nullable', 'boolean'], 'confirm' => ['required', 'string']], ['confirm.required' => 'Zur Bestätigung bitte „'.FactoryReset::CONFIRM_WORD.'“ eintippen.']);
        if (trim($data['confirm']) !== FactoryReset::CONFIRM_WORD) {
            return back()->withErrors(['confirm' => 'Zur Bestätigung bitte „'.FactoryReset::CONFIRM_WORD.'“ eintippen.']);
        }

        @set_time_limit(600);
        $r = FactoryReset::clear((bool) ($data['keep_settings'] ?? true));

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', "System zurückgesetzt ({$r['rows']} Zeilen entfernt, Backup: {$r['backup']}). Bitte neu anmelden.");
    }
}
