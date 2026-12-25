<?php

namespace App\Modules\Keys;

use App\Support\Settings;

/**
 * Name des Schlüssels im Schliesssystem: eine Schablone für alle Systeme, zum Beispiel «{Nachname}, {Vorname} (Kirche)» → «Muster, Anna (Kirche)».
 * Name und Nummer zusammen bezeichnen dort eine Karte oder ein Medium. Die Plugins zum Schliesssystem bekommen den fertigen Namen über die Plugin-API
 * (AccessExport, `key_name`) und bauen ihn nie selbst.
 */
class KeyName
{
    public const DEFAULT = '{Nachname}, {Vorname}';

    public static function template(): string
    {
        return (string) Settings::get('keys', 'name_template', self::DEFAULT);
    }

    /** Schablone in einheitlicher Schreibweise; null, wenn ein Platzhalter fehlt oder unbekannt ist. Ohne beide wären Personen nicht zu unterscheiden. */
    public static function normalize(string $template): ?string
    {
        $t = self::clean((string) preg_replace(['/\{\s*nachname\s*\}/iu', '/\{\s*vorname\s*\}/iu'], ['{Nachname}', '{Vorname}'], $template));
        $rest = str_replace(['{Nachname}', '{Vorname}'], '', $t);

        return str_contains($t, '{Nachname}') && str_contains($t, '{Vorname}') && ! preg_match('/[{}]/', $rest) ? $t : null;
    }

    /** Name für eine Person. Ohne Vor- und Nachnamen (gelöschte Person) gibt es keinen. */
    public static function for(?string $first, ?string $last, ?string $template = null): ?string
    {
        [$first, $last] = [self::clean((string) $first), self::clean((string) $last)];
        if ($first === '' && $last === '') {
            return null;
        }
        $name = strtr($template ?? self::template(), ['{Nachname}' => $last, '{Vorname}' => $first]);
        if ($first === '' || $last === '') {
            // Fehlt ein Teil, bleibt sonst das Komma übrig: «Muster, (Kirche)»
            $name = (string) preg_replace(['/^[\s,]+|[\s,]+$/u', '/[\s,]+(?=\()/u'], ['', ' '], $name);
        }

        return self::clean($name);
    }

    /** Derselbe Name als SQL-Ausdruck für Listen; $first und $last sind Spalten. Leer, wenn beide fehlen. */
    public static function sql(string $first, string $last): string
    {
        $template = self::template();
        [$f, $l] = ["trim(coalesce({$first}, ''))", "trim(coalesce({$last}, ''))"];
        // Platzhalter als Steuerzeichen durch for() schicken: So gelten die Regeln für fehlende Teile hier genau gleich
        $concat = function (?string $name) use ($f, $l): string {
            $parts = array_filter(preg_split('/([\x01\x02])/', (string) $name, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [], fn ($p) => $p !== '');

            // Fester Text als Hex, damit Anführungs- und Fragezeichen der Schablone das SQL nicht stören
            return 'concat('.implode(', ', array_map(fn ($p) => match ($p) { "\x01" => $f, "\x02" => $l, default => '_utf8mb4 0x'.bin2hex($p) }, $parts)).')';
        };

        return "case when {$f} <> '' and {$l} <> '' then ".$concat(self::for("\x01", "\x02", $template))." when {$l} <> '' then ".$concat(self::for('', "\x02", $template))
            ." when {$f} <> '' then ".$concat(self::for("\x01", '', $template)).' end';
    }

    private static function clean(string $s): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $s));
    }
}
