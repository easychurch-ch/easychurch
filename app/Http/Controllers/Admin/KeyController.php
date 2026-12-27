<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Keys\KeyName;
use App\Modules\Keys\Keys;
use App\Modules\Keys\KeysLists;
use App\Support\AdminAccess;
use App\Support\Audit;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Administration → Infrastruktur → Schlüsselverwaltung: welche Schlüssel es gibt. Wer sie hat, steht unter Menü «Schlüssel» (KeyController). */
class KeyController extends Controller
{
    public function index(Request $request): View
    {
        $edit = AdminAccess::view('reservations.resources', 'admin.keys');
        $list = $this->query($request);

        return view('admin.keys', ['list' => $list, 'result' => $list->page(), 'canEdit' => $edit]);
    }

    /** Tab «Personen»: dieselbe Liste wie im Menü «Schlüssel». */
    public function people(Request $request): View
    {
        Gate::authorize('keys.view');
        $def = KeysLists::people();
        $list = new ListQuery($def, ListState::fromRequest($request, $def), $request->user());

        return view('admin.keys-people', ['list' => $list, 'result' => $list->page()]);
    }

    public function export(Request $request): StreamedResponse
    {
        AdminAccess::view('reservations.resources', 'admin.keys');

        return $this->query($request)->export((string) $request->query('format', 'xlsx'), 'schluessel');
    }

    private function query(Request $request): ListQuery
    {
        $def = KeysLists::keys();

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    public function create(): View
    {
        Gate::authorize('reservations.resources');

        return view('admin.key-form', ['key' => null]);
    }

    public function edit(string $id): View
    {
        Gate::authorize('reservations.resources');
        $keys = Keys::all();

        return view('admin.key-form', ['key' => $keys->firstWhere('id', $id) ?? abort(404), 'others' => $keys->where('id', '<>', $id)]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $v = self::values($request, null);
        $id = DB::transaction(function () use ($v) {
            $id = Keys::create($v['name'], $v);
            Audit::log('keys_key', $id, 'created', ['name' => ['from' => null, 'to' => $v['name']]]);

            return $id;
        });

        return redirect()->route('keys.show', $id)->with('status', "Schlüssel «{$v['name']}» angelegt.");
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $old = self::find($id);
        $v = self::values($request, $id) + ['is_active' => $request->boolean('is_active')];
        DB::transaction(function () use ($id, $old, $v) {
            DB::table('keys_keys')->where('id', $id)->update($v + ['origin' => null, 'updated_at' => now()]);
            Keys::remember($v['name'], $id);   // die frühere Bezeichnung gilt beim Einlesen weiter
            if ($diff = Audit::diff((array) $old, $v)) {
                Audit::log('keys_key', $id, 'updated', $diff);
            }
        });

        return redirect()->route('keys.show', $id)->with('status', 'Gespeichert.');
    }

    /** Zwei Schreibweisen desselben Schlüssels zusammenlegen: dieser geht im gewählten auf. */
    public function merge(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $from = self::find($id);
        $to = self::find((string) $request->input('into'));
        abort_if($from->id === $to->id, 422);
        Keys::merge($from->id, $to->id);

        return redirect()->route('keys.show', $to->id)->with('status', "«{$from->name}» ist jetzt Teil von «{$to->name}».");
    }

    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $key = self::find($id);
        Keys::delete($key);

        return redirect()->route('admin.keys')->with('status', "«{$key->name}» gelöscht.");
    }

    /** Tab «Namenschablone»: so heisst der Schlüssel einer Person im Schliesssystem. */
    public function name(): View
    {
        return view('admin.key-name', ['canEdit' => AdminAccess::view('reservations.resources', 'admin.keys')]);
    }

    public function saveName(Request $request): RedirectResponse
    {
        Gate::authorize('reservations.resources');
        $d = $request->validate(['name_template' => ['required', 'string', 'max:100']], ['name_template.*' => 'Bitte eine Schablone mit höchstens 100 Zeichen angeben.']);
        $template = KeyName::normalize($d['name_template']) ?? throw ValidationException::withMessages(['name_template' => 'Die Schablone braucht {Nachname} und {Vorname}. Andere geschweifte Klammern sind nicht erlaubt.']);
        if ($template !== KeyName::template()) {
            Settings::set('keys', 'name_template', $template);
            Keys::refreshNames();
        }

        return redirect()->route('admin.keys.name')->with('status', 'Gespeichert. Schlüssel heissen jetzt zum Beispiel «'.KeyName::for('Anna', 'Muster').'».');
    }

    private static function find(string $id): object
    {
        return DB::table('keys_keys')->where('id', $id)->first() ?? abort(404);
    }

    /** @return array<string, mixed> */
    private static function values(Request $request, ?string $id): array
    {
        $d = $request->validate(['name' => ['required', 'string', 'max:190'], 'description' => ['nullable', 'string', 'max:500'], 'quantity' => ['nullable', 'integer', 'min:1', 'max:10000']],
            ['name.required' => 'Bitte eine Bezeichnung angeben.', 'quantity.*' => 'Bitte die Anzahl als Zahl ab 1 angeben oder leer lassen.']);
        $name = trim($d['name']);
        $same = Keys::findByName($name);
        if ($same && $same->id !== $id) {
            throw ValidationException::withMessages(['name' => $same->name === $name ? "Den Schlüssel «{$name}» gibt es schon." : "«{$name}» gehört schon zum Schlüssel «{$same->name}»."]);
        }

        return ['name' => $name, 'description' => trim((string) ($d['description'] ?? '')) ?: null, 'quantity' => $d['quantity'] ?? null];
    }
}
