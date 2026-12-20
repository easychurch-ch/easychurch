<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\CustomMenu;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Darstellung → Menü: Abschnitte, eigene Menüpunkte für externe Seiten und Abschnitt der Plugins (ändern mit dem Recht admin.design). */
class MenuController extends Controller
{
    public function index(): View
    {
        \App\Support\AdminAccess::view('admin.design', 'admin.menu');

        return view('admin.menu', ['items' => CustomMenu::items(), 'sections' => CustomMenu::sections(),
            'plugins' => \App\Support\Plugins\Plugins::all(), 'pluginSections' => CustomMenu::pluginSections()]);
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize('admin.design');
        $d = $request->validate([
            'sections' => ['nullable', 'array', 'max:20'],
            'sections.*.id' => ['nullable', 'string', 'max:40'],
            'sections.*.label' => ['nullable', 'string', 'max:40'],
            'sections.*.delete' => ['nullable'],
            'plugins' => ['nullable', 'array'],
            'plugins.*' => ['nullable', 'string', 'max:40'],
            'items.*.section' => ['nullable', 'string', 'max:40'],
            'items' => ['nullable', 'array', 'max:20'],
            'items.*.id' => ['nullable', 'string', 'max:40'],
            'items.*.label' => ['nullable', 'string', 'max:40'],
            'items.*.icon' => ['nullable', 'string', 'in:'.implode(',', CustomMenu::ICONS)],
            'items.*.level' => ['nullable', 'string', 'in:'.implode(',', CustomMenu::LEVELS)],
            'items.*.tabs' => ['nullable', 'string', 'max:4000'],
            'items.*.delete' => ['nullable'],
        ]);
        // Abschnitte: neue bekommen einen Schlüssel aus dem Namen; der Abschnitt der Dateiablage bleibt (Name gilt auch unter Anmeldung & SSO)
        $sections = [];
        $used = [CustomMenu::SYNOLOGY];
        foreach ($d['sections'] ?? [] as $sec) {
            $id = preg_replace('/[^a-z0-9-]/', '', (string) ($sec['id'] ?? ''));
            $label = trim((string) ($sec['label'] ?? ''));
            if ($id === CustomMenu::SYNOLOGY) {
                Settings::set('auth', 'synology_menu_label', $label ?: null);
                $sections[] = ['id' => $id];

                continue;
            }
            if (! empty($sec['delete']) || $label === '') {
                continue;
            }
            if ($id === '') {
                $id = $base = Str::slug($label) ?: 'abschnitt';
                for ($k = 2; in_array($id, $used, true); $k++) {
                    $id = $base.'-'.$k;
                }
            }
            if (in_array($id, $used, true)) {
                continue;
            }
            $used[] = $id;
            $sections[] = ['id' => $id, 'label' => $label];
        }

        $items = [];
        $errors = [];
        foreach ($d['items'] ?? [] as $n => $i) {
            $label = trim((string) ($i['label'] ?? ''));
            if (! empty($i['delete']) || ($label === '' && trim((string) ($i['tabs'] ?? '')) === '')) {
                continue;
            }
            $tabs = CustomMenu::parseTabs((string) ($i['tabs'] ?? ''));
            foreach ($tabs as $t) {
                if ($t['label'] === '' || ! CustomMenu::validUrl($t['url'])) {
                    $errors["items.$n.tabs"] = "«{$label}»: Jede Zeile braucht «Name | Adresse», die Adresse mit https:// oder / am Anfang.";
                }
            }
            if ($label === '' || ! $tabs) {
                $errors["items.$n.label"] = 'Jeder Menüpunkt braucht einen Namen und mindestens einen Tab.';
            }
            $old = ! empty($i['id']) ? CustomMenu::find($i['id']) : null;
            // Tab-Schlüssel bleiben erhalten, wenn der Name gleich bleibt (Links bleiben gültig)
            $tabs = array_map(fn ($t) => $t + ['id' => collect($old['tabs'] ?? [])->firstWhere('label', $t['label'])['id'] ?? null], $tabs);
            $items[] = ['id' => $i['id'] ?? null, 'label' => $label, 'icon' => $i['icon'] ?? 'grid', 'level' => $i['level'] ?? 'staff', 'section' => (string) ($i['section'] ?? ''), 'tabs' => $tabs];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        // Schlüssel neuer Menüpunkte eindeutig machen
        $used = [];
        foreach ($items as &$i) {
            $id = preg_replace('/[^a-z0-9-]/', '', (string) $i['id']) ?: (Str::slug($i['label']) ?: 'seite');
            while (in_array($id, $used, true)) {
                $id .= '-2';
            }
            $used[] = $i['id'] = $id;
        }
        unset($i);
        CustomMenu::save($items, $sections, array_filter((array) ($d['plugins'] ?? [])));

        return back()->with('status', 'Menü gespeichert.');
    }
}
