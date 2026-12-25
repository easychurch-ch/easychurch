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
 * Aufbau per Ziehen: Alle Punkte des Hauptmenüs (easychurch, Synology, eigene, Plugins) lassen sich sortieren, in einen anderen Abschnitt
 * legen und einem anderen Menüpunkt unterordnen (eine Ebene). arrange() wendet das an, board() liefert den ganzen Aufbau zum Bearbeiten.
 * Gespeichert in core_settings: menu.custom (Menüpunkte), menu.sections (Reihenfolge und Namen), menu.plugin_sections,
 * menu.order (Schlüssel in der Reihenfolge), menu.places (Abschnitt der easychurch-Punkte und Synology-Dienste), menu.parents (untergeordnet => Hauptpunkt).
 */
class CustomMenu
{
    public const NS = 'menu';

    public const ICONS = ['grid', 'building', 'globe', 'book', 'calendar', 'doc', 'folder', 'image', 'music', 'megaphone', 'printer', 'users', 'info', 'card', 'list', 'settings', 'external'];

    /** Stufen, ab denen ein Menüpunkt sichtbar ist (Besucher nie) */
    public const LEVELS = ['member', 'staff', 'leader', 'employee', 'leadership'];

    /** Fester Abschnitt der Dateiablage (Synology-Dienste); Name kommt aus Anmeldung & SSO */
    public const SYNOLOGY = 'synology';

    /** Abschnitt, den «Schlüssel» von selbst mitbringt, solange kein Abschnitt «Infrastruktur» angelegt ist */
    public const INFRASTRUCTURE = 'infrastructure';

