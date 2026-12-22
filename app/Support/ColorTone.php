<?php

namespace App\Support;

/**
 * Anzeigefarben zu einer Grundfarbe (z. B. der Termingruppen). Die Grundfarbe bleibt gespeichert, wie sie migriert oder gewählt wurde;
 * angezeigt wird je ein daraus berechneter Ton für das helle und das dunkle Design.
 *
 * Gerechnet wird in OKLCH: Der Farbton bleibt, nur die Helligkeit wird verschoben, bis die Schrift auf der Farbe gut lesbar ist.
 * Blasse Farben werden dabei kräftiger, sonst würden sie grau wirken.
 */
class ColorTone
{
    /** Schrift auf der Farbe: weiss im hellen, fast schwarz im dunklen Design (gleich wie --c-ink in app.css). */
    public const INK_LIGHT = '#ffffff';

    public const INK_DARK = '#14181f';

    /** WCAG AA verlangt 4.5; im dunklen Design mehr, damit sich die Farbe auch vom dunklen Hintergrund abhebt. */
    public const MIN_LIGHT = 4.6;

    public const MIN_DARK = 6.5;

    private const FALLBACK = '#777777';

    private const MAX_CHROMA = .15;   // so kräftig dürfen blasse Farben höchstens werden

    private const GRAY = .008;        // darunter ist es ein Grauton und bleibt grau

    /** @var array<string, array{light: string, dark: string}> */
    private static array $cache = [];

    /** @return array{light: string, dark: string} */
    public static function for(?string $base): array
    {
        $base = preg_match('/^#[0-9a-f]{6}$/i', (string) $base) ? strtolower($base) : self::FALLBACK;

        return self::$cache[$base] ??= [
            'light' => self::tone($base, .36, 1.0, self::INK_LIGHT, self::MIN_LIGHT, -.004),
            'dark' => self::tone($base, 0.0, .85, self::INK_DARK, self::MIN_DARK, .004),
        ];
    }

    /** Für style="…": app.css macht daraus je nach Design --c (Farbe) und --c-ink (Schrift darauf). */
    public static function css(?string $base): string
    {
        $t = self::for($base);

        return '--c-light:'.$t['light'].';--c-dark:'.$t['dark'];
    }

    /** Kontrast nach WCAG (1 bis 21). */
    public static function contrast(string $a, string $b): float
    {
        $lum = function (string $hex): float {
            [$r, $g, $b] = self::linear($hex);

            return .2126 * $r + .7152 * $g + .0722 * $b;
        };
        [$x, $y] = [$lum($a), $lum($b)];

        return (max($x, $y) + .05) / (min($x, $y) + .05);
    }

    private static function tone(string $base, float $min, float $max, string $ink, float $contrast, float $step): string
    {
        [$l0, $c0, $h] = self::toLch($base);
        $l = max($min, min($max, $l0));
        $hex = $l === $l0 ? $base : self::shifted($l0, $c0, $h, $l);
        while (self::contrast($hex, $ink) < $contrast && $l + $step >= 0 && $l + $step <= 1) {
            $l += $step;
            $hex = self::shifted($l0, $c0, $h, $l);
        }

        return $hex;
    }

    /** Gleicher Farbton bei anderer Helligkeit, mit demselben Anteil der dort möglichen Sättigung. */
    private static function shifted(float $l0, float $c0, float $h, float $l): string
    {
        if ($c0 < self::GRAY) {
            return self::toHex($l, 0, $h);
        }
        $share = min(1, $c0 / max(self::maxChroma($l0, $h), .0001));

        return self::toHex($l, min($share * self::maxChroma($l, $h), max($c0, self::MAX_CHROMA)), $h);
    }

    /** Grösste Sättigung, die der Bildschirm (sRGB) bei dieser Helligkeit zeigen kann. */
    private static function maxChroma(float $l, float $h): float
    {
        [$lo, $hi] = [0.0, .4];
        for ($i = 0; $i < 16; $i++) {
            $mid = ($lo + $hi) / 2;
            $rgb = self::toLinear($l, $mid, $h);
            if (min($rgb) >= -.0005 && max($rgb) <= 1.0005) {
                $lo = $mid;
            } else {
                $hi = $mid;
            }
        }

        return $lo;
    }

    /** @return array{float, float, float} */
    private static function linear(string $hex): array
    {
        return array_map(function (string $part): float {
            $v = hexdec($part) / 255;

            return $v <= .04045 ? $v / 12.92 : (($v + .055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));
    }

    /** @return array{float, float, float} Helligkeit 0–1, Sättigung, Farbton (Bogenmass) */
    private static function toLch(string $hex): array
    {
        [$r, $g, $b] = self::linear($hex);
        $l = (.4122214708 * $r + .5363325363 * $g + .0514459929 * $b) ** (1 / 3);
        $m = (.2119034982 * $r + .6806995451 * $g + .1073969566 * $b) ** (1 / 3);
        $s = (.0883024619 * $r + .2817188376 * $g + .6299787005 * $b) ** (1 / 3);
        $a = 1.9779984951 * $l - 2.4285922050 * $m + .4505937099 * $s;
        $bb = .0259040371 * $l + .7827717662 * $m - .8086757660 * $s;

        return [.2104542553 * $l + .7936177850 * $m - .0040720468 * $s, hypot($a, $bb), atan2($bb, $a)];
    }

    /** @return array{float, float, float} */
    private static function toLinear(float $l, float $c, float $h): array
    {
        [$a, $b] = [$c * cos($h), $c * sin($h)];
        $x = ($l + .3963377774 * $a + .2158037573 * $b) ** 3;
        $y = ($l - .1055613458 * $a - .0638541728 * $b) ** 3;
        $z = ($l - .0894841775 * $a - 1.2914855480 * $b) ** 3;

        return [
            4.0767416621 * $x - 3.3077115913 * $y + .2309699292 * $z,
            -1.2684380046 * $x + 2.6097574011 * $y - .3413193965 * $z,
            -.0041960863 * $x - .7034186147 * $y + 1.7076147010 * $z,
        ];
    }

    private static function toHex(float $l, float $c, float $h): string
    {
        return '#'.implode('', array_map(function (float $v): string {
            $v = max(0, min(1, $v));
            $v = $v <= .0031308 ? $v * 12.92 : 1.055 * $v ** (1 / 2.4) - .055;

            return str_pad(dechex((int) round($v * 255)), 2, '0', STR_PAD_LEFT);
        }, self::toLinear($l, $c, $h)));
    }
}
