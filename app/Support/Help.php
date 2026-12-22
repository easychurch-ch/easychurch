<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Hilfe für Anwender: Themen mit Einleitung und Fragen/Antworten (Texte in lang/de/help.php).
 *   - Ganze Hilfe unter /help (Fragezeichen oben rechts), springt zum Thema der aktuellen Seite.
 *   - Kontexthilfe: blaues (i) neben dem Seitentitel (automatisch über die Route) und bei einzelnen Abschnitten (<x-help topic="…" />),
 *     ein Klick zeigt das Thema in einem Fenster.
 * Ein Thema ist sichtbar, wenn der Menüpunkt (menu) im Menü der Person steht und sie das Recht (can) hat.
 */
class Help
{
    /** @return array<string, array> alle Themen (Schlüssel => Thema) */
    public static function topics(): array
    {
        return (array) __('help.topics');
    }

    /** @return array<string, string> Bereiche der Hilfeseite (Schlüssel => Titel) */
    public static function areas(): array
    {
        return (array) __('help.areas');
    }

    public static function topic(string $key): ?array
    {
        $t = self::topics()[$key] ?? null;

        return is_array($t) ? $t + ['key' => $key, 'intro' => '', 'faq' => []] : null;
    }

    /** Thema der aktuellen Seite (Route, bei Bedarf mit ?view=…), sonst null. */
    public static function forRequest(): ?string
    {
        $route = request()->route()?->getName();
        if (! $route) {
            return null;
        }
        $view = (string) request()->query('view', '');
        $plain = null;
        foreach (self::topics() as $key => $t) {
            foreach ((array) ($t['routes'] ?? []) as $r) {
                [$name, $want] = array_pad(explode('?view=', $r, 2), 2, null);
                if (! request()->routeIs($name)) {
                    continue;
                }
                if ($want !== null) {
                    if ($want === $view) {
                        return $key;
                    }
                } elseif ($plain === null) {
                    $plain = $key;
                }
            }
        }

        return $plain;
    }

    /** Darf die Person das Thema sehen (Menüpunkt vorhanden, Recht vorhanden)? */
    public static function visible(array $topic, ?User $user, ?array $nav = null): bool
    {
        if (! $user) {
            return false;
        }
        if (! empty($topic['can']) && ! Gate::forUser($user)->any((array) $topic['can'])) {
            return false;
        }
        $menu = $topic['menu'] ?? null;
        if ($menu === null) {
            return true;
        }
        $nav ??= Navigation::for($user);
        if ($menu === 'admin') {
            return (bool) ($nav['management'] || $nav['system']);
        }
        if ($menu === 'infrastructure') {
            return (bool) $nav['infrastructure'];
        }
        if ($menu === 'member') {
            return ! $user->isVisitor();
        }

        return collect($nav['main'])->contains('key', $menu);
    }

    /**
     * Sichtbare Themen nach Bereichen für die Hilfeseite.
     *
     * @return list<array{key: string, title: string, topics: list<array>}>
     */
    public static function grouped(?User $user): array
    {
        $nav = $user ? Navigation::for($user) : null;
        $out = [];
        foreach (self::areas() as $area => $title) {
            $topics = [];
            foreach (self::topics() as $key => $t) {
                if (($t['area'] ?? '') === $area && self::visible($t, $user, $nav)) {
                    $topics[] = self::topic($key);
                }
            }
            if ($topics) {
                $out[] = ['key' => $area, 'title' => $title, 'topics' => $topics];
            }
        }

        return $out;
    }
}
