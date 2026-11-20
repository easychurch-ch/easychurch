<?php

namespace App\Http\Controllers;

use App\Modules\Events\EventsLists;
use App\Modules\Reservations\ReservationsLists;
use App\Modules\Rota\RotaLists;
use App\Support\Lists\ListDefinition;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Listenansichten der Fachmodule (Termine, Reservationen, Dienstplan) mit dem Standard aller Listen:
 * Suche, Filter-Symbol, Spalten, gespeicherte Ansichten, Export. Neue Liste = Eintrag hier + config/lists.php + Route.
 */
class ListPageController extends Controller
{
    /** @return array{0: ListDefinition, 1: string, 2: string, 3: string} Definition, Titel, Adresse, Dateiname */
    private function resolve(string $key): array
    {
        return match ($key) {
            'events' => [EventsLists::events(), 'Termine', route('events.list'), 'termine'],
            'reservations' => [ReservationsLists::reservations(), 'Reservationen', route('reservations.list'), 'reservationen'],
            'rota' => [RotaLists::rota(), 'Dienstplan', route('rota.list'), 'dienstplan'],
            default => abort(404),
        };
    }

    private function query(Request $request, ListDefinition $def): ListQuery
    {
        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    public function show(Request $request, string $key): View
    {
        [$def, $title, $action] = $this->resolve($key);
        $list = $this->query($request, $def);

        return view('lists.page', ['list' => $list, 'result' => $list->page(), 'title' => $title, 'action' => $action, 'key' => $key]);
    }

    public function export(Request $request, string $key): StreamedResponse
    {
        [$def, , , $file] = $this->resolve($key);

        return $this->query($request, $def)->export((string) $request->query('format', 'xlsx'), $file);
    }
}
