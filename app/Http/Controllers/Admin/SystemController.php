<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Backup;
use App\Support\Settings;
use App\Support\UpdateCheck;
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
            'update' => UpdateCheck::state(),
            'updateAvailable' => UpdateCheck::available(),
            'updateRepo' => UpdateCheck::repo(),
            'schema' => DB::table('migrations')->orderByDesc('id')->value('migration'),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'checks' => $checks,
            'maintenance' => Settings::maintenance(),
            'backups' => Backup::list(),
        ]);
    }

    public function updateCheck(): RedirectResponse
    {
        Gate::authorize('admin.system');
        $s = UpdateCheck::refresh();
        if ($s['error']) {
            return back()->with('error', $s['error']);
        }

        return back()->with('status', UpdateCheck::available() ? 'Neue Version '.$s['version'].' verfügbar.' : 'Auf dem neuesten Stand.');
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
            'name' => Settings::congregationName(), 'address' => (string) Settings::get(Settings::CORE, 'congregation_address', ''), 'website' => (string) Settings::get(Settings::CORE, 'public_website', ''),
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
        $request->validate(['public_website' => ['nullable', 'url:http,https', 'max:255']], ['public_website.url' => 'Bitte eine gültige Adresse mit http:// oder https:// angeben.']);
        Settings::set(Settings::CORE, 'public_website', trim((string) $request->input('public_website')));
        Settings::set(Settings::CORE, 'congregation_address', mb_substr(trim((string) $request->input('congregation_address')), 0, 200));

        return back()->with('status', 'Gespeichert.');
    }

    /** Eigenes Logo hochladen (SVG, PNG, WebP, JPG; höchstens 1 MB). SVG mit aktiven Inhalten wird abgelehnt. */
    public function saveLogo(Request $request): RedirectResponse
    {
        Gate::authorize('admin.settings');
        $request->validate(['logo' => ['required', 'file', 'max:1024', 'mimes:svg,png,webp,jpg,jpeg']], ['logo.required' => 'Bitte eine Datei wählen.', 'logo.max' => 'Das Logo darf höchstens 1 MB gross sein.', 'logo.mimes' => 'Erlaubt sind SVG, PNG, WebP und JPG.']);
        $file = $request->file('logo');
        $ext = strtolower($file->getClientOriginalExtension());
        if ($ext === 'svg') {
            $svg = (string) file_get_contents($file->getRealPath());
            if (! preg_match('/<svg\b/i', $svg) || preg_match('/<script|<foreignObject|<iframe|<object|<embed|\son[a-z]+\s*=|javascript:|data:text\/html|<!ENTITY/i', $svg)) {
                return back()->withErrors(['logo' => 'Dieses SVG enthält aktive oder unzulässige Inhalte und wurde abgelehnt.']);
            }
        } elseif (@getimagesize($file->getRealPath()) === false) {
            return back()->withErrors(['logo' => 'Die Datei ist kein gültiges Bild.']);
        }
        $dir = public_path('uploads');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $name = 'logo-'.bin2hex(random_bytes(5)).'.'.$ext;
        $file->move($dir, $name);
        $old = (string) Settings::get(Settings::CORE, 'logo', '');
        Settings::set(Settings::CORE, 'logo', $name);
        if ($old !== '' && is_file($dir.'/'.$old)) {
            unlink($dir.'/'.$old);
        }

        return back()->with('status', 'Logo gespeichert.');
    }

    public function resetLogo(): RedirectResponse
    {
        Gate::authorize('admin.settings');
        $old = (string) Settings::get(Settings::CORE, 'logo', '');
        Settings::set(Settings::CORE, 'logo', null);
        if ($old !== '' && is_file(public_path('uploads/'.$old))) {
            unlink(public_path('uploads/'.$old));
        }

        return back()->with('status', 'Standard-Logo (easychurch) wird verwendet.');
    }
}
