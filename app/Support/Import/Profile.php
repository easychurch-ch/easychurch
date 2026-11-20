<?php

namespace App\Support\Import;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Importprofil (ADR-0008), als JSON aus- und einlesbar – dasselbe Format wie in myChurchPortal.
 * `formatVersion` nie ändern, sondern neue Versionen zusätzlich lesen.
 */
final class Profile
{
    public const FORMAT_VERSION = 1;

    public const TEMPLATE = [
        'formatVersion' => 1,
        'source' => 'excel',
        'description' => 'Beispiel: Personenliste aus Excel (CSV, Semikolon)',
        'formats' => [[
            'key' => 'personen',
            'target' => 'people.person',
            'file' => '*.csv',
            'delimiter' => 'auto',
            'encoding' => 'utf8',
            'dateFormat' => 'dmy',
            'externalId' => 'Nr',
            'match' => [],
            'mode' => 'upsert',
            'defaults' => ['status' => 'member'],
            'columns' => [
                ['column' => 'Vorname', 'field' => 'firstName'],
                ['column' => 'Name', 'field' => 'lastName'],
                ['column' => 'Geburtsdatum', 'field' => 'birthDate'],
                ['column' => 'Geschlecht', 'field' => 'gender', 'map' => ['m' => 'male', 'w' => 'female']],
            ],
        ]],
    ];

    /**
     * Prüft und ergänzt Standardwerte.
     *
     * @throws ValidationException
     */
    public static function validate(array $p): array
    {
        $v = Validator::make($p, [
            'formatVersion' => ['required', Rule::in([self::FORMAT_VERSION])],
            'source' => ['required', 'regex:/^[a-z][a-z0-9_-]*$/'],
            'description' => ['nullable', 'string'],
            'formats' => ['required', 'array', 'min:1'],
            'formats.*.key' => ['required', 'regex:/^[a-z][a-z0-9_]*$/'],
            'formats.*.target' => ['required', 'string'],
            'formats.*.file' => ['required', 'string'],
            'formats.*.delimiter' => ['nullable', Rule::in([';', ',', "\t", 'auto'])],
            'formats.*.encoding' => ['nullable', Rule::in(['utf8', 'latin1'])],
            'formats.*.dateFormat' => ['nullable', Rule::in(['iso', 'dmy'])],
            'formats.*.externalId' => ['nullable', 'string'],
            'formats.*.match' => ['nullable', 'array'],
            'formats.*.mode' => ['nullable', Rule::in(['upsert', 'create', 'update'])],
            'formats.*.defaults' => ['nullable', 'array'],
            'formats.*.columns' => ['required', 'array', 'min:1'],
            'formats.*.columns.*.column' => ['required', 'string'],
            'formats.*.columns.*.field' => ['required', 'string'],
            'formats.*.columns.*.map' => ['nullable', 'array'],
            'formats.*.columns.*.default' => ['nullable', 'string'],
        ], [], ['formatVersion' => 'formatVersion', 'source' => 'Quelle']);
        $v->validate();

        $p['formats'] = array_map(fn ($f) => $f + [
            'delimiter' => 'auto', 'encoding' => 'utf8', 'dateFormat' => 'iso', 'externalId' => null,
            'match' => [], 'mode' => 'upsert', 'defaults' => [],
        ], $p['formats']);

        return $p;
    }

    /** Passt der Dateiname zum Muster (* = beliebig, ohne Gross/Klein)? */
    public static function fileMatches(string $pattern, string $name): bool
    {
        $re = '/^'.str_replace('\*', '.*', preg_quote($pattern, '/')).'$/i';

        return (bool) preg_match($re, $name);
    }

    /**
     * Rohwert einer Zelle in den Feldtyp umwandeln (null = leer). Verweise bleiben Fremd-IDs.
     *
     * @throws InvalidArgumentException
     */
    public static function convert(array $f, string $raw, string $dateFormat): string|int|float|bool|null
    {
        $v = trim($raw);
        if ($v === '') {
            return null;
        }
        switch ($f['type']) {
            case 'number':
                $n = str_replace(["'", ' ', ','], ['', '', '.'], $v);

                return is_numeric($n) ? 0 + $n : throw new InvalidArgumentException("„{$v}“ ist keine Zahl");
            case 'date':
                // ISO (auch mit Uhrzeit) wird immer erkannt, ebenso 14.03.2026; dateFormat dient der Dokumentation des Profils
                if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T].*)?$/', $v, $m)) {
                    [$y, $mo, $d] = [$m[1], $m[2], $m[3]];
                } elseif (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2,4})$/', $v, $m)) {
                    [$d, $mo, $y] = [$m[1], $m[2], strlen($m[3]) === 2 ? '19'.$m[3] : $m[3]];
                } else {
                    throw new InvalidArgumentException("„{$v}“ ist kein Datum");
                }

                return checkdate((int) $mo, (int) $d, (int) $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : throw new InvalidArgumentException("„{$v}“ ist kein gültiges Datum");
            case 'boolean':
                $l = mb_strtolower($v);
                if (in_array($l, ['1', 'ja', 'j', 'yes', 'true', 'x', 'on'], true)) {
                    return true;
                }
                if (in_array($l, ['0', 'nein', 'n', 'no', 'false', 'off'], true)) {
                    return false;
                }
                throw new InvalidArgumentException("„{$v}“ ist kein Ja/Nein");
            case 'select':
                return in_array($v, $f['options'] ?? [], true) ? $v : throw new InvalidArgumentException("„{$v}“ ist keine erlaubte Auswahl (".implode(', ', $f['options'] ?? []).')');
            default:
                return $v;
        }
    }
}
