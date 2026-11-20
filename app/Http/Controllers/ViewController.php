<?php

namespace App\Http\Controllers;

use App\Support\Lists\ListState;
use App\Support\Lists\ViewStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Gespeicherte Ansichten bedienen (aus dem Ansichts-Menü jeder Liste): speichern, Änderungen speichern,
 * für alle vorschlagen, Vorschlag zurückziehen, löschen. Bewilligen/Ablehnen: Administration → Ansichten.
 * Der Zustand kommt als JSON aus der Liste (ListQuery::storable) und wird hier erneut geprüft.
 */
class ViewController extends Controller
{
    private function listOf(Request $request): string
    {
        $list = (string) $request->input('list');
        abort_unless(ViewStore::mayUse($list, $request->user()), 403);

        return $list;
    }

    private function stateOf(Request $request): array
    {
        $raw = json_decode((string) $request->input('state'), true);
        abort_unless(is_array($raw), 422);

        // Über ListState normalisieren (Längen, erlaubte Werte); unbekannte Spalten fallen beim Laden weg
        return ListState::fromInput($raw)->toStored() + array_filter(['cols' => $raw['cols'] ?? null], fn ($v) => $v);
    }

    private function own(Request $request, string $id, string $list): object
    {
        return DB::table('core_views')->where(['id' => $id, 'list' => $list, 'owner_id' => $request->user()->id])->first() ?? abort(404);
    }

    private function back(Request $request, string $list, ?string $viewId): RedirectResponse
    {
        $url = (string) $request->input('back');
        $base = $request->getSchemeAndHttpHost().$request->getBaseUrl();
        $path = str_starts_with($url, $base.'/') || str_starts_with($url, '/') ? $url : $base;
        // Ansicht in der Adresse setzen, Zustand der Ansicht gilt
        $path = preg_replace('/[?&](q|sort|dir|cols|page|per|view)=[^&]*|[?&]f(\[|%5B)[^&]*/i', '', $path);
        $path = rtrim(strtok($path, '?'), '?').($viewId ? '?view='.$viewId : '');

        return redirect()->to($path);
    }

    public function store(Request $request): RedirectResponse
    {
        $list = $this->listOf($request);
        $name = (string) $request->validate(['name' => ['required', 'string', 'max:120']], ['name.required' => 'Bitte einen Namen angeben.'])['name'];
        $id = ViewStore::create($list, $request->user(), $name, $this->stateOf($request));

        return $this->back($request, $list, $id)->with('status', "Ansicht «{$name}» gespeichert.");
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        $list = $this->listOf($request);
        $view = $this->own($request, $id, $list);
        $result = ViewStore::overwrite($view, $this->stateOf($request));

        return $this->back($request, $list, $id)->with('status', $result === 'proposed'
            ? "Änderung an «{$view->name}» ist vorgeschlagen. Bis zur Bewilligung gilt der bisherige Stand für alle."
            : "Änderungen in «{$view->name}» gespeichert.");
    }

    public function share(Request $request, string $id): RedirectResponse
    {
        $list = $this->listOf($request);
        $view = $this->own($request, $id, $list);
        abort_if(in_array($view->share_status, ['pending', 'approved'], true), 422);
        ViewStore::propose($view);

        return $this->back($request, $list, $id)->with('status', "«{$view->name}» ist zur Freigabe für alle vorgeschlagen. Die Systemadministration entscheidet.");
    }

    public function withdraw(Request $request, string $id): RedirectResponse
    {
        $list = $this->listOf($request);
        ViewStore::withdraw($this->own($request, $id, $list));

        return $this->back($request, $list, $id)->with('status', 'Vorschlag zurückgezogen. Die Ansicht bleibt privat.');
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $list = $this->listOf($request);
        $view = $this->own($request, $id, $list);
        abort_if($view->share_status === 'approved', 422, 'Eine für alle bewilligte Ansicht entfernt die Systemadministration (Administration → Ansichten).');
        ViewStore::delete($view);

        return $this->back($request, $list, null)->with('status', "Ansicht «{$view->name}» gelöscht.");
    }
}
