<?php
declare(strict_types=1);

namespace App\Support;

/** Linien-Symbole (24er Raster), übernommen aus dem Prototyp (legacy/src/Icon.php). */
final class Icon
{
    private const P = [
        'grid' => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>',
        'home' => '<path d="M3 11.2 12 3.5l9 7.7V20a1 1 0 0 1-1 1h-5.2v-6h-5.6v6H4a1 1 0 0 1-1-1z" fill="currentColor" stroke="none"/>',
        'person' => '<rect x="4" y="3" width="16" height="18" rx="2.5"/><circle cx="12" cy="10" r="3"/><path d="M7.5 17.5c.8-2 2.5-3 4.5-3s3.7 1 4.5 3"/>',
        'calendar' => '<path fill-rule="evenodd" fill="currentColor" stroke="none" d="M5.5 5h13a2 2 0 0 1 2 2v11.5a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2zM6.5 11v2.4h2.6V11zm4.2 0v2.4h2.6V11zm4.2 0v2.4h2.6V11zM6.5 15v2.4h2.6V15zm4.2 0v2.4h2.6V15z"/><path d="M8 3v3.5M16 3v3.5"/>',
        'cal' => '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M8 3v4M16 3v4M3.5 10h17M7.5 14h2M11 14h2M14.5 14h2M7.5 17h2M11 17h2"/>',
        'building' => '<path fill-rule="evenodd" fill="currentColor" stroke="none" d="M6 3h12a1 1 0 0 1 1 1v17H5V4a1 1 0 0 1 1-1zM8 6v2.4h2.4V6zm5.6 0v2.4H16V6zM8 10.5v2.4h2.4v-2.4zm5.6 0v2.4H16v-2.4zM10.5 16v5h3v-5z"/>',
        'list' => '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1.2" fill="currentColor"/><circle cx="4.5" cy="12" r="1.2" fill="currentColor"/><circle cx="4.5" cy="18" r="1.2" fill="currentColor"/>',
        'finder' => '<rect x="3.5" y="4" width="17" height="16.5" rx="2"/><path d="M3.5 9h17M9 9v11.5M14.5 9v11.5M3.5 14.5h17"/><path d="m10.8 16.6 1.6 1.6 3-3.2"/>',
        'moon' => '<path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M2.5 12h2M19.5 12h2M5.3 5.3l1.4 1.4M17.3 17.3l1.4 1.4M5.3 18.7l1.4-1.4M17.3 6.7l1.4-1.4"/>',
        'user' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="10" r="3"/><path d="M6.5 18.5c1.2-2 3.1-3 5.5-3s4.3 1 5.5 3"/>',
        'info' => '<path fill-rule="evenodd" fill="currentColor" stroke="none" d="M12 2a10 10 0 1 1 0 20 10 10 0 0 1 0-20zm-1.2 8.6V17h2.4v-6.4zm0-3.8v2.3h2.4V6.8z"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9.4 9.3a2.7 2.7 0 0 1 5.2 1c0 1.8-2.6 2.3-2.6 3.9"/><circle cx="12" cy="17.3" r=".6" fill="currentColor"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.6 3.7 5.6 3.7 9s-1.2 6.4-3.7 9c-2.5-2.6-3.7-5.6-3.7-9S9.5 5.6 12 3z"/>',
        'author' => '<circle cx="12" cy="7.5" r="4.5" fill="currentColor" stroke="none"/><path d="M3.5 21c.7-4.2 4-7 8.5-7s7.8 2.8 8.5 7z" fill="currentColor" stroke="none"/>',
        'download' => '<path d="M12 3.5v12M7 10.5l5 5 5-5M4.5 20.5h15"/>',
        'chev-left' => '<path d="m14.5 6-6 6 6 6"/>',
        'chev-right' => '<path d="m9.5 6 6 6-6 6"/>',
        'chev-down' => '<path d="m6 9.5 6 6 6-6"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'lock' => '<path d="M7 10V7.5a5 5 0 0 1 10 0V10" fill="none"/><rect x="4.5" y="10" width="15" height="11" rx="2" fill="currentColor" stroke="none"/>',
        'check' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
        'filter' => '<path d="M3.5 4.5h17l-6.5 8v6l-4 2v-8z"/>',
        'chat' => '<path d="M4 5h16v11H9l-5 4z" fill="currentColor" stroke="none"/>',
        'week' => '<rect x="3.5" y="4" width="7" height="7" rx="1" fill="currentColor" stroke="none"/><rect x="13.5" y="4" width="7" height="4" rx="1" fill="currentColor" stroke="none"/><rect x="3.5" y="13" width="7" height="7" rx="1" fill="currentColor" stroke="none"/><rect x="13.5" y="10" width="7" height="10" rx="1" fill="currentColor" stroke="none"/>',
        'settings' => '<defs><mask id="ec-cog"><rect width="24" height="24" fill="#fff"/><circle cx="12" cy="12" r="3.1" fill="#000"/></mask></defs><g fill="currentColor" stroke="none" mask="url(#ec-cog)"><circle cx="12" cy="12" r="7.6"/><rect x="10.1" y="1.6" width="3.8" height="4.6" rx="0.9" transform="rotate(0 12 12)"/><rect x="10.1" y="1.6" width="3.8" height="4.6" rx="0.9" transform="rotate(45 12 12)"/><rect x="10.1" y="1.6" width="3.8" height="4.6" rx="0.9" transform="rotate(90 12 12)"/><rect x="10.1" y="1.6" width="3.8" height="4.6" rx="0.9" transform="rotate(135 12 12)"/><rect x="10.1" y="1.6" width="3.8" height="4.6" rx="0.9" transform="rotate(180 12 12)"/><rect x="10.1" y="1.6" width="3.8" height="4.6" rx="0.9" transform="rotate(225 12 12)"/><rect x="10.1" y="1.6" width="3.8" height="4.6" rx="0.9" transform="rotate(270 12 12)"/><rect x="10.1" y="1.6" width="3.8" height="4.6" rx="0.9" transform="rotate(315 12 12)"/></g>',
        'logout' => '<path d="M15 4h4a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1h-4M10 8l-4 4 4 4M6 12h10"/>',
        'trash' => '<path d="M4.5 7h15M9.5 7V4.5h5V7M6.5 7l1 13h9l1-13"/>',
        'archive' => '<rect x="3.5" y="4.5" width="17" height="4.5" rx="1"/><path d="M5 9v10.5h14V9M10 13h4"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
        'database' => '<ellipse cx="12" cy="5.5" rx="7.5" ry="2.5"/><path d="M4.5 5.5v13c0 1.4 3.4 2.5 7.5 2.5s7.5-1.1 7.5-2.5v-13M4.5 12c0 1.4 3.4 2.5 7.5 2.5s7.5-1.1 7.5-2.5"/>',
        'bell' => '<path d="M6 16.5V11a6 6 0 0 1 12 0v5.5l1.5 2h-15z"/><path d="M10 20.5a2.2 2.2 0 0 0 4 0"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6.5 8.5 6.5 8.5-6.5"/>',
        'phone' => '<path d="M5 4h3.5l1.7 4.3-2.2 1.4a11 11 0 0 0 6.3 6.3l1.4-2.2L20 15.5V19a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
        'book' => '<path d="M12 6.5C10 5 7 4.5 3.5 5v13.5c3.5-.5 6.5 0 8.5 1.5 2-1.5 5-2 8.5-1.5V5C17 4.5 14 5 12 6.5zM12 6.5V20"/>',
        'user-login' => '<path d="M5 6.5a9 9 0 1 1 0 11"/><path d="M1.5 12H9M6.5 9.5 9 12l-2.5 2.5"/><circle cx="15" cy="9.3" r="2.6" fill="currentColor" stroke="none"/><path d="M11 17c.4-2.4 2-3.4 4-3.4s3.6 1 4 3.4z" fill="currentColor" stroke="none"/>',
        'user-invite' => '<path d="M5 6.5a9 9 0 1 1 0 11"/><rect x="1" y="9" width="9" height="6.5" rx="1"/><path d="m1.5 9.8 4 3 4-3"/><circle cx="15.5" cy="9.3" r="2.4" fill="currentColor" stroke="none"/><path d="M12.5 17c.3-2.4 1.5-3.4 3-3.4s2.9 1 3.4 3.4z" fill="currentColor" stroke="none"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5"/><path d="M16 4.8a3.5 3.5 0 0 1 0 6.4M18 14.8c2 .7 3.2 2.4 3.5 5.2"/>',
        'user-plus' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5M19 8v6M16 11h6"/>',
        'megaphone' => '<path d="M4 10v4h3l8 4V6L7 10H4zM18 9.5a4 4 0 0 1 0 5"/>',
        'arrow-up' => '<path d="M12 19V5M6 11l6-6 6 6"/>',
        'arrow-down' => '<path d="M12 5v14M6 13l6 6 6-6"/>',
        'shield' => '<path d="M12 3 4.5 6v5.5c0 4.5 3.2 8 7.5 9.5 4.3-1.5 7.5-5 7.5-9.5V6z"/>',
        'upload' => '<path d="M12 15.5v-12M7 8.5l5-5 5 5M4.5 20.5h15"/>',
        'scroll' => '<path d="M7 3.5h10.5a2 2 0 0 1 2 2V18a2.5 2.5 0 0 1-2.5 2.5H7.5A2.5 2.5 0 0 1 5 18v-1.5h9.5V18a2.5 2.5 0 0 0 2.5 2.5M7 3.5a2 2 0 0 0-2 2V8h2M9 8h6.5M9 12h6.5"/>',
        'activity' => '<path d="M3 12h4l3-7 4 14 3-7h4"/>',
        'key' => '<circle cx="8" cy="15" r="4.5"/><path d="m11.2 11.8 8.8-8.8M16.5 6.5l2.5 2.5M14 9l2 2"/>',
        'palette' => '<path d="M12 3a9 9 0 1 0 0 18c1.2 0 1.8-.8 1.8-1.7 0-1.2-1-1.6-1-2.7 0-1 .8-1.6 1.8-1.6H17a4 4 0 0 0 4-4C21 6.6 17 3 12 3z"/><circle cx="7.5" cy="11.5" r="1.2" fill="currentColor"/><circle cx="10" cy="7.5" r="1.2" fill="currentColor"/><circle cx="14.5" cy="7.5" r="1.2" fill="currentColor"/>',
        'fields' => '<path d="M4 6h10M4 12h7M4 18h10M17 9l3 3-3 3M20 12h-6"/>',
        'arrow-left' => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 3 3 5-6"/>',
        'x' => '<path d="M6 6l12 12M18 6 6 18"/>',
        'printer' => '<path d="M7 9V3.5h10V9"/><rect x="3.5" y="9" width="17" height="8" rx="2"/><path d="M7 14h10v6.5H7z" fill="var(--icon-cut,#fff)"/>',
        'grip' => '<circle cx="9" cy="6" r="1.3"/><circle cx="15" cy="6" r="1.3"/><circle cx="9" cy="12" r="1.3"/><circle cx="15" cy="12" r="1.3"/><circle cx="9" cy="18" r="1.3"/><circle cx="15" cy="18" r="1.3"/>',
        'puzzle' => '<path d="M10 4.5a2 2 0 1 1 4 0V6h3.5a1 1 0 0 1 1 1v3.5H17a2 2 0 1 0 0 4h1.5V18a1 1 0 0 1-1 1H14v-1.5a2 2 0 1 0-4 0V19H6.5a1 1 0 0 1-1-1v-3.5H7a2 2 0 1 0 0-4H5.5V7a1 1 0 0 1 1-1H10z"/>',
        'card' => '<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h4"/>',
        'folder' => '<path d="M3.5 7a2 2 0 0 1 2-2h4l2 2.5h7a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2z"/>',
        'music' => '<path d="M9 18V5.5l11-2V16"/><circle cx="6.5" cy="18" r="2.5"/><circle cx="17.5" cy="16" r="2.5"/>',
        'doc' => '<path d="M6 3h8l4.5 4.5V20a1 1 0 0 1-1 1H6a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/><path d="M14 3v4.5h4.5M8.5 12h7M8.5 15.5h7"/>',
        'image' => '<rect x="3.5" y="4.5" width="17" height="15" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="m4 18 5-5 3.5 3.5 2.5-2.5 5 4.5"/>',
        'more' => '<circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/>',
        'external' => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
    ];

    public static function svg(string $name, int $size = 16, string $class = 'ic'): string
    {
        $p = self::P[$name] ?? self::P['info'];
        return '<svg class="' . $class . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
    }
}
