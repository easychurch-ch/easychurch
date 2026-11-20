<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminLists;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Protokoll: Manager lesen (admin.audit), Sysadmins lesen und legen die Aufbewahrung fest (admin.system). */
class AuditController extends Controller
{
    public const RETENTION = [0, 90, 180, 365, 730, 1825, 3650];

    public function index(Request $request): View
    {
        abort_unless(Gate::any(['admin.audit', 'admin.system']), 403);
        $def = AdminLists::audit();
        $list = new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
        $days = Settings::auditRetentionDays();

        return view('admin.audit', [
            'list' => $list,
            'result' => $list->page(),
            'days' => $days,
            'system' => Gate::allows('admin.system'),
            'total' => DB::table('core_audit_log')->count(),
            'oldest' => DB::table('core_audit_log')->min('created_at'),
            'affected' => $days > 0 ? DB::table('core_audit_log')->where('created_at', '<', now()->subDays($days))->count() : 0,
            'options' => array_values(array_unique([...self::RETENTION, $days])),
        ]);
    }

    public function retention(Request $request): RedirectResponse
    {
        Gate::authorize('admin.system');
        $days = (int) $request->validate(['days' => ['required', 'integer', function ($a, $v, $fail) {
            if ((int) $v !== 0 && ((int) $v < 30 || (int) $v > 3650)) {
                $fail('0 (unbegrenzt) oder 30 bis 3650 Tage.');
            }
        }]])['days'];
        Settings::set(Settings::CORE, 'audit_retention_days', $days);

        return back()->with('status', 'Gespeichert.');
    }
}
