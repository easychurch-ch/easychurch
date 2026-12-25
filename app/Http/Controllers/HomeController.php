<?php

namespace App\Http\Controllers;

use App\Modules\Events\EventsRepo;
use App\Modules\Reservations\ReservationsRepo;
use App\Modules\Rota\RotaRepo;
use App\Modules\Portal\PortalLists;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Portal (Legacy: Pages::portal): Begrüssung und App-Kacheln mit Zählern und Direktlinks.
 * Gäste sehen das Portal auch; geschützte Apps tragen das Schloss „Anmeldung“.
 */
class HomeController extends Controller
{
    public function __invoke(): View
    {
        $user = auth()->user();
        $today = today();
        $guest = $user->isVisitor();   // Besucher sehen nur veröffentlichte Termine
        $member = ! $guest;
        $events = fn ($a, $b) => EventsRepo::between($a, $b, ['published' => $guest]);

        $staff = $member && Gate::allows('people.read') && $user->hasTier('staff');
        $cards = [
            ['home', 'Übersicht', 'News, heutige Termine und dein persönlicher Überblick', route('overview'), 'c-home', [$events($today, $today->copy()->addDay())->count(), 'Termine heute'], false,
                []],
            ['person', 'Personen', $staff ? 'Adressen, Haushalte, Kurse & Lager, Newsletter' : 'Personen der Gemeinde suchen und Kontakt aufnehmen', route('people.index'), 'c-people', null, false,
                $staff ? [[route('people.index'), 'person', 'Alle Personen'], [route('people.trash'), 'trash', 'Papierkorb']] : [[route('people.index'), 'search', 'Personensuche']]],
            ['users', 'Gruppen', $staff ? 'Gruppenhierarchie, Teams und Kleingruppen mit ihren Mitgliedern' : 'Die Gruppen, die du leitest, mit ihren Mitgliedern', route('people.groups'), 'c-groups', null, false,
                $staff ? [[route('people.groups'), 'users', 'Alle'], [route('people.groups.teams'), 'person', 'Teams'], [route('people.groups.small'), 'home', 'Kleingruppen']] : [[route('people.groups'), 'users', 'Meine Gruppen']]],
            ['calendar', 'Termine', 'Kalender, Terminliste und Publikation auf der Webseite', route('events.index'), 'c-events', [$events($today, $today->copy()->addDays(8))->count(), 'Termine in 7 Tagen'], false,
                array_values(array_filter([[route('events.index'), 'list', 'Terminliste'], [route('events.index', ['view' => 'month']), 'cal', 'Kalender'],
                    $member ? [route('finder.index'), 'finder', 'Termin finden'] : null, $member ? [route('finder.index', ['view' => 'absences']), 'week', 'Abwesenheiten'] : null]))],
            ['building', 'Reservationen', 'Räume und Material reservieren, Belegung im Blick', route('reservations.index'), 'c-res', [ReservationsRepo::resourceCount(), 'Räume & Material'], false,
                array_values(array_filter([[route('reservations.index'), 'cal', 'Kalender'], [route('reservations.index', ['view' => 'plan']), 'week', 'Belegungsplan'], [route('reservations.index', ['view' => 'list']), 'list', 'Liste'],
                    $member ? [route('reservations.create'), 'plus', 'Reservation erfassen'] : null]))],
            ['list', 'Dienstplan', 'Predigt, Technik, Begrüssung, Cafeteria, Kinderdienst …', route('rota.index', RotaRepo::startParams()), 'c-rota', [RotaRepo::openServices(14), 'offene Dienste (14 Tage)'], false,
                array_values(array_filter([[route('rota.index'), 'globe', 'Öffentlicher Dienstplan'],
                    $member && Gate::allows('rota.write') ? [route('rota.index', ['view' => 'edit']), 'edit', 'Einteilen'] : null,
                    $member ? [route('rota.index', ['view' => 'mine']), 'person', 'Meine Dienste'] : null]))],
            ['chat', 'Austausch', 'Feedback, Ideen und Support in Kanälen', route('chat.index'), 'c-info', null, false, []],
        ];

        // Kacheln nur für Apps, deren Menüpunkt die Person auch sieht (gleiche Prüfung wie das Menü: Stufe, Recht, Matrix, Dienste)
        $apps = ['Übersicht' => 'overview', 'Personen' => 'people', 'Gruppen' => 'groups', 'Termine' => 'events', 'Reservationen' => 'reservations', 'Dienstplan' => 'rota', 'Austausch' => 'chat'];
        $nav = \App\Support\Navigation::for($user);
        $mainNav = $nav['main'];
        $menu = collect($mainNav)->pluck('key')->all();
        $cards = array_values(array_filter($cards, fn ($c) => ! isset($apps[$c[1]]) || in_array($apps[$c[1]], $menu, true)));
        // Was einem dieser Menüpunkte untergeordnet ist, steht als Link auf dessen Kachel
        foreach ($cards as &$c) {
            foreach (isset($apps[$c[1]]) ? \App\Support\Navigation::nestedApps($nav, $apps[$c[1]]) : [] as $i) {
                $c[7][] = self::sectionLink($i);
            }
        }
        unset($c);
        // Eine Kachel je Abschnitt des Menüs (Darstellung → Menü) mit seinen Plugins, eigenen Menüpunkten und Synology-Diensten als Links;
        // was keinem Abschnitt zugewiesen ist, kommt gesammelt in die Kachel «Weitere Apps»
        foreach (\App\Support\Navigation::appSections($nav) as $s) {
            $cards[] = self::sectionCard($s['label'], $s['items']);
        }

        if ($guest) {
            $cards = array_values(array_filter($cards, fn ($c) => in_array($c[1], ['Termine', 'Reservationen'], true)));

            return view('home', ['today' => $today, 'cards' => $cards, 'next' => EventsRepo::next(true), 'user' => $user]);
        }

        // News als farbige Kacheln (Titel, gekürzter Text; «Öffnen» zeigt die ganze News)
        $news = DB::table('portal_news')->where('is_visible', true)->orderBy('sort_order')->orderByDesc('published_on')->get();
        foreach ($news as $i => $n) {
            $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>', '</li>'], ' ', $n->body_html)))));
            $cards[] = ['megaphone', \Illuminate\Support\Str::limit($n->title, 70), \Illuminate\Support\Str::limit($text, 120, '…'), '#', 'c-n'.($i % 6 + 1), null, false, [], false,
                ['id' => $n->id, 'title' => $n->title, 'subtitle' => $n->subtitle, 'html' => \App\Support\SafeHtml::clean($n->body_html), 'author' => $n->author, 'date' => $n->published_on ? dt($n->published_on)->format('d.m.Y') : null]];
        }

        // Infoseiten (Markdown) und externe Links aus der Verwaltung
        $pages = PortalLists::pagesFor($user);
        if ($pages->isNotEmpty()) {
            $cards[] = ['book', 'Infoseiten', 'Wichtige Informationen und Anleitungen', route('info.show', $pages->first()->slug), 'c-info', [$pages->count(), $pages->count() === 1 ? 'Seite' : 'Seiten'], false,
                $pages->take(4)->map(fn ($p) => [route('info.show', $p->slug), 'book', $p->title])->all()];
        }
        foreach (PortalLists::linksFor($user) as $l) {
            $cards[] = ['globe', $l->title, $l->description ?: parse_url($l->url, PHP_URL_HOST), $l->url, 'c-link', null, false, [], true];
        }

        return view('home', ['today' => $today, 'cards' => $cards, 'next' => EventsRepo::next($guest), 'user' => $user]);
    }

