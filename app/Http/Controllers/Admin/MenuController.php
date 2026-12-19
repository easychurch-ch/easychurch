<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\CustomMenu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Darstellung → Menü: eigene Menüpunkte für externe Seiten (ändern mit dem Recht admin.design). */
class MenuController extends Controller
{
    public function index(): View
    {
        \App\Support\AdminAccess::view('admin.design', 'admin.menu');

        return view('admin.menu', ['items' => CustomMenu::items(), 'heading' => CustomMenu::heading()]);
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize('admin.design');
        $d = $request->validate([
            'heading' => ['nullable', 'string', 'max:40'],
            'items' => ['nullable', 'array', 'max:20'],
            'items.*.id' => ['nullable', 'string', 'max:40'],
            'items.*.label' => ['nullable', 'string', 'max:40'],
            'items.*.icon' => ['nullable', 'string', 'in:'.implode(',', CustomMenu::ICONS)],
            'items.*.level' => ['nullable', 'string', 'in:'.implode(',', CustomMenu::LEVELS)],
            'items.*.tabs' => ['nullable', 'string', 'max:4000'],
            'items.*.delete' => ['nullable'],
        ]);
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
            $items[] = ['id' => $i['id'] ?? null, 'label' => $label, 'icon' => $i['icon'] ?? 'grid', 'level' => $i['level'] ?? 'staff', 'tabs' => $tabs];
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        // Schlüssel neuer Menüpunkte eindeutig machen
        $used = [];
        foreach ($items as &$i) {
            $id = preg_replace('/[^a-z0-9-]/', '', (string) $i['id']) ?: (\Illuminate\Support\Str::slug($i['label']) ?: 'seite');
            while (in_array($id, $used, true)) {
                $id .= '-2';
            }
            $used[] = $i['id'] = $id;
        }
        unset($i);
        CustomMenu::save($items, (string) ($d['heading'] ?? ''));

        return back()->with('status', 'Menü gespeichert.');
    }
}
