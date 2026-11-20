<?php

namespace App\Support\CustomFields;

use InvalidArgumentException;

/**
 * Werte von Zusatzfeldern prüfen und normalisieren (wie custom-fields/values.ts).
 * Gespeichert wird immer Text: Datum ISO, Zahl kanonisch, Mehrfachauswahl als JSON-Array,
 * Ja/Nein als "1" (Nein = kein Wert).
 */
final class FieldValue
{
    public const TYPES = ['text', 'longtext', 'number', 'date', 'select', 'multiselect', 'boolean', 'email', 'phone', 'url'];

    public const SENSITIVITY = ['public', 'internal', 'sensitive'];

    public const KEY_PATTERN = '/^[a-z][a-z0-9_]{0,39}$/';

    /** Erlaubte Typwechsel (verträglich). */
    public const TYPE_CHANGES = ['text' => ['longtext'], 'longtext' => ['text'], 'select' => ['multiselect']];

    /** Kurzname aus der Bezeichnung („Taufe am“ → taufe_am). */
    public static function keyFromLabel(string $label): string
    {
        $k = strtr(mb_strtolower($label), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $k = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $k) ?: $k;
        $k = trim(preg_replace('/[^a-z0-9]+/', '_', $k), '_');
        $k = substr($k, 0, 40);

        return preg_match('/^[a-z]/', $k) ? $k : substr('field_'.$k, 0, 40);
    }

    /**
     * Rohwert (Formular, Import) → gespeicherter Text oder null (leer).
     * $previous = bisheriger Wert: eine inzwischen entfernte Auswahl bleibt erlaubt, solange sie nicht geändert wird.
     *
     * @param  object  $f  Feld (label, type, options[], required)
     *
     * @throws InvalidArgumentException mit Meldung „Bezeichnung: Grund“
     */
    public static function validate(object $f, string|array|null $raw, ?string $previous = null): ?string
    {
        $values = array_values(array_filter(array_map(fn ($w) => trim((string) $w), is_array($raw) ? $raw : ($raw === null ? [] : [$raw])), fn ($w) => $w !== ''));
        $v = $values[0] ?? '';
        $options = (array) ($f->options ?? []);
        $empty = $f->type === 'multiselect' ? $values === [] : $v === '';
        $fail = fn (string $m) => throw new InvalidArgumentException("{$f->label}: {$m}");
        if ($empty) {
            if ($f->required && $f->type !== 'boolean') {
                $fail('Pflichtfeld');
            }

            return null;
        }

        switch ($f->type) {
            case 'text':
                return mb_strlen($v) > 500 ? $fail('höchstens 500 Zeichen') : $v;
            case 'longtext':
                $t = trim((string) (is_array($raw) ? ($raw[0] ?? '') : $raw));

                return mb_strlen($t) > 5000 ? $fail('höchstens 5000 Zeichen') : $t;
            case 'number':
                $n = str_replace(["'", ','], ['', '.'], $v);

                return is_numeric($n) ? (string) (0 + $n) : $fail('keine Zahl');
            case 'date':
                if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
                    [$y, $mo, $d] = [$m[1], $m[2], $m[3]];
                } elseif (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $v, $m)) {
                    [$y, $mo, $d] = [$m[3], $m[2], $m[1]];
                } else {
                    return $fail('kein Datum (JJJJ-MM-TT)');
                }

                return checkdate((int) $mo, (int) $d, (int) $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : $fail('ungültiges Datum');
            case 'select':
                return in_array($v, $options, true) || $v === $previous ? $v : $fail("„{$v}“ ist keine erlaubte Auswahl");
            case 'multiselect':
                $prev = $previous ? (array) json_decode($previous, true) : [];
                foreach ($values as $w) {
                    if (! in_array($w, $options, true) && ! in_array($w, $prev, true)) {
                        $fail("„{$w}“ ist keine erlaubte Auswahl");
                    }
                }
                $unique = array_values(array_unique($values));
                $rank = fn ($w) => ($i = array_search($w, $options, true)) === false ? count($options) : $i;
                usort($unique, fn ($a, $b) => $rank($a) <=> $rank($b));

                return json_encode($unique, JSON_UNESCAPED_UNICODE);
            case 'boolean':
                return in_array(mb_strtolower($v), ['1', 'on', 'true', 'yes', 'ja', 'j', 'x'], true) ? '1' : null;
            case 'email':
                return filter_var($v, FILTER_VALIDATE_EMAIL) ? mb_strtolower($v) : $fail('keine gültige E-Mail-Adresse');
            case 'phone':
                return preg_match('/^[+0-9 ()\/.-]{3,30}$/', $v) ? $v : $fail('keine gültige Telefonnummer');
            case 'url':
                $u = preg_match('#^https?://#i', $v) ? $v : "https://{$v}";

                return filter_var($u, FILTER_VALIDATE_URL) ? $u : $fail('keine gültige Adresse');
        }

        return $fail('unbekannter Typ');
    }

    /** Gespeicherten Text für die Anzeige. */
    public static function display(string $type, ?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($type) {
            'boolean' => $value === '1' ? __('customFields.yes') : '',
            'date' => \Illuminate\Support\Carbon::parse($value)->format('d.m.Y'),
            'multiselect' => implode(', ', (array) (json_decode($value, true) ?? [$value])),
            'number' => str_contains($value, '.') ? number_format((float) $value, 2, '.', "'") : number_format((float) $value, 0, '.', "'"),
            default => $value,
        };
    }
}
