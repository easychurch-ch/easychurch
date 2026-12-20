<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Eigene Menüpunkte für externe Seiten und Abschnitte im Hauptmenü (Administration → Darstellung → Menü).
 * Ein Menüpunkt hat Name, Symbol, Sichtbarkeit ab Stufe, Tabs (Name + Adresse) und einen Abschnitt. Die Seiten erscheinen
 * eingebettet im Rahmen von easychurch (wie Synology-Dienste).
 * Abschnitte (Trennlinie mit Überschrift) legt man frei an; der Abschnitt «synology» (Dateiablage) ist fest und zeigt
 * zuerst die eingeblendeten Synology-Dienste. Menüpunkte und Plugins ohne Abschnitt stehen zuunterst im ersten Abschnitt
 * (nach den easychurch-Punkten, vor der ersten Trennlinie). Ein Abschnitt erscheint nur, wenn er für die Person Punkte hat.
 * Gespeichert in core_settings: menu.custom (Menüpunkte), menu.sections (Reihenfolge und Namen), menu.plugin_sections.
 */
class CustomMenu
{
    public const NS = 'menu';

    public const ICONS = ['grid', 'building', 'globe', 'book', 'calendar', 'doc', 'folder', 'image', 'music', 'megaphone', 'printer', 'users', 'info', 'card', 'list', 'settings', 'external'];

    /** Stufen, ab denen ein Menüpunkt sichtbar ist (Besucher nie) */
    public const LEVELS = ['member', 'staff', 'leader', 'employee', 'leadership'];

    /** Fester Abschnitt der Dateiablage (Synology-Dienste); Name kommt aus Anmeldung & SSO */
    public const SYNOLOGY = 'synology';

    /**
     * Abschnitte in der Reihenfolge im Menü. Der Abschnitt der Dateiablage ist immer dabei.
     *
     * @return list<array{id: string, label: string, fixed: bool}>
     */
    public static function sections(): array
    {
        $stored = Settings::get(self::NS, 'sections');
        if ($stored === null) {
            // Früher: eine Überschrift für alle eigenen Menüpunkte, danach die Dateiablage
            $stored = array_filter([self::legacySection(), ['id' => self::SYNOLOGY]]);
        }
        $out = [];
        foreach ((array) $stored as $s) {
            $s = (array) $s;
            $id = preg_replace('/[^a-z0-9-]/', '', (string) ($s['id'] ?? ''));
            if ($id === '' || isset($out[$id])) {
                continue;
            }
            if ($id === self::SYNOLOGY) {
                $out[$id] = ['id' => $id, 'label' => Synology::menuLabel(), 'fixed' => true];

                continue;
            }
            $label = mb_substr(trim((string) ($s['label'] ?? '')), 0, 40);
            if ($label !== '') {
                $out[$id] = ['id' => $id, 'label' => $label, 'fixed' => false];
            }
        }
        $out[self::SYNOLOGY] ??= ['id' => self::SYNOLOGY, 'label' => Synology::menuLabel(), 'fixed' => true];

        return array_values($out);
    }

    /** Abschnitt aus der früheren Einstellung «Überschrift der Trennlinie» (bis zum ersten Speichern). */
    private static function legacySection(): ?array
    {
        $heading = trim((string) Settings::get(self::NS, 'custom_heading', ''));

        return $heading === '' ? null : ['id' => Str::slug($heading) ?: 'abschnitt', 'label' => $heading];
    }

    /** Zuordnung Plugin → Abschnitt ('' = erster Abschnitt). @return array<string, string> */
    public static function pluginSections(): array
    {
        $ids = array_column(self::sections(), 'id');

        return array_filter(array_map('strval', (array) Settings::get(self::NS, 'plugin_sections', [])), fn ($s) => in_array($s, $ids, true));
    }

    public static function pluginSection(string $pluginId): string
    {
        return self::pluginSections()[$pluginId] ?? '';
    }

    /** @return list<array{id: string, label: string, icon: string, level: string, section: string, tabs: list<array{id: string, label: string, url: string}>}> */
    public static function items(): array
    {
        $ids = array_column(self::sections(), 'id');
        $legacy = Settings::get(self::NS, 'sections') === null ? (self::legacySection()['id'] ?? '') : '';
        $items = [];
        foreach ((array) Settings::get(self::NS, 'custom', []) as $raw) {
            $i = self::normalize($raw);
            if ($i['label'] === '' || ! $i['tabs']) {
                continue;
            }
            $section = array_key_exists('section', (array) $raw) ? $i['section'] : $legacy;
            $i['section'] = in_array($section, $ids, true) ? $section : '';
            $items[] = $i;
        }

        return $items;
    }

