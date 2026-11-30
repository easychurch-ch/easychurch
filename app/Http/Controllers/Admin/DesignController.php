<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Design;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Administration → Design (admin.design): Markenfarben und Schrift der Instanz. */
class DesignController extends Controller
{
    public function index(): View
    {
        \App\Support\AdminAccess::view('admin.design');

        return view('admin.design', ['design' => Design::current()]);
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize('admin.design');
        if ($request->filled('preset')) {
            $p = Design::PRESETS[$request->input('preset')] ?? abort(422);
            $data = ['dark' => $p['dark'], 'mid' => $p['mid'], 'light' => $p['light'], 'font' => Design::current()['font']];
        } else {
            $hex = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];
            $data = $request->validate(['dark' => $hex, 'mid' => $hex, 'light' => $hex, 'font' => ['required', Rule::in(array_keys(Design::FONTS))]]);
        }
        Settings::set(Settings::DESIGN, 'brand', array_map(fn ($v) => strtolower($v), $data));

        return back()->with('status', 'Design gespeichert.');
    }
}
