<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Backup;
use App\Support\MailSettings;
use App\Support\Settings;
use App\Support\UpdateCheck;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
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
        \App\Support\AdminAccess::view('admin.system');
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

    /**
     * «Jetzt aktualisieren»: lädt den Updater des neuesten Releases von GitHub in den Projektordner, legt ein Einmal-Token ab und leitet hinein.
     * Der Updater selbst sichert, tauscht die Dateien aus, migriert und löscht sich am Ende. Dafür muss der Webserver im Projektordner schreiben dürfen.
     */
    public function updateInstall(Request $request): RedirectResponse
    {
        Gate::authorize('admin.system');
        $a = UpdateCheck::available();
        if (! $a || ! $a['updater']) {
            return back()->with('error', 'Keine neuere Version mit Updater gefunden. Bitte zuerst «Jetzt prüfen». Sonst bleibt der manuelle Weg (Datei easychurch-updater.php vom Release).');
        }
        $dir = rtrim((string) (config('easychurch.updater_dir') ?: base_path()), '/\\');
        if (! is_dir($dir) || ! is_writable($dir)) {
            return back()->with('error', 'Der Ordner '.$dir.' ist für den Webserver nicht beschreibbar. Bitte die Datei easychurch-updater.php von Hand ablegen (siehe unten).');
        }
        try {
            $req = \Illuminate\Support\Facades\Http::timeout(30)->withHeaders(['User-Agent' => 'easychurch-update', 'Accept' => 'application/octet-stream']);
            if ($token = trim((string) config('easychurch.update_token'))) {
                $req = $req->withToken($token);
            }
            $res = $req->get($a['updater']);
            if ($token && in_array($res->status(), [401, 403, 404], true)) {
                // Öffentliches Repository: ohne (abgelaufenen oder fremden) Token nochmals
                $res = \Illuminate\Support\Facades\Http::timeout(30)->withHeaders(['User-Agent' => 'easychurch-update', 'Accept' => 'application/octet-stream'])->get($a['updater']);
            }
        } catch (\Throwable $e) {
            return back()->with('error', 'Der Updater konnte nicht geladen werden: '.mb_substr($e->getMessage(), 0, 160));
        }
        $code = $res->body();
        if (! $res->ok() || strlen($code) < 2000 || strlen($code) > 2_000_000 || ! str_starts_with($code, '<?php') || ! str_contains($code, "const EC_TOOL = 'Updater'")) {
            return back()->with('error', 'Die geladene Datei ist kein gültiger Updater (Status '.$res->status().'). Bitte den manuellen Weg benutzen.');
        }
        $auto = bin2hex(random_bytes(20));
        $key = bin2hex(random_bytes(12));
        $ok = file_put_contents($dir.'/easychurch-updater.php', $code) !== false
            && file_put_contents($dir.'/easychurch-updater.key.php', "<?php /* easychurch Updater-Schlüssel */\nreturn '{$key}';\n") !== false
            && file_put_contents($dir.'/easychurch-updater.auto.php', "<?php\nreturn ['hash' => '".hash('sha256', $auto)."', 'exp' => ".(time() + 300)."];\n") !== false;
        if (! $ok) {
            return back()->with('error', 'Die Dateien konnten nicht geschrieben werden. Bitte den manuellen Weg benutzen.');
        }
        Audit::log('system', null, 'update_started', ['version' => ['from' => UpdateCheck::installed(), 'to' => $a['version']]]);

        return redirect()->away(rtrim(url('/'), '/').'/easychurch-updater.php?auto='.$auto);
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
        \App\Support\AdminAccess::view('admin.settings');

        return view('admin.settings', [
            'name' => Settings::congregationName(), 'address' => (string) Settings::get(Settings::CORE, 'congregation_address', ''), 'website' => (string) Settings::get(Settings::CORE, 'public_website', ''),
            'cnfName' => config('easychurch.site_name'),
            'kool' => config('database.connections.kool.host'),
            'db' => config('database.connections.mysql.database'),
            'resetOnDeploy' => config('easychurch.reset_on_deploy'),
            'requestMinLevel' => \App\Support\ContactRequests::minLevel(),
            'mail' => request()->user()->tier === 'admin' ? MailSettings::form() : null,
            'mailConfigured' => MailSettings::configured(),
        ]);
    }

    /** E-Mail-Versand speichern (nur Administratoren: Zugangsdaten). */
    public function saveMail(Request $request): RedirectResponse
    {
        abort_unless($request->user()->tier === 'admin', 403);
        $d = $request->validate([
            'host' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9.\-]+$/'], 'port' => ['required', 'integer', 'between:1,65535'], 'encryption' => ['required', 'in:tls,ssl'],
            'username' => ['nullable', 'string', 'max:190'], 'password' => ['nullable', 'string', 'max:500'],
            'from_address' => ['nullable', 'required_with:host', 'email', 'max:190'], 'from_name' => ['nullable', 'string', 'max:100'],
            'test_mode' => ['nullable', 'boolean'], 'test_address' => ['nullable', 'required_if:test_mode,1', 'email', 'max:190'],
        ], ['test_address.required_if' => 'Bitte eine Testadresse angeben.', 'test_address.email' => 'Bitte eine gültige Testadresse angeben.', 'host.regex' => 'Nur den Servernamen angeben, z. B. smtp.beispiel.ch (ohne https://).', 'from_address.required_with' => 'Bitte eine Absenderadresse angeben.', 'from_address.email' => 'Bitte eine gültige Absenderadresse angeben.']);
        MailSettings::save($d);

        return back()->with('status', ($d['host'] ?? '') === '' ? 'Gespeichert. Ohne Server gelten die Werte der .env.' : 'E-Mail-Versand gespeichert. Bitte eine Testmail senden.');
    }

    /** Testmail mit den gespeicherten Einstellungen. */
    public function testMail(Request $request): RedirectResponse
    {
        abort_unless($request->user()->tier === 'admin', 403);
        $to = $request->validate(['to' => ['required', 'email', 'max:190']], ['to.*' => 'Bitte eine gültige Empfängeradresse angeben.'])['to'];
        MailSettings::apply();
        if (! MailSettings::configured()) {
            return back()->withErrors(['to' => 'Es ist noch kein E-Mail-Versand eingerichtet.']);
        }
        try {
            $site = site_name();
            Mail::raw("Diese Testmail wurde von {$site} verschickt. Der E-Mail-Versand funktioniert.", fn ($m) => $m->to($to)->subject("Testmail von {$site}"));
        } catch (Throwable $e) {
            return back()->withErrors(['to' => 'Versand fehlgeschlagen: '.mb_substr($e->getMessage(), 0, 300)]);
        }
        Audit::log('core_setting', 'mail', 'mail_test');   // ohne Adresse protokolliert

        if (\App\Support\MailTestMode::active()) {
            $to = \App\Support\MailTestMode::address().' (Testmodus, umgeleitet)';
        }

        return back()->with('status', "Testmail an {$to} dem Mailserver übergeben. Kommt sie nicht an, auch im Spam-Ordner nachsehen.");
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        Gate::authorize('admin.settings');
        $name = trim($request->validate(['congregation_name' => ['required', 'string', 'max:100']])['congregation_name']);
        Settings::set(Settings::CORE, 'congregation_name', $name);
        $request->validate(['public_website' => ['nullable', 'url:http,https', 'max:255']], ['public_website.url' => 'Bitte eine gültige Adresse mit http:// oder https:// angeben.']);
        Settings::set(Settings::CORE, 'public_website', trim((string) $request->input('public_website')));
        Settings::set(Settings::CORE, 'congregation_address', mb_substr(trim((string) $request->input('congregation_address')), 0, 200));
        if ($request->has('contact_request_min_level')) {
            $lv = $request->validate(['contact_request_min_level' => ['required', 'in:'.implode(',', \App\Support\ContactRequests::TARGET_LEVELS)]])['contact_request_min_level'];
            Settings::set(Settings::CORE, 'contact_request_min_level', $lv);
        }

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
