<?php

namespace App\Support\Import;

/** CSV lesen (wie core/import/csv.ts): Zeichensatz, Trennzeichen erraten, Anführungszeichen, Zeilenumbrüche in Zellen. */
final class Csv
{
    public static function decode(string $bytes, string $encoding): string
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            $bytes = substr($bytes, 3);
        }
        if ($encoding === 'latin1' || ! mb_check_encoding($bytes, 'UTF-8')) {
            $bytes = mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }

        return $bytes;
    }

    /** Häufigstes Trennzeichen der ersten Zeile (; , Tab). */
    public static function guessDelimiter(string $text): string
    {
        $first = strtok($text, "\n") ?: '';
        $counts = [';' => substr_count($first, ';'), ',' => substr_count($first, ','), "\t" => substr_count($first, "\t")];
        arsort($counts);

        return array_key_first($counts);
    }

    /** @return list<list<string>> */
    public static function parse(string $text, string $delimiter): array
    {
        $rows = [];
        $row = [];
        $cell = '';
        $quoted = false;
        $len = strlen($text);
        for ($i = 0; $i < $len; $i++) {
            $c = $text[$i];
            if ($quoted) {
                if ($c === '"') {
                    if (($text[$i + 1] ?? '') === '"') {
                        $cell .= '"';
                        $i++;
                    } else {
                        $quoted = false;
                    }
                } else {
                    $cell .= $c;
                }

                continue;
            }
            if ($c === '"' && $cell === '') {
                $quoted = true;
            } elseif ($c === $delimiter) {
                $row[] = $cell;
                $cell = '';
            } elseif ($c === "\n" || $c === "\r") {
                if ($c === "\r" && ($text[$i + 1] ?? '') === "\n") {
                    $i++;
                }
                $row[] = $cell;
                $cell = '';
                if (array_filter($row, fn ($x) => $x !== '') !== []) {
                    $rows[] = $row;
                }
                $row = [];
            } else {
                $cell .= $c;
            }
        }
        if ($cell !== '' || $row !== []) {
            $row[] = $cell;
            if (array_filter($row, fn ($x) => $x !== '') !== []) {
                $rows[] = $row;
            }
        }

        return $rows;
    }

    /** Erste Zeile = Kopf. @return array{header: list<string>, records: list<array<string, string>>} */
    public static function records(string $bytes, string $encoding = 'utf8', string $delimiter = 'auto'): array
    {
        $text = self::decode($bytes, $encoding);
        $rows = self::parse($text, $delimiter === 'auto' ? self::guessDelimiter($text) : $delimiter);
        $header = array_map(fn ($h) => trim($h), array_shift($rows) ?? []);
        $records = array_map(function ($r) use ($header) {
            $o = [];
            foreach ($header as $i => $h) {
                $o[$h] = $r[$i] ?? '';
            }

            return $o;
        }, $rows);

        return ['header' => $header, 'records' => $records];
    }
}
