<?php

namespace App\Support\Security;

/** Ergebnis einer einzelnen Prüfung. Was sich nicht zuverlässig prüfen lässt, ist «unknown» und nie «ok». */
class Finding
{
    /** Reihenfolge = Dringlichkeit in der Anzeige */
    public const STATUS = ['fail' => 'Handeln', 'warn' => 'Prüfen', 'unknown' => 'nicht prüfbar', 'info' => 'Hinweis', 'ok' => 'in Ordnung'];

    /** @return array{key: string, label: string, status: string, info: string, help: string} help: was zu tun ist, nur wenn nicht in Ordnung */
    public static function make(string $key, string $label, string $status, string $info, string $help = ''): array
    {
        return ['key' => $key, 'label' => $label, 'status' => $status, 'info' => $info, 'help' => $status === 'ok' ? '' : $help];
    }

    /** @param list<array> $findings @return list<array> dringendste zuerst */
    public static function sort(array $findings): array
    {
        $rank = array_flip(array_keys(self::STATUS));
        usort($findings, fn ($a, $b) => $rank[$a['status']] <=> $rank[$b['status']]);

        return $findings;
    }
}
