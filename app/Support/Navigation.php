<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Menü wie myChurchPortal (core/ui/nav.ts): Hauptmenü und Administration (Zahnrad) mit zwei Abschnitten:
 *   Verwaltung          – Sekretariat: Benutzer, Rollen, Protokoll …
 *   Systemadministration – IT, privilegierte Rechte: System, Migration, Design, Einstellungen …
 * Ein Eintrag erscheint nur mit Mindeststufe und (einem der) Rechte.
 */
class Navigation
{
    private const ICONS = [
        'portal' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
        'people' => '<rect x="3" y="4" width="18" height="18" rx="2"/><circle cx="12" cy="11" r="3"/><path d="M7 20a5 5 0 0 1 10 0"/><path d="M8 2v2M16 2v2"/>',
        'users' => '<circle cx="9" cy="8" r="4"/><path d="M2 21a7 7 0 0 1 14 0"/><path d="M16 4a4 4 0 0 1 0 8M22 21a7 7 0 0 0-4-6.3"/>',
        'roles' => '<path d="M12 2 4 5v6c0 5 3.5 9.5 8 11 4.5-1.5 8-6 8-11V5z"/><path d="m9 12 2 2 4-4"/>',
        'audit' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
        'system' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
        'migration' => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/><path d="M3 12c0 1.66 4 3 9 3s9-1.34 9-3"/>',
        'design' => '<circle cx="13.5" cy="6.5" r="1.5"/><circle cx="17.5" cy="10.5" r="1.5"/><circle cx="8.5" cy="7.5" r="1.5"/><circle cx="6.5" cy="12.5" r="1.5"/><path d="M12 2a10 10 0 0 0 0 20c1.1 0 2-.9 2-2 0-.5-.2-1-.5-1.3-.3-.4-.5-.8-.5-1.3 0-1.1.9-2 2-2h2.4A5.6 5.6 0 0 0 22 9.8C22 5.5 17.5 2 12 2z"/>',
        'settings' => '<path d="M4 21v-7M4 10V3M12 21v-9M12 8V3M20 21v-5M20 12V3M1 14h6M9 8h6M17 16h6"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'import' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m17 8-5-5-5 5M12 3v12"/>',
        'fields' => '<path d="M11 12H3M16 6H3M16 18H3M18 9v6M21 12h-6"/>',
        'back' => '<path d="m12 19-7-7 7-7M19 12H5"/>',
    ];

    /** Einträge: [Route, aktiv bei, Text, Icon, Mindeststufe, Rechte (eines genügt) oder null, Gruppe] */
    private static function items(): array
    {
        return [
            ['home', 'home', __('nav.portal'), 'portal', 'community', null, 'main'],
            ['people.index', 'people.*', __('nav.people'), 'people', 'staff', ['people.read'], 'main'],

            ['admin.users', 'admin.users*', __('nav.users'), 'users', 'staff', ['admin.users'], 'management'],
            ['admin.roles', 'admin.roles*', __('nav.roles'), 'roles', 'staff', ['admin.roles'], 'management'],
            ['admin.import', 'admin.import*', __('nav.import'), 'import', 'staff', ['admin.import'], 'management'],
            ['admin.audit', 'admin.audit*', __('nav.audit'), 'audit', 'staff', ['admin.audit', 'admin.system'], 'management'],

            ['admin.system', 'admin.system*', __('nav.system'), 'system', 'staff', ['admin.system'], 'system'],
            ['admin.migration', 'admin.migration*', __('nav.migration'), 'migration', 'admin', null, 'system'],
            ['admin.design', 'admin.design*', __('nav.design'), 'design', 'staff', ['admin.design'], 'system'],
            ['admin.fields', 'admin.fields*', __('nav.fields'), 'fields', 'staff', ['admin.fields'], 'system'],
            ['admin.settings', 'admin.settings*', __('nav.settings'), 'settings', 'staff', ['admin.settings'], 'system'],
        ];
    }

    public static function icon(string $name): string
    {
        return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.(self::ICONS[$name] ?? '').'</svg>';
    }

    /** @return array{main: list<array>, management: list<array>, system: list<array>} */
    public static function for(?User $user): array
    {
        $out = ['main' => [], 'management' => [], 'system' => []];
        if (! $user) {
            return $out;
        }
        foreach (self::items() as [$route, $active, $label, $icon, $tier, $perms, $group]) {
            if (! $user->hasTier($tier) || ($perms && ! Gate::forUser($user)->any($perms))) {
                continue;
            }
            $out[$group][] = ['url' => route($route), 'active' => request()->routeIs($active), 'label' => $label, 'icon' => $icon];
        }

        return $out;
    }
}