    /** Kachel eines Menü-Abschnitts. Mit nur einem Eintrag führt die ganze Kachel dorthin, sonst zählen die einzelnen Links. */
    private static function sectionCard(string $label, array $items): array
    {
        $single = count($items) === 1 ? $items[0] : null;
        $open = array_sum(array_map(fn ($i) => $i['todo']['count'] ?? 0, $items));

        return [$items[0]['icon'], $label, $single['tile'] ?? '', $single['url'] ?? null, 'c-link', $open ? [$open, 'offen'] : null, false,
            array_map(self::sectionLink(...), $items)];
    }

    /** Link auf einer Kachel: Adresse, Symbol, Name, offene Aufgaben, Beschreibung. */
    private static function sectionLink(array $i): array
    {
        return [$i['url'], $i['icon'], $i['label'], $i['todo']['count'] ?? 0, $i['tile'] ?? ''];
    }

    /** Übersicht (Legacy: Pages::home): heutige und kommende Termine. */
    public function overview(): View
    {
        $today = today();
        $guest = auth()->user()->isVisitor();

        return view('overview', [
            'today' => $today,
            'todayEvents' => EventsRepo::between($today, $today->copy()->addDay(), ['published' => $guest]),
            'news' => DB::table('portal_news')->where('is_visible', true)->orderBy('sort_order')->orderByDesc('published_on')->get(),
            'nextEvents' => EventsRepo::between($today->copy()->addDay(), $today->copy()->addDays(8), ['published' => $guest]),
            'weekEvents' => EventsRepo::between($today, $today->copy()->addDays(14), ['published' => $guest]),
            'weekReservations' => ReservationsRepo::between($today, $today->copy()->addDays(14)),
        ]);
    }
}
