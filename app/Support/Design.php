<?php

namespace App\Support;

/**
 * Design der Instanz (wie core/design in myChurchPortal): drei Markenfarben (dunkel, mittel, hell) und Schrift.
 * Alle Farben der Oberfläche (Seitenleiste, Kacheln, Knöpfe) werden daraus gemischt.
 */
class Design
{
    /** Standard nach CD-Guide: Dunkelblau, Petrol, Lindgrün. */
    public const DEFAULT = ['dark' => '#283241', 'mid' => '#34829e', 'light' => '#afcd46', 'font' => 'montserrat'];

    public const PRESETS = [
        'cd' => ['label' => 'Dunkelblau, Petrol, Lindgrün (Standard)', 'dark' => '#283241', 'mid' => '#34829e', 'light' => '#afcd46'],
        'blue' => ['label' => 'Blau', 'dark' => '#1e2a4a', 'mid' => '#2f5fb3', 'light' => '#7fb3ff'],
        'green' => ['label' => 'Grün', 'dark' => '#1f3a2d', 'mid' => '#2e7d5b', 'light' => '#a3d977'],
        'violet' => ['label' => 'Violett', 'dark' => '#2b2245', 'mid' => '#6d5bd0', 'light' => '#f2a65a'],
        'stone' => ['label' => 'Stein', 'dark' => '#2f2a26', 'mid' => '#8a6f55', 'light' => '#e0b866'],
    ];

    public const FONTS = [
        'montserrat' => ['label' => 'Montserrat', 'css' => '"Montserrat", "Trebuchet MS", sans-serif'],
        'system' => ['label' => 'Systemschrift', 'css' => 'ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif'],
        'georgia' => ['label' => 'Georgia (Serifen)', 'css' => 'Georgia, "Times New Roman", serif'],
    ];

    /** @return array{dark: string, mid: string, light: string, font: string} */
    public static function current(): array
    {
        $v = (array) Settings::get(Settings::DESIGN, 'brand', []);
        $hex = fn ($x, $d) => is_string($x) && preg_match('/^#[0-9a-f]{6}$/i', $x) ? strtolower($x) : $d;

        return [
            'dark' => $hex($v['dark'] ?? null, self::DEFAULT['dark']),
            'mid' => $hex($v['mid'] ?? null, self::DEFAULT['mid']),
            'light' => $hex($v['light'] ?? null, self::DEFAULT['light']),
            'font' => isset(self::FONTS[$v['font'] ?? '']) ? $v['font'] : self::DEFAULT['font'],
        ];
    }

    /** CSS-Variablen für das Layout. */
    public static function css(?array $d = null): string
    {
        $d ??= self::current();

        // Variablen des Legacy-Designs: --navy (Seitenleiste, Text), --teal (aktiv, Links), --lime (Akzente)
        $font = self::FONTS[$d['font']]['css'];
        if ($d['font'] === 'montserrat') {
            $font = '"Montserrat Variable", '.$font;
        }
        // Standardwerte des Designs nicht überschreiben (sonst stimmen Dunkelmodus-Abstufungen nicht mehr)
        if ($d['dark'] === self::DEFAULT['dark'] && $d['mid'] === self::DEFAULT['mid'] && $d['light'] === self::DEFAULT['light']) {
            return ':root{--font:'.$font.'}';
        }

        return ':root{--navy:'.$d['dark'].';--teal:'.$d['mid'].';--lime:'.$d['light'].';--ink:'.$d['dark'].';--font:'.$font.'}'
            .'html[data-theme="dark"]{--ink:#e6e9ee}';
    }
}
