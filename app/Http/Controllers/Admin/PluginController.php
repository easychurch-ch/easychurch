<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\CustomMenu;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use App\Support\Plugins\Manifest;
use App\Support\Plugins\PluginCatalog;
use App\Support\Plugins\PluginException;
use App\Support\Plugins\PluginLists;
use App\Support\Plugins\PluginPackage;
use App\Support\Plugins\Plugins;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Systemadministration → Plugins (admin.plugins, sensibel): Liste, hinzufügen aus GitHub oder ZIP (Paket prüfen → Scopes bestätigen →
 * installieren), konfigurieren, Datenzugriff ändern, aus- und einschalten, Schlüssel erneuern, aktualisieren und entfernen.
 * Ohne Recht, aber mit Menüpunkt: nur ansehen (AdminAccess).
 */
class PluginController extends Controller
{
    private function plugin(string $id): object
    {
        return Plugins::find($id) ?? abort(404);
    }

    private function list(Request $request): ListQuery
    {
        $def = PluginLists::plugins();

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    public function index(Request $request): View
    {
        $canEdit = AdminAccess::view('admin.plugins');
        $list = $this->list($request);
        $dir = (string) config('easychurch.plugin_dir');
        if ($canEdit && Plugins::ready() && PluginCatalog::stale()) {
            PluginCatalog::refresh();   // höchstens einmal am Tag, sonst hält die tägliche Prüfung den Stand frisch
        }
        $installed = Plugins::all()->keyBy('id');

        return view('admin.plugins.index', [
            'catalog' => PluginCatalog::state(), 'catalogUrl' => PluginCatalog::url(), 'installed' => $installed,
            'updates' => $installed->filter(fn ($p) => Plugins::updateAvailable($p) && Plugins::updateRepo($p))->values(),
            'list' => $list, 'result' => $list->page(), 'canEdit' => $canEdit,
            'notReady' => ! Plugins::ready(), 'pluginError' => Plugins::error(),
            'pluginDir' => $dir, 'dirWritable' => is_dir($dir) ? is_writable($dir) : is_writable(dirname($dir)),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        AdminAccess::view('admin.plugins', 'admin.plugins');

        return $this->list($request)->export((string) $request->query('format', 'xlsx'), 'plugins');
    }

    /** Paket holen und prüfen (noch nichts installiert). Mit update=<id>: neue Version für ein installiertes Plugin. */
    public function stage(Request $request): RedirectResponse
    {
        Gate::authorize('admin.plugins');
        try {
            Plugins::assertReady();
        } catch (PluginException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        $data = $request->validate([
            'source' => ['required', 'in:git,zip'],
            'repo' => ['required_if:source,git', 'nullable', 'string', 'max:200'],
            'ref' => ['nullable', 'string', 'max:120'],
            'file' => ['required_if:source,zip', 'nullable', 'file', 'max:51200'],
            'update' => ['nullable', 'string', 'max:64'],
        ], ['repo.required_if' => 'Bitte das Repository angeben.', 'file.required_if' => 'Bitte eine ZIP-Datei wählen.']);
        try {
            $staged = $data['source'] === 'git'
                ? PluginPackage::fromGitHub((string) $data['repo'], $data['ref'] ?? null)
                : PluginPackage::fromZip($request->file('file')->getRealPath(), $request->file('file')->getClientOriginalName());
        } catch (PluginException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        if (! empty($data['update']) && $staged['manifest']['id'] !== $data['update']) {
            PluginPackage::discard($staged['token']);

            return back()->withInput()->with('error', "Das Paket gehört zum Plugin «{$staged['manifest']['id']}», nicht zu «{$data['update']}».");
        }

        return redirect()->route('admin.plugins.confirm', $staged['token']);
    }

    /** Offizielle Plugins neu von GitHub lesen. */
    public function refreshCatalog(): RedirectResponse
    {
        Gate::authorize('admin.plugins');
        $s = PluginCatalog::refresh();

        return back()->with($s['error'] ? 'error' : 'status', $s['error'] ? 'Offizielle Plugins: '.$s['error'] : 'Die Liste der offiziellen Plugins ist aktuell.');
    }

    /**
     * Aktualisieren aus dem Repository, aus dem das Plugin stammt (neuestes Release oder angegebener Tag/Branch).
     * Aus einer ZIP-Datei installierte Plugins kommen aus der offiziellen Quelle mit derselben ID; danach gilt diese als Quelle.
     */
    public function updateFromGit(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.plugins');
        $p = $this->plugin($id);
        $repo = Plugins::updateRepo($p) ?? abort(422);
        $ref = trim((string) ($request->validate(['ref' => ['nullable', 'string', 'max:120']])['ref'] ?? '')) ?: null;
        try {
            $staged = PluginPackage::fromGitHub($repo, $ref);
        } catch (PluginException $e) {
            return back()->with('error', $e->getMessage());
        }
        if ($staged['manifest']['id'] !== $p->id) {
            PluginPackage::discard($staged['token']);

            return back()->with('error', "Das Paket im Repository gehört zum Plugin «{$staged['manifest']['id']}».");
        }

        return redirect()->route('admin.plugins.confirm', $staged['token']);
    }

    public function confirm(string $token): View|RedirectResponse
    {
        Gate::authorize('admin.plugins');
        $staged = PluginPackage::load($token);
        if (! $staged) {
            return redirect()->route('admin.plugins')->with('error', 'Das vorbereitete Paket ist nicht mehr vorhanden. Bitte noch einmal laden.');
        }

        return view('admin.plugins.confirm', ['staged' => $staged, 'm' => $staged['manifest'], 'existing' => Plugins::find($staged['manifest']['id']), 'scopeLabels' => Manifest::SCOPES]);
    }

    public function install(Request $request, string $token): RedirectResponse
    {
        Gate::authorize('admin.plugins');
        $staged = PluginPackage::load($token) ?? abort(404);
        $scopes = array_values(array_filter((array) $request->input('scopes', []), 'is_string'));
        $existing = Plugins::find($staged['manifest']['id']);
        try {
            $p = $existing ? Plugins::update($existing, $staged, $scopes, $request->user()) : Plugins::install($staged, $scopes, $request->user());
        } catch (PluginException $e) {
            return back()->with('error', $e->getMessage());
        }
        $missing = array_diff($p->manifest['scopes'], $p->scopes);

        return redirect()->route('admin.plugins.show', $p->id)->with('status', ($existing ? "«{$p->name}» ist auf Version {$p->version} aktualisiert." : "«{$p->name}» ist installiert. Gib die Rechte unter Rollen & Rechte frei, damit es im Menü erscheint.")
            .($missing ? ' Nicht freigegeben: '.implode(', ', $missing).'.' : ''));
    }

    public function discard(string $token): RedirectResponse
    {
        Gate::authorize('admin.plugins');
        PluginPackage::discard($token);

        return redirect()->route('admin.plugins')->with('status', 'Paket verworfen.');
    }

    public function show(string $id): View
    {
        $canEdit = AdminAccess::view('admin.plugins', 'admin.plugins');
        $p = $this->plugin($id);
        $dir = Plugins::dir($p->id);

        return view('admin.plugins.show', [
            'p' => $p, 'canEdit' => $canEdit, 'config' => Plugins::config($p, false), 'scopeLabels' => Manifest::SCOPES,
            'permissions' => collect($p->manifest['permissions'] ?? [])->map(fn ($label, $s) => ['key' => Plugins::permissionKey($p->id, $s), 'label' => $label])->values(),
            'dirExists' => is_dir($dir), 'keyFile' => is_file($dir.'/'.Plugins::KEY_FILE), 'entryUrl' => Plugins::entryUrl($p), 'update' => Plugins::updateAvailable($p),
            'updateRepo' => Plugins::updateRepo($p), 'menu' => CustomMenu::board(), 'canMenu' => Gate::allows('admin.design'),
        ]);
    }

    public function saveConfig(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.plugins');
        $p = $this->plugin($id);
        $errors = Plugins::saveConfig($p, (array) $request->input('config', []), $request->user());
        if ($errors) {
            return back()->withInput()->withErrors(collect($errors)->mapWithKeys(fn ($m, $k) => ["config.{$k}" => $m])->all());
        }
        $url = trim((string) $request->input('url', ''));
        if ($request->has('url') && $url !== (string) $p->url) {
            if ($url !== '' && ! filter_var($url, FILTER_VALIDATE_URL)) {
                return back()->withInput()->withErrors(['url' => 'Bitte eine gültige Adresse (https://…) eingeben.']);
            }
            DB::table('core_plugins')->where('id', $p->id)->update(['url' => $url ?: null, 'updated_at' => now()]);
            Audit::log('plugin', $p->id, 'configured', ['url' => ['from' => $p->url, 'to' => $url ?: null]]);
            Plugins::flush();
        }

        return back()->with('status', 'Einstellungen gespeichert.');
    }

    public function saveScopes(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.plugins');
        Plugins::setScopes($this->plugin($id), array_values(array_filter((array) $request->input('scopes', []), 'is_string')), $request->user());

        return back()->with('status', 'Datenzugriff gespeichert.');
    }

    public function active(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.plugins');
        $p = $this->plugin($id);
        $on = $request->boolean('active');
        Plugins::setActive($p, $on, $request->user());

        return back()->with('status', $on ? "«{$p->name}» ist eingeschaltet." : "«{$p->name}» ist ausgeschaltet: Menüpunkt, Kachel und Plugin-API sind gesperrt, die Daten bleiben.");
    }

    /** Platz im Hauptmenü: Abschnitt («section:<id>») oder untergeordnet («>Schlüssel»). Gleiches Recht wie Darstellung → Menü. */
    public function saveMenu(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.design');
        $p = $this->plugin($id);
        $place = (string) $request->validate(['place' => ['required', 'string', 'max:100']])['place'];
        abort_unless(in_array($place, array_merge(...array_map(fn ($s) => array_merge(['section:'.$s['id']], array_map(fn ($i) => '>'.$i['key'], $s['items'])), CustomMenu::board())), true)
            && ! in_array($place, ['>plugin-'.$p->id, '>'.CustomMenu::PINNED], true), 422);
        $under = str_starts_with($place, '>');
        CustomMenu::place('plugin-'.$p->id, $under ? '' : substr($place, 8), $under ? substr($place, 1) : null);

        return back()->with('status', 'Platz im Menü gespeichert.');
    }

    public function rotate(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.plugins');
        try {
            Plugins::rotate($this->plugin($id), $request->user());
        } catch (PluginException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Neuer Schlüssel erzeugt und dem Plugin übergeben. Der alte gilt nicht mehr.');
    }

    public function check(string $id): RedirectResponse
    {
        Gate::authorize('admin.plugins');
        Plugins::checkLatest($this->plugin($id));
        $p = $this->plugin($id);

        return back()->with($p->latest_error ? 'error' : 'status', $p->latest_error ?: (Plugins::updateAvailable($p) ? "Version {$p->latest_version} ist verfügbar." : 'Das Plugin ist auf dem neuesten Stand.'));
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.plugins');
        $p = $this->plugin($id);
        $data = $request->validate(['confirm' => ['required', 'string'], 'keep_data' => ['nullable', 'boolean'], 'force' => ['nullable', 'boolean']]);
        if ($data['confirm'] !== $p->id) {
            return back()->withErrors(['confirm' => "Zum Bestätigen die ID «{$p->id}» eintippen."]);
        }
        try {
            $warning = Plugins::uninstall($p, (bool) ($data['keep_data'] ?? false), (bool) ($data['force'] ?? false), $request->user());
        } catch (PluginException $e) {
            return back()->with('error', $e->getMessage().' Mit «Auch bei Fehler entfernen» geht es trotzdem.');
        }

        return redirect()->route('admin.plugins')->with('status', "«{$p->name}» ist entfernt.".($warning ? ' Warnung: '.$warning : ''));
    }
}
