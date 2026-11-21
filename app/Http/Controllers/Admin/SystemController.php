<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Backup;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Administration → System (admin.system): Version und Umgebung, Verbindungen, Wartungsmodus, Backups,
 * Einstellungen (admin.settings) und Design (admin.design).
 */
class SystemController extends Controller
{
    public function index(): View
    {
        Gate::authorize('admin.system');
        $checks = [];
        foreach (['mysql' => 'Datenbank', 'kool' => 'kOOL-Datenbank'] as $conn => $label) {
            try {
                $v = DB::connection($conn)->selectOne('select version() v')->v;
                $checks[] = ['label' => $label, 'ok' => true, 'info' => $v];
            } catch (Throwable $e) {
                $checks[] = ['label' => $label, 'ok' => false, 'info' => mb_substr($e->getMessage(), 0, 160)];
            }
        }

        return view('admin.system', [
            'version' => config('easychurch.version'),
            'schema' => DB::table('migrations')->orderByDesc('id')->value('migration'),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'checks' => $checks,
            'maintenance' => Settings::maintenance(),
            'backups' => Backup::list(),
        ]);
    }

    public function maintenance(Request $request): RedirectResponse
    {
        Gate::authorize('admin.system');
        $data = $request->validate(['active' => ['required', 'boolean'], 'text' => ['nullable', 'string', 'max:500']]);
        Settings::set(Settings::CORE, 'maintenance_text', (string) ($data['text'] ?? ''));
        Settings::set(Settings::CORE, 'maintenance', (bool) $data['active']);

        return back()->with('status', $data['active'] ? 'Wartungsmodus eingeschaltet.' : 'Wartungsmodus ausgeschaltet.');
    }

    public function backup(): RedirectResponse
    {
        Gate::authorize('admin.system');
        @set_time_limit(600);
        $name = Backup::create('manual');
        Audit::log('system', null, 'backup', ['file' => ['from' => null, 'to' => $name]]);

        return back()->with('status', "Backup erstellt: {$name}");
    }

    public function download(string $name): BinaryFileResponse
    {
        Gate::authorize('admin.system');
        $path = Backup::path($name);
        abort_if(! $path, 404);
        Audit::log('system', null, 'exported', ['file' => ['from' => null, 'to' => basename($path)]]);

        return response()->download($path);
    }

    public function settings(): View
    {
        Gate::authorize('admin.settings');

        return view('admin.settings', [
            'name' => Settings::congregationName(), 'address' => (string) Settings::get(Settings::CORE, 'congregation_address', ''),
            'cnfName' => config('easychurch.site_name'),
            'kool' => config('database.connections.kool.host'),
            'db' => config('database.connections.mysql.database'),
            'resetOnDeploy' => config('easychurch.reset_on_deploy'),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        Gate::authorize('admin.settings');
        $name = trim($request->validate(['congregation_name' => ['required', 'string', 'max:100']])['congregation_name']);
        Settings::set(Settings::CORE, 'congregation_name', $name);
        Settings::set(Settings::CORE, 'congregation_address', mb_substr(trim((string) $request->input('congregation_address')), 0, 200));

        return back()->with('status', 'Gespeichert.');
    }
}
