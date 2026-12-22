<?php

namespace App\Support;

use App\Models\User;

/**
 * Tutorial durch das Portal: startet beim ersten Login von selbst und erklärt Kacheln, Menüpunkte und die Kopfzeile (Texte in lang/de/tour.php).
 *   - Gemerkt pro Konto in users.tour_seen. Wer es als Besucher gesehen hat, bekommt es nach der Freischaltung einmal ganz.
 *   - Von Hand starten: Portal mit ?tour=1 (Knopf in der Hilfe).
 * Es kommen nur Bereiche vor, die im Menü der Person stehen.
 */
class Tour
{
    public const FULL = 'full';

    public const VISITOR = 'visitor';

    /** Kachel im Portal je Menüpunkt (Name der Kachel in HomeController). */
    private const TILES = ['overview' => 'Übersicht', 'people' => 'Personen', 'groups' => 'Gruppen', 'events' => 'Termine', 'reservations' => 'Reservationen', 'rota' => 'Dienstplan', 'chat' => 'Austausch'];

    /** Soll das Tutorial von selbst starten? */
    public static function due(User $user): bool
    {
        // Mit angenommener Identität nie; ohne Spalte (Datenbank-Anpassung beim Update steht noch aus) auch nicht
        if (Impersonation::active() || ! array_key_exists('tour_seen', $user->getAttributes())) {
            return false;
        }

        return $user->tour_seen === null || ($user->tour_seen === self::VISITOR && ! $user->isVisitor());
    }

    public static function markSeen(User $user): void
    {
        if (Impersonation::active()) {
            return;
        }
        $user->forceFill(['tour_seen' => $user->isVisitor() ? self::VISITOR : self::FULL])->save();
    }

    /**
     * Schritte des Tutorials. target: CSS-Selektoren der hervorgehobenen Elemente; Schritte, von denen keines sichtbar ist
     * (z. B. die Seitenleiste auf dem Handy), lässt public/js/tour.js aus.
     *
     * @return list<array{title: string, text: string, items: list<array{0: string, 1: string}>, target: list<string>}>
     */
    public static function steps(User $user): array
    {
        $nav = Navigation::for($user);
        $visitor = $user->isVisitor();
        $staff = $user->hasTier('staff') && \Illuminate\Support\Facades\Gate::forUser($user)->allows('people.read');
        $steps = [
            self::step('welcome', [], [], ['name' => $user->name]),
            self::step('tiles', ['.app-grid']),
            self::step('menu', ['#sidebar']),
            self::step('menuMobile', ['.bottom-nav']),
        ];

        foreach ($nav['main'] as $i) {
            if (! isset(self::TILES[$i['key']])) {
                continue;
            }
            $texts = (array) __('tour.children.'.$i['key']);
            $items = [];
            foreach ($i['children'] as $c) {
                if (isset($texts[$c['key']])) {
                    $items[] = [$c['label'], $texts[$c['key']]];
                }
            }
            $key = in_array($i['key'], ['people', 'groups'], true) && ! $staff ? $i['key'].'Limited' : $i['key'];
            $steps[] = ['title' => $i['label']] + self::step($key, [self::tile(self::TILES[$i['key']]), '#sidebar [data-nav="'.$i['key'].'"]'], $items);
        }

        // Abschnitte des Menüs mit Plugins, eigenen Menüpunkten und Synology-Diensten
        $sections = array_merge($nav['sections'], $nav['extra'] ? [['label' => 'Weitere Apps', 'items' => $nav['extra']]] : []);
        if ($sections && ! $visitor) {
            $steps[] = self::step('sections', array_map(fn ($s) => self::tile($s['label']), $sections),
                array_map(fn ($s) => [$s['label'], implode(', ', array_column($s['items'], 'label'))], $sections));
        }
        if (! $visitor) {
            $steps[] = self::step('news', ['.app-card:has([data-news-open])']);
        }
        $steps[] = self::step('mode', ['#mode-btn']);
        $steps[] = self::step('bell', ['#bell-btn']);
        $steps[] = self::step('help', ['#help-btn']);
        $steps[] = self::step('user', ['#user-btn']);
        if ($nav['management'] || $nav['infrastructure'] || $nav['system']) {
            $steps[] = self::step('admin', ['#settings-btn']);
        }
        $steps[] = self::step($visitor ? 'endVisitor' : 'end', []);

        return $steps;
    }

    private static function step(string $key, array $target, array $items = [], array $replace = []): array
    {
        return ['title' => __("tour.steps.{$key}.0", $replace), 'text' => __("tour.steps.{$key}.1", $replace), 'items' => $items, 'target' => $target];
    }

    private static function tile(string $name): string
    {
        return '[data-tile="'.addcslashes($name, '"\\').'"]';
    }
}