    /**
     * Menüpunkte, Abschnitte und Zuordnung der Plugins speichern.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  list<array{id: string, label: string}>  $sections  Reihenfolge; der Abschnitt der Dateiablage mit id «synology»
     * @param  array<string, string>  $pluginSections
     */
    public static function save(array $items, array $sections, array $pluginSections = []): void
    {
        $clean = [];
        foreach ($sections as $s) {
            $id = preg_replace('/[^a-z0-9-]/', '', (string) ($s['id'] ?? ''));
            $label = mb_substr(trim((string) ($s['label'] ?? '')), 0, 40);
            if ($id === self::SYNOLOGY) {
                $clean[] = ['id' => $id];
            } elseif ($id !== '' && $label !== '') {
                $clean[] = ['id' => $id, 'label' => $label];
            }
        }
        if (! in_array(self::SYNOLOGY, array_column($clean, 'id'), true)) {
            $clean[] = ['id' => self::SYNOLOGY];
        }
        $ids = array_column($clean, 'id');
        $items = array_values(array_filter(array_map(self::normalize(...), $items), fn ($i) => $i['label'] !== '' && $i['tabs']));
        $items = array_map(fn ($i) => ['section' => in_array($i['section'], $ids, true) ? $i['section'] : ''] + $i, $items);
        Settings::set(self::NS, 'sections', $clean);
        Settings::set(self::NS, 'custom', $items);
        Settings::set(self::NS, 'plugin_sections', array_filter(array_map('strval', $pluginSections), fn ($s) => in_array($s, $ids, true)) ?: null);
        Settings::set(self::NS, 'custom_heading', null);
    }

    public static function find(string $id): ?array
    {
        return collect(self::items())->firstWhere('id', $id);
    }

    public static function canView(?User $user, array $item): bool
    {
        return $user && ! $user->isVisitor() && $user->hasLevel($item['level']);
    }

    /** Adresse prüfen: https://… oder ein Pfad auf demselben Server (/beamer) */
    public static function validUrl(string $url): bool
    {
        return (bool) preg_match('~^(https?://[^\s"<>]+|/[^\s"<>]*)$~i', $url);
    }

    /** Menüpunkte für eine Person, im Format des Hauptmenüs (Tabs als Unterpunkte). */
    public static function menu(?User $user): array
    {
        $active = request()->routeIs('links.show') ? request()->route('item') : null;
        $tab = request()->route('tab');
        $out = [];
        foreach (self::items() as $i) {
            if (! self::canView($user, $i)) {
                continue;
            }
            $current = $active === $i['id'] ? ($tab ?: $i['tabs'][0]['id']) : null;
            $out[] = [
                'key' => 'custom-'.$i['id'], 'label' => $i['label'], 'icon' => $i['icon'], 'url' => route('links.show', $i['id']), 'active' => $active === $i['id'],
                'children' => array_map(fn ($t) => ['key' => $t['id'], 'label' => $t['label'], 'url' => route('links.show', [$i['id'], $t['id']]), 'active' => $t['id'] === $current], $i['tabs']),
                'todo' => null, 'section' => $i['section'],
            ];
        }

        return $out;
    }

    /** Textzeilen «Name | Adresse» in Tabs umwandeln (Formular) und zurück. */
    public static function parseTabs(string $text): array
    {
        $tabs = [];
        foreach (preg_split('/\R/', $text) as $line) {
            if (trim($line) === '') {
                continue;
            }
            [$label, $url] = array_pad(array_map('trim', explode('|', $line, 2)), 2, '');
            $tabs[] = ['label' => $label, 'url' => $url];
        }

        return $tabs;
    }

    public static function tabsText(array $item): string
    {
        return implode("\n", array_map(fn ($t) => $t['label'].' | '.$t['url'], $item['tabs'] ?? []));
    }

    private static function normalize(mixed $i): array
    {
        $i = (array) $i;
        $label = mb_substr(trim((string) ($i['label'] ?? '')), 0, 40);
        $tabs = [];
        $used = [];
        foreach ((array) ($i['tabs'] ?? []) as $t) {
            $t = (array) $t;
            $tl = mb_substr(trim((string) ($t['label'] ?? '')), 0, 40);
            $url = trim((string) ($t['url'] ?? ''));
            if ($tl === '' || ! self::validUrl($url)) {
                continue;
            }
            $tid = (string) ($t['id'] ?? '') ?: (Str::slug($tl) ?: 'tab');
            while (in_array($tid, $used, true)) {
                $tid .= '-2';
            }
            $used[] = $tid;
            $tabs[] = ['id' => $tid, 'label' => $tl, 'url' => $url];
        }

        return [
            'id' => preg_replace('/[^a-z0-9-]/', '', (string) ($i['id'] ?? '')) ?: (Str::slug($label) ?: Str::lower(Str::random(6))),
            'label' => $label,
            'icon' => in_array($i['icon'] ?? null, self::ICONS, true) ? $i['icon'] : 'grid',
            'level' => in_array($i['level'] ?? null, self::LEVELS, true) ? $i['level'] : 'staff',
            'section' => preg_replace('/[^a-z0-9-]/', '', (string) ($i['section'] ?? '')),
            'tabs' => $tabs,
        ];
    }
}