    /** Bleibt immer zuoberst und nimmt keine untergeordneten Punkte auf */
    public const PINNED = 'portal';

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
     * @param  array{order: list<string>, places: array<string, string>, parents: array<string, string>}|null  $layout  aus parseLayout(); null = Reihenfolge und Unterordnung bleiben
     */
    public static function save(array $items, array $sections, array $pluginSections = [], ?array $layout = null): void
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
        if ($layout !== null) {
            $places = $layout['places'];
            $items = array_map(fn ($i) => ['section' => $places['custom-'.$i['id']] ?? $i['section']] + $i, $items);
            $rest = [];
            foreach ($places as $key => $section) {
                if (str_starts_with($key, 'plugin-')) {
                    $pluginSections[substr($key, 7)] = $section;
                } elseif (! str_starts_with($key, 'custom-')) {
                    $rest[$key] = in_array($section, $ids, true) ? $section : '';
                }
            }
            Settings::set(self::NS, 'order', $layout['order']);
            Settings::set(self::NS, 'places', $rest ?: null);
            Settings::set(self::NS, 'parents', $layout['parents'] ?: null);
            self::storeSynologyOrder($layout['order']);
        }
        $items = array_map(fn ($i) => ['section' => in_array($i['section'], $ids, true) ? $i['section'] : ''] + $i, $items);
        Settings::set(self::NS, 'sections', $clean);
        Settings::set(self::NS, 'custom', $items);
        Settings::set(self::NS, 'plugin_sections', array_filter(array_map('strval', $pluginSections), fn ($s) => in_array($s, $ids, true)) ?: null);
        Settings::set(self::NS, 'custom_heading', null);
    }

    /**
     * Aufbau aus dem Formular lesen: Liste in der Reihenfolge der Seite mit «section:<id>» für einen Abschnitt, «<Schlüssel>» für einen
     * Menüpunkt und «><Schlüssel>» für einen, der dem Menüpunkt darüber untergeordnet ist.
     *
     * @return array{sections: list<string>, order: list<string>, places: array<string, string>, parents: array<string, string>}
     */
    public static function parseLayout(array $tokens): array
    {
        $out = ['sections' => [], 'order' => [], 'places' => [], 'parents' => []];
        $section = '';
        $parent = null;
        foreach ($tokens as $t) {
            $t = (string) $t;
            if (str_starts_with($t, 'section:')) {
                $section = preg_replace('/[^a-z0-9-]/', '', substr($t, 8));
                $parent = null;
                $out['sections'][] = $section;

                continue;
            }
            $key = ltrim($t, '>');
            if (! preg_match('/^[A-Za-z0-9._-]{1,80}$/', $key) || isset($out['places'][$key])) {
                continue;
            }
            $out['order'][] = $key;
            $out['places'][$key] = $section;
            if ($t !== $key && $parent !== null && $key !== self::PINNED) {
                $out['parents'][$key] = $parent;
            } else {
                $parent = $key === self::PINNED ? null : $key;
            }
        }

        return $out;
    }

    /**
     * Menüpunkte (mit key und section = Abschnitt ohne eigene Einstellung) auf die Abschnitte verteilen, sortieren und unterordnen.
     * Der erste Eintrag (id '') ist der oberste Teil des Menüs ohne Überschrift. Sieht eine Person den Hauptpunkt nicht, steht der
     * untergeordnete Punkt als normaler Punkt im gleichen Abschnitt.
     *
     * @param  list<array>  $entries
     * @param  array|null  $layout  aus parseLayout(), sonst gilt das Gespeicherte
     * @return list<array{id: string, label: string, fixed: bool, items: list<array>}>
     */
    public static function arrange(array $entries, ?array $layout = null, ?array $sections = null): array
    {
        $layout ??= ['order' => (array) Settings::get(self::NS, 'order', []), 'places' => (array) Settings::get(self::NS, 'places', []), 'parents' => (array) Settings::get(self::NS, 'parents', [])];
        $sections ??= self::sections();
        $ids = array_column($sections, 'id');
        $infra = in_array(self::INFRASTRUCTURE, $ids, true) ? self::INFRASTRUCTURE
            : (collect($sections)->first(fn ($s) => mb_strtolower($s['label']) === mb_strtolower(__('nav.infrastructure')))['id'] ?? null);
        foreach ($entries as &$e) {
            $e['section'] = $layout['places'][$e['key']] ?? $e['section'];
            $e['nested'] = [];
            if ($e['section'] === self::INFRASTRUCTURE && $infra === null) {
                array_unshift($sections, ['id' => self::INFRASTRUCTURE, 'label' => __('nav.infrastructure'), 'fixed' => false]);
                $ids[] = $infra = self::INFRASTRUCTURE;
            }
            $e['section'] = $e['section'] === self::INFRASTRUCTURE ? $infra : (in_array($e['section'], $ids, true) ? $e['section'] : '');
        }
        unset($e);

        // Neue Punkte ohne gespeicherten Platz kommen ans Ende ihres Abschnitts
        $order = array_flip($layout['order']);
        $rank = fn ($e) => $e['key'] === self::PINNED ? -1 : ($order[$e['key']] ?? PHP_INT_MAX);
        usort($entries, fn ($a, $b) => $rank($a) <=> $rank($b));
        $byKey = array_column($entries, null, 'key');
        $parents = $layout['parents'];
        foreach ($byKey as $key => $e) {
            $parent = $parents[$key] ?? null;
            if ($parent !== null && $parent !== $key && $parent !== self::PINNED && isset($byKey[$parent]) && ! isset($parents[$parent])) {
                $byKey[$parent]['nested'][] = $e;
                unset($byKey[$key]);
            }
        }

        return array_map(fn ($s) => $s + ['items' => array_values(array_filter($byKey, fn ($e) => $e['section'] === $s['id']))],
            array_merge([['id' => '', 'label' => '', 'fixed' => true]], $sections));
    }

    /**
     * Ganzer Aufbau zum Bearbeiten, unabhängig davon, was die Person selbst im Menü sieht.
     * kind: core (easychurch), synology, custom (eigener Menüpunkt), plugin
     */
    public static function board(?array $layout = null, ?array $sections = null): array
    {
        $entries = Navigation::coreEntries();
        foreach (Synology::enabled() ? Synology::selected() : [] as $k) {
            $entries[] = ['key' => 'synology-'.$k, 'label' => Synology::label($k), 'icon' => Synology::SERVICES[$k][2], 'section' => self::SYNOLOGY, 'kind' => 'synology'];
        }
        foreach (self::items() as $i) {
            $entries[] = ['key' => 'custom-'.$i['id'], 'label' => $i['label'], 'icon' => $i['icon'], 'section' => $i['section'], 'kind' => 'custom', 'id' => $i['id']];
        }
        foreach (Plugins\Plugins::all() as $p) {
            $entries[] = ['key' => 'plugin-'.$p->id, 'label' => ($p->manifest['menu']['label'] ?? '') ?: $p->name, 'icon' => $p->manifest['menu']['icon'] ?? 'grid',
                'section' => self::pluginSection($p->id), 'kind' => 'plugin', 'off' => ! $p->active];
        }

        return self::arrange($entries, $layout, $sections);
    }

    /** Einen Menüpunkt ans Ende eines Abschnitts legen oder ($parent) einem Menüpunkt unterordnen. */
    public static function place(string $key, string $section, ?string $parent = null): void
    {
        $board = self::board();
        $moved = [];
        foreach ($board as &$s) {
            foreach ($s['items'] as $n => &$i) {
                if ($i['key'] === $key) {
                    $moved = array_merge([$key], array_column($i['nested'], 'key'));
                    unset($s['items'][$n]);
                } elseif (in_array($key, array_column($i['nested'], 'key'), true)) {
                    $moved = [$key];
                    $i['nested'] = array_filter($i['nested'], fn ($c) => $c['key'] !== $key);
                }
            }
            unset($i);
        }
        unset($s);
        if (! $moved) {
            return;
        }
        $tokens = [];
        foreach ($board as $s) {
            $tokens[] = 'section:'.$s['id'];
            foreach ($s['items'] as $i) {
                $tokens[] = $i['key'];
                foreach ($i['nested'] as $c) {
                    $tokens[] = '>'.$c['key'];
                }
                if ($parent !== null && $i['key'] === $parent) {
                    array_push($tokens, ...array_map(fn ($k) => '>'.$k, $moved));
                }
            }
            if ($parent === null && $s['id'] === $section) {
                array_push($tokens, $moved[0], ...array_map(fn ($k) => '>'.$k, array_slice($moved, 1)));
            }
        }
        self::save(self::items(), array_slice($board, 1), self::pluginSections(), self::parseLayout($tokens));
    }

    /** Die Synology-Dienste lassen sich auch unter Anmeldung & SSO sortieren: beide Reihenfolgen gleich halten. */
    private static function storeSynologyOrder(array $order): void
    {
        $old = Synology::selected();
        $new = array_values(array_unique(array_merge(array_filter(array_map(fn ($k) => str_starts_with($k, 'synology-') ? substr($k, 9) : null, $order), fn ($k) => in_array($k, $old, true)), $old)));
        if ($new !== $old) {
            Settings::set('auth', 'synology_services', $new);
        }
    }

    /** Neue Reihenfolge der Synology-Dienste aus Anmeldung & SSO übernehmen: Sie tauschen im Menü nur untereinander die Plätze. */
    public static function followSynologyOrder(): void
    {
        $order = (array) Settings::get(self::NS, 'order', []);
        $queue = array_values(array_intersect(array_map(fn ($k) => 'synology-'.$k, Synology::selected()), $order));
        $slots = $queue;
        $new = array_map(function ($k) use (&$queue, $slots) {
            return in_array($k, $slots, true) ? array_shift($queue) : $k;
        }, $order);
        if ($new !== $order) {
            Settings::set(self::NS, 'order', $new);
        }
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
