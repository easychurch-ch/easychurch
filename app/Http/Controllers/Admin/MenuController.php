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

/** Darstellung → Menü: Abschnitte, eigene Menüpunkte für externe Seiten und der ganze Aufbau per Ziehen (ändern mit dem Recht admin.design). */
class MenuController extends Controller
{
    public function index(): View
    {
        \App\Support\AdminAccess::view('admin.design', 'admin.menu');

        // Nach einem Eingabefehler die Angaben behalten: Aufbau und Abschnitte so, wie sie auf der Seite standen
        $layout = $sections = null;
        if (old('layout') !== null) {
            $layout = CustomMenu::parseLayout((array) old('layout'));
            $sections = self::sorted(array_values(array_filter((array) old('sections'), fn ($s) => ! empty($s['id']) && empty($s['delete']))), $layout);
            $sections = array_map(fn ($s) => ['id' => $s['id'], 'label' => (string) ($s['label'] ?? ''), 'fixed' => $s['id'] === CustomMenu::SYNOLOGY], $sections);
        }

        return view('admin.menu', ['board' => CustomMenu::board($layout, $sections), 'items' => CustomMenu::items()]);
    }

    /** Abschnitte in die Reihenfolge der Seite bringen; neue (ohne Platz im Aufbau) kommen ans Ende. */
    private static function sorted(array $sections, array $layout): array
    {
        $pos = array_flip($layout['sections']);
        usort($sections, fn ($a, $b) => ($pos[$a['id'] ?? ''] ?? PHP_INT_MAX) <=> ($pos[$b['id'] ?? ''] ?? PHP_INT_MAX));

        return $sections;
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize('admin.design');
        $d = $request->validate([
            'sections' => ['nullable', 'array', 'max:20'],
            'sections.*.id' => ['nullable', 'string', 'max:40'],
            'sections.*.label' => ['nullable', 'string', 'max:40'],
            'sections.*.delete' => ['nullable'],
            'layout' => ['nullable', 'array', 'max:300'],   // siehe CustomMenu::parseLayout()
            'layout.*' => ['string', 'max:100'],
            'items.*.section' => ['nullable', 'string', 'max:40'],
            'items' => ['nullable', 'array', 'max:20'],
            'items.*.id' => ['nullable', 'string', 'max:40'],
            'items.*.label' => ['nullable', 'string', 'max:40'],
            'items.*.icon' => ['nullable', 'string', 'in:'.implode(',', CustomMenu::ICONS)],
            'items.*.level' => ['nullable', 'string', 'in:'.implode(',', CustomMenu::LEVELS)],
            'items.*.tabs' => ['nullable', 'string', 'max:4000'],
            'items.*.delete' => ['nullable'],
        ]);
        $layout = isset($d['layout']) ? CustomMenu::parseLayout($d['layout']) : null;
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
        // Abschnitte in der Reihenfolge der Seite
        CustomMenu::save($items, $layout ? self::sorted($sections, $layout) : $sections, CustomMenu::pluginSections(), $layout);

        return back()->with('status', 'Menü gespeichert.');
    }
}
