<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\CustomFields\CustomFields;
use App\Support\CustomFields\FieldValue;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Administration → Felder (admin.fields): Zusatzfelder an Personen, Haushalten und weiteren Entitäten.
 * Kurzname bleibt fest; der Typ lässt sich nur verträglich ändern (FieldValue::TYPE_CHANGES).
 */
class FieldController extends Controller
{
    public function index(Request $request): View
    {
        \App\Support\AdminAccess::view('admin.fields');
        $entities = config('extensions');
        $entity = array_key_exists($request->query('entity'), $entities) ? $request->query('entity') : array_key_first($entities);
        CustomFields::flush();
        $fields = CustomFields::fields($entity, true);
        $counts = DB::table('core_field_values')->whereIn('field_id', $fields->pluck('id'))->selectRaw('field_id, count(*) n')->groupBy('field_id')->pluck('n', 'field_id');

        return view('admin.fields', [
            'entities' => $entities,
            'entity' => $entity,
            'active' => $fields->whereNull('archived_at')->values(),
            'archived' => $fields->whereNotNull('archived_at')->values(),
            'counts' => $counts,
            'edit' => $request->query('edit') ? $fields->firstWhere('id', $request->query('edit')) : null,
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize('admin.fields');
        $data = $request->validate([
            'id' => ['nullable', 'uuid'],
            'entity' => ['required', Rule::in(array_keys(config('extensions')))],
            'label' => ['required', 'string', 'max:80'],
            'key' => ['nullable', 'regex:'.FieldValue::KEY_PATTERN],
            'type' => ['required', Rule::in(FieldValue::TYPES)],
            'options' => ['nullable', 'string', 'max:5000'],
            'sensitivity' => ['required', Rule::in(FieldValue::SENSITIVITY)],
            'section' => ['nullable', 'string', 'max:60'],
            'help_text' => ['nullable', 'string', 'max:200'],
        ], [
            'label.required' => 'Bezeichnung fehlt.',
            'key.regex' => 'Kurzname: Kleinbuchstaben, Ziffern, _ (beginnt mit Buchstabe).',
        ]);
        $options = array_values(array_unique(array_filter(array_map('trim', preg_split('/\r?\n/', (string) ($data['options'] ?? ''))))));
        $isChoice = in_array($data['type'], ['select', 'multiselect'], true);
        if ($isChoice && ! $options) {
            return back()->withErrors(['options' => 'Auswahlwerte fehlen.'])->withInput();
        }
        $values = [
            'label' => trim($data['label']),
            'options' => json_encode($isChoice ? $options : [], JSON_UNESCAPED_UNICODE),
            'sensitivity' => $data['sensitivity'],
            'required' => $request->boolean('required'),
            'filterable' => $request->boolean('filterable'),
            'in_list' => $request->boolean('in_list'),
            'section' => trim((string) ($data['section'] ?? '')) ?: null,
            'help_text' => trim((string) ($data['help_text'] ?? '')) ?: null,
            'updated_at' => now(),
        ];

        if (! empty($data['id'])) {
            $prev = DB::table('core_fields')->where('id', $data['id'])->first();
            abort_if(! $prev, 404);
            if ($data['type'] !== $prev->type && ! in_array($data['type'], FieldValue::TYPE_CHANGES[$prev->type] ?? [], true)) {
                return back()->withErrors(['type' => __('admin.fields.typeChange')])->withInput();
            }
            $next = $values + ['type' => $data['type']];
            DB::table('core_fields')->where('id', $prev->id)->update($next);
            unset($next['updated_at']);
            if ($diff = Audit::diff((array) $prev, $next)) {
                Audit::log('core_field', $prev->id, 'updated', $diff + ['field' => ['from' => null, 'to' => "{$prev->entity}.{$prev->key}"]]);
            }
            $id = $prev->id;
        } else {
            $key = ($data['key'] ?? '') ?: FieldValue::keyFromLabel($data['label']);
            if (DB::table('core_fields')->where(['entity' => $data['entity'], 'key' => $key])->exists()) {
                return back()->withErrors(['key' => "Kurzname „{$key}“ ist schon vergeben."])->withInput();
            }
            $id = (string) Str::uuid7();
            $last = (int) DB::table('core_fields')->where('entity', $data['entity'])->max('position');
            DB::table('core_fields')->insert($values + ['id' => $id, 'entity' => $data['entity'], 'key' => $key, 'type' => $data['type'], 'position' => $last + 10, 'created_at' => now()]);
            Audit::log('core_field', $id, 'created', ['field' => ['from' => null, 'to' => "{$data['entity']}.{$key}"], 'label' => ['from' => null, 'to' => $values['label']], 'type' => ['from' => null, 'to' => $data['type']]]);
        }
        CustomFields::flush();

        return redirect()->route('admin.fields', ['entity' => $data['entity']])->with('status', 'Feld gespeichert.');
    }

    /** Archivieren: Feld verschwindet aus Formularen und Listen, Werte bleiben. */
    public function archive(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.fields');
        $f = DB::table('core_fields')->where('id', $id)->first() ?? abort(404);
        $archive = $request->boolean('archive');
        DB::table('core_fields')->where('id', $id)->update(['archived_at' => $archive ? now() : null, 'updated_at' => now()]);
        Audit::log('core_field', $id, $archive ? 'archived' : 'reactivated', ['field' => ['from' => null, 'to' => "{$f->entity}.{$f->key}"]]);

        return redirect()->route('admin.fields', ['entity' => $f->entity]);
    }

    /** Löschen nur ohne Werte; sonst archivieren. */
    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize('admin.fields');
        $f = DB::table('core_fields')->where('id', $id)->first() ?? abort(404);
        $n = DB::table('core_field_values')->where('field_id', $id)->count();
        if ($n > 0) {
            return back()->withErrors(['field' => "Feld „{$f->label}“ hat {$n} Werte – bitte archivieren statt löschen."]);
        }
        DB::table('core_fields')->where('id', $id)->delete();
        Audit::log('core_field', $id, 'deleted', ['field' => ['from' => "{$f->entity}.{$f->key}", 'to' => null]]);

        return redirect()->route('admin.fields', ['entity' => $f->entity])->with('status', 'Feld gelöscht.');
    }

    /** Reihenfolge im Formular: mit dem Nachbarn tauschen. */
    public function move(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.fields');
        $f = DB::table('core_fields')->where('id', $id)->first() ?? abort(404);
        $all = DB::table('core_fields')->where('entity', $f->entity)->orderBy('position')->orderBy('created_at')->pluck('id')->all();
        $i = array_search($id, $all, true);
        $j = $request->input('direction') === 'up' ? $i - 1 : $i + 1;
        if ($j >= 0 && $j < count($all)) {
            [$all[$i], $all[$j]] = [$all[$j], $all[$i]];
            DB::transaction(fn () => collect($all)->each(fn ($fid, $k) => DB::table('core_fields')->where('id', $fid)->update(['position' => ($k + 1) * 10])));
        }

        return redirect()->route('admin.fields', ['entity' => $f->entity]);
    }
}
