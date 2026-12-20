<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Eigene Menüpunkte für externe Seiten (Administration → Darstellung → Menü). Ein Menüpunkt hat Name, Symbol, Sichtbarkeit
 * ab Stufe und Tabs (Name + Adresse). Die Seiten erscheinen eingebettet im Rahmen von easychurch (wie Synology-Dienste).
 * Gespeichert in core_settings (menu.custom), Block im Hauptmenü zwischen den easychurch-Punkten und der Dateiablage.
 */
class CustomMenu
{
    public const NS = 'menu';

    public const ICONS = ['grid', 'building', 'globe', 'book', 'calendar', 'doc', 'folder', 'image', 'music', 'megaphone', 'printer', 'users', 'info', 'card', 'list', 'settings', 'external'];

    /** Stufen, ab denen ein Menüpunkt sichtbar ist (Besucher nie) */
    public const LEVELS = ['member', 'staff', 'leader', 'employee', 'leadership'];

    /** @return list<array{id: string, label: string, icon: string, level: string, tabs: list<array{id: string, label: string, url: string}>}> */
    public static function items(): array
    {
        return array_values(array_filter(array_map(self::normalize(...), (array) Settings::get(self::NS, 'custom', [])), fn ($i) => $i['label'] !== '' && $i['tabs']));
    }

    public static function heading(): string
    {
        return trim((string) Settings::get(self::NS, 'custom_heading', ''));
    }

    /** @param  list<array<string, mixed>>  $items */
    public static function save(array $items, string $heading): void
    {
        $items = array_values(array_filter(array_map(self::normalize(...), $items), fn ($i) => $i['label'] !== '' && $i['tabs']));
        Settings::set(self::NS, 'custom', $items);
        Settings::set(self::NS, 'custom_heading', trim($heading) ?: null);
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
                'todo' => null,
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
            'tabs' => $tabs,
        ];
    }
}
