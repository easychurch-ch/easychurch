<?php

namespace App\Modules\Access;

/**
 * Zuordnungsdatei «Team → Schliessgruppe» lesen. Zwei Formen:
 *   CSV:        Team;Schliessgruppe   (eine Zeile je Berechtigung, Kopfzeile freiwillig, auch Komma oder Tabulator)
 *   PowerShell: $teams["Team"] = "Schliessgruppe"
 * Aus einem Skript werden nur solche Zeilen gelesen, alles andere wird übergangen und nirgends gespeichert.
 */
class AccessFile
{
    /**
     * @return array{rows: list<array{0: string, 1: string}>, bad: list<int>} [Team, Schliessgruppe] und die Nummern nicht lesbarer Zeilen
     */
    public static function parse(string $content): array
    {
        $lines = preg_split('/\r\n|\r|\n/', self::utf8($content)) ?: [];
        $rows = [];
        $bad = [];
        $script = array_values(array_filter(array_map(self::assignment(...), $lines)));
        if ($script) {
            foreach ($script as [$team, $access]) {
                self::add($rows, $team, $access);
            }

            return ['rows' => array_values($rows), 'bad' => []];
        }
        $delimiter = self::delimiter($lines);
        $first = true;
        foreach ($lines as $i => $line) {
            if (trim($line, " \t;,") === '' || str_starts_with(ltrim($line), '#')) {
                continue;
            }
            $cells = array_map(fn ($c) => trim((string) $c), str_getcsv($line, $delimiter, '"', ''));
            $header = $first && preg_match('/^(team|gruppe)/iu', $cells[0]) && preg_match('/^schlie(ss|ß)gruppe/iu', $cells[1] ?? '');
            $first = false;
            if ($header) {
                continue;
            }
            if ($cells[0] === '' || ($cells[1] ?? '') === '' || mb_strlen($cells[0]) > 190 || mb_strlen($cells[1]) > 190) {
                $bad[] = $i + 1;

                continue;
            }
            self::add($rows, $cells[0], $cells[1]);
        }

        return ['rows' => array_values($rows), 'bad' => $bad];
    }

    /** @return array{0: string, 1: string}|null */
    private static function assignment(string $line): ?array
    {
        return preg_match('/^\s*\$\w+\s*\[\s*(["\'])(.{1,190}?)\1\s*\]\s*=\s*(["\'])(.{1,190}?)\3/u', $line, $m) ? [trim($m[2]), trim($m[4])] : null;
    }

    /** @param array<string, array{0: string, 1: string}> $rows */
    private static function add(array &$rows, string $team, string $access): void
    {
        if ($team !== '' && $access !== '') {
            $rows[mb_strtolower($team."\0".$access)] ??= [$team, $access];
        }
    }

    /** @param list<string> $lines */
    private static function delimiter(array $lines): string
    {
        $text = implode("\n", $lines);

        return str_contains($text, ';') ? ';' : (str_contains($text, "\t") ? "\t" : ',');
    }

    /** Excel und PowerShell speichern oft nicht als UTF-8. */
    private static function utf8(string $s): string
    {
        if (str_starts_with($s, "\xFF\xFE")) {
            return mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16LE');
        }
        if (str_starts_with($s, "\xFE\xFF")) {
            return mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16BE');
        }
        $s = str_starts_with($s, "\xEF\xBB\xBF") ? substr($s, 3) : $s;

        return mb_check_encoding($s, 'UTF-8') ? $s : mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
    }
}
