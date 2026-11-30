<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\CustomFields\CustomFields;
use App\Support\Import\Context;
use App\Support\Import\Csv;
use App\Support\Import\Engine;
use App\Support\Import\Profile;
use App\Support\Import\Templates;
use Illuminate\Http\Response;
use App\Support\Permissions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Administration → Import (admin.import + Import-Recht des Moduls), wie in myChurchPortal:
 * Profil wählen, Dateien hochladen, prüfen (Probelauf), ausführen, rückgängig machen. Assistent für neue Profile.
 */
class ImportController extends Controller
{
    private static function dir(string $key): string
    {
        return storage_path('app/private/imports/'.preg_replace('/[^a-zA-Z0-9-]/', '', $key));
    }

    /** Darf der Benutzer alle Ziele des Profils importieren? */
    private static function authorizeProfile(Request $request, array $profile): void
    {
        foreach ($profile['formats'] as $fmt) {
            $t = Engine::target($fmt['target']);
            abort_unless($t && Permissions::can($request->user(), $t->permission()), 403, "Für {$fmt['target']} fehlt das Import-Recht.");
        }
    }

    private static function profileOf(string $id): object
    {
        $p = DB::table('core_import_profiles')->where('id', $id)->first() ?? abort(404);
        $p->definition = (array) json_decode($p->definition, true);

        return $p;
    }

    public function index(): View
    {
        \App\Support\AdminAccess::view('admin.import');
        $targets = collect(Engine::targets())->filter(fn ($t) => Permissions::can(auth()->user(), $t->permission()));

        return view('admin.import.index', [
            'profiles' => DB::table('core_import_profiles')->orderBy('name')->get()->map(function ($p) {
                $p->definition = (array) json_decode($p->definition, true);

                return $p;
            }),
            'runs' => DB::table('core_import_runs as r')->leftJoin('users as u', 'u.id', '=', 'r.user_id')
                ->orderByDesc('r.id')->limit(30)->get(['r.*', 'u.name as user_name'])->map(function ($r) {
                    $r->stats = (array) json_decode((string) $r->stats, true);

                    return $r;
                }),
            'targets' => $targets,
            'custom' => $targets->mapWithKeys(fn ($t) => [$t->entity() => $t->customFields() ? CustomFields::fields($t->customFields()) : collect()]),
        ]);
    }

    /** Export: leere CSV-Vorlagen (nur Kopfzeile) je Importziel samt Readme.txt; ohne Angabe alles als ZIP. */
    public function templates(?string $file = null): Response
    {
        Gate::authorize('admin.import');
        $targets = array_values(array_filter(Engine::targets(), fn ($t) => Permissions::can(auth()->user(), $t->permission())));
        $send = fn (string $body, string $name, string $type) => response($body, 200, ['Content-Type' => $type, 'Content-Disposition' => 'attachment; filename="'.$name.'"']);
        if ($file === null) {
            $zip = Templates::zip($targets);
            abort_unless($zip !== null, 404, 'Auf diesem Server fehlt die ZIP-Erweiterung; lade die Dateien einzeln herunter.');

            return $send($zip, 'import-vorlagen.zip', 'application/zip');
        }
        if ($file === 'readme') {
            return $send(Templates::readme($targets), 'Readme.txt', 'text/plain; charset=UTF-8');
        }
        $t = collect($targets)->first(fn ($t) => Templates::slug($t) === $file) ?? abort(404);

        return $send(Templates::csv($t), $file.'.csv', 'text/csv; charset=UTF-8');
    }

    /** Dateien hochladen und prüfen (Probelauf). Die Dateien bleiben bis zur Ausführung gespeichert. */
    public function check(Request $request): RedirectResponse
    {
        Gate::authorize('admin.import');
        $data = $request->validate([
            'profile' => ['required', 'uuid'],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['file', 'max:'.(config('import.max_file_mb') * 1024), 'mimes:csv,txt'],
        ], ['files.required' => 'Bitte mindestens eine CSV-Datei wählen.']);
        $profile = self::profileOf($data['profile']);
        self::authorizeProfile($request, $profile->definition);

        $key = (string) Str::uuid();
        File::ensureDirectoryExists(self::dir($key));
        $meta = [];
        foreach ($request->file('files') as $f) {
            $name = preg_replace('/[^\w.\- ()äöüÄÖÜ]/u', '_', $f->getClientOriginalName());
            $f->move(self::dir($key), $name);
            $meta[] = ['name' => $name, 'size' => $f->getSize() ?: filesize(self::dir($key).'/'.$name)];
        }

        return $this->preview($request, $profile, $meta, $key);
    }

    /** Probelauf mit gespeicherten Dateien, Ergebnis als Lauf mit Status „preview“. */
    private function preview(Request $request, object $profile, array $meta, string $key): RedirectResponse
    {
        $runId = DB::table('core_import_runs')->insertGetId([
            'source' => $profile->definition['source'], 'profile_id' => $profile->id, 'profile_name' => $profile->name,
            'user_id' => $request->user()->id, 'status' => 'preview', 'dry_run' => true, 'files' => json_encode($meta, JSON_UNESCAPED_UNICODE),
            'storage_key' => $key, 'started_at' => now(),
        ]);
        try {
            @set_time_limit(600);
            $result = (new Engine)->run(Profile::validate($profile->definition), self::files($key, $meta), new Context($request->user()->id, $runId), true);
            DB::table('core_import_runs')->where('id', $runId)->update(['stats' => json_encode($result, JSON_UNESCAPED_UNICODE), 'finished_at' => now()]);
        } catch (Throwable $e) {
            DB::table('core_import_runs')->where('id', $runId)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000), 'finished_at' => now()]);
        }

        return redirect()->route('admin.import.show', $runId);
    }

    /** @return list<array{name: string, bytes: string}> */
    private static function files(string $key, array $meta): array
    {
        return array_values(array_filter(array_map(fn ($m) => is_file($p = self::dir($key).'/'.$m['name']) ? ['name' => $m['name'], 'bytes' => file_get_contents($p)] : null, $meta)));
    }

    public function show(string $id): View
    {
        Gate::authorize('admin.import');
        $run = DB::table('core_import_runs as r')->leftJoin('users as u', 'u.id', '=', 'r.user_id')->where('r.id', $id)->first(['r.*', 'u.name as user_name']) ?? abort(404);
        $run->stats = (array) json_decode((string) $run->stats, true);
        $run->files = (array) json_decode((string) $run->files, true);

        return view('admin.import.run', ['run' => $run, 'targets' => Engine::targets()]);
    }

    public function execute(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.import');
        $run = DB::table('core_import_runs')->where('id', $id)->where('status', 'preview')->first() ?? abort(404);
        $profile = self::profileOf((string) $run->profile_id);
        self::authorizeProfile($request, $profile->definition);
        $meta = (array) json_decode((string) $run->files, true);
        $files = self::files((string) $run->storage_key, $meta);
        abort_if(count($files) !== count($meta), 410, 'Die hochgeladenen Dateien sind nicht mehr vorhanden – bitte neu hochladen.');

        try {
            @set_time_limit(600);
            DB::table('core_import_runs')->where('id', $run->id)->update(['status' => 'running', 'dry_run' => false, 'started_at' => now()]);
            $result = (new Engine)->run(Profile::validate($profile->definition), $files, new Context($request->user()->id, (int) $run->id), false);
            DB::table('core_import_runs')->where('id', $run->id)->update(['status' => 'done', 'stats' => json_encode($result, JSON_UNESCAPED_UNICODE), 'finished_at' => now(), 'storage_key' => null]);
            Audit::log('core_import_run', (string) $run->id, 'imported', ['profile' => ['from' => null, 'to' => $profile->name],
                'created' => ['from' => null, 'to' => $result['created']], 'updated' => ['from' => null, 'to' => $result['updated']], 'errors' => ['from' => null, 'to' => $result['errors']]]);
        } catch (Throwable $e) {
            DB::table('core_import_runs')->where('id', $run->id)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000), 'finished_at' => now()]);
        }
        File::deleteDirectory(self::dir((string) $run->storage_key));

        return redirect()->route('admin.import.show', $run->id);
    }

    public function discard(string $id): RedirectResponse
    {
        Gate::authorize('admin.import');
        $run = DB::table('core_import_runs')->where('id', $id)->whereIn('status', ['preview', 'failed'])->first() ?? abort(404);
        if ($run->storage_key) {
            File::deleteDirectory(self::dir($run->storage_key));
        }
        DB::table('core_import_runs')->where('id', $run->id)->delete();
        Audit::log('core_import_run', (string) $run->id, 'discarded', ['profile' => ['from' => $run->profile_name, 'to' => null]]);

        return redirect()->route('admin.import')->with('status', 'Vorschau verworfen.');
    }

    public function undo(Request $request, string $id): RedirectResponse
    {
        Gate::authorize('admin.import');
        $run = DB::table('core_import_runs')->where('id', $id)->where('status', 'done')->whereNotNull('profile_id')->first() ?? abort(404);
        self::authorizeProfile($request, self::profileOf((string) $run->profile_id)->definition);
        $n = Engine::undo((int) $run->id);
        DB::table('core_import_runs')->where('id', $run->id)->update(['status' => 'undone']);
        Audit::log('core_import_run', (string) $run->id, 'undone', ['changes' => ['from' => $n, 'to' => 0]]);

        return redirect()->route('admin.import.show', $run->id)->with('status', "{$n} Änderungen zurückgenommen.");
    }

    // --- Profile ---------------------------------------------------------------------

    public function editProfile(?string $id = null): View
    {
        Gate::authorize('admin.import');
        $p = $id ? self::profileOf($id) : null;

        return view('admin.import.profile', [
            'profile' => $p,
            'json' => json_encode($p?->definition ?? Profile::TEMPLATE, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
    }

    public function saveProfile(Request $request): RedirectResponse
    {
        Gate::authorize('admin.import');
        $data = $request->validate(['id' => ['nullable', 'uuid'], 'name' => ['required', 'string', 'max:120'], 'definition' => ['required', 'string']]);
        $def = json_decode($data['definition'], true);
        if (! is_array($def)) {
            return back()->withErrors(['definition' => 'Kein gültiges JSON: '.json_last_error_msg()])->withInput();
        }
        try {
            $def = Profile::validate($def);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }
        foreach ($def['formats'] as $f) {
            if (! Engine::target($f['target'])) {
                return back()->withErrors(['definition' => "Unbekanntes Importziel „{$f['target']}“"])->withInput();
            }
        }
        $id = $data['id'] ?? (string) Str::uuid7();
        DB::table('core_import_profiles')->updateOrInsert(['id' => $id], ['name' => trim($data['name']), 'definition' => json_encode($def, JSON_UNESCAPED_UNICODE), 'updated_at' => now(), 'created_at' => now()]);
        Audit::log('core_import_profile', $id, empty($data['id']) ? 'created' : 'updated', ['name' => ['from' => null, 'to' => trim($data['name'])]]);

        return redirect()->route('admin.import')->with('status', __('admin.import.wizard.saved'));
    }

    public function deleteProfile(string $id): RedirectResponse
    {
        Gate::authorize('admin.import');
        $p = self::profileOf($id);
        DB::table('core_import_profiles')->where('id', $id)->delete();
        Audit::log('core_import_profile', $id, 'deleted', ['name' => ['from' => $p->name, 'to' => null]]);

        return redirect()->route('admin.import')->with('status', 'Profil gelöscht.');
    }

    public function downloadProfile(string $id): StreamedResponse
    {
        Gate::authorize('admin.import');
        $p = self::profileOf($id);

        return response()->streamDownload(fn () => print (json_encode($p->definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            Str::slug($p->name).'.json', ['Content-Type' => 'application/json']);
    }

    // --- Assistent: CSV hochladen, Spalten zuordnen, als Profil speichern und prüfen ------------

    public function wizardUpload(Request $request): RedirectResponse
    {
        Gate::authorize('admin.import');
        $data = $request->validate([
            'target' => ['required', Rule::in(array_keys(Engine::targets()))],
            'file' => ['required', 'file', 'max:'.(config('import.max_file_mb') * 1024), 'mimes:csv,txt'],
        ], ['file.required' => 'Bitte eine CSV-Datei wählen.']);
        abort_unless(Permissions::can($request->user(), Engine::target($data['target'])->permission()), 403);
        $key = (string) Str::uuid();
        File::ensureDirectoryExists(self::dir($key));
        $name = preg_replace('/[^\w.\- ()äöüÄÖÜ]/u', '_', $request->file('file')->getClientOriginalName());
        $request->file('file')->move(self::dir($key), $name);
        File::put(self::dir($key).'/wizard.json', json_encode(['target' => $data['target'], 'file' => $name]));

        return redirect()->route('admin.import.wizard.map', $key);
    }

    public function wizardMap(Request $request, string $token): View
    {
        Gate::authorize('admin.import');
        $w = (array) json_decode((string) @file_get_contents(self::dir($token).'/wizard.json'), true) ?: abort(404);
        $bytes = (string) file_get_contents(self::dir($token).'/'.$w['file']);
        $encoding = $request->query('encoding', mb_check_encoding($bytes, 'UTF-8') ? 'utf8' : 'latin1');
        $delimiter = $request->query('delimiter', 'auto');
        $csv = Csv::records($bytes, $encoding, $delimiter);
        $target = Engine::target($w['target']);

        return view('admin.import.wizard', [
            'token' => $token, 'w' => $w, 'target' => $target, 'header' => $csv['header'],
            'records' => array_slice($csv['records'], 0, 5), 'count' => count($csv['records']),
            'encoding' => $encoding, 'delimiter' => $delimiter,
            'custom' => $target->customFields() ? CustomFields::fields($target->customFields()) : collect(),
            'guess' => self::guessMapping($csv['header'], $target),
        ]);
    }

    /** Spalten, deren Name einem Feld entspricht (Kurzname oder Bezeichnung), vorschlagen. */
    private static function guessMapping(array $header, $target): array
    {
        $norm = fn ($s) => preg_replace('/[^a-z0-9]/', '', mb_strtolower(strtr((string) $s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue'])));
        $byName = [];
        foreach ($target->fields() as $f) {
            $byName[$norm($f['key'])] = $f['key'];
            $byName[$norm(__($f['label']))] = $f['key'];
        }
        foreach ($target->customFields() ? CustomFields::fields($target->customFields()) : [] as $f) {
            $byName[$norm($f->key)] = 'cf.'.$f->key;
            $byName[$norm($f->label)] = 'cf.'.$f->key;
        }
        $out = [];
        foreach ($header as $h) {
            $out[$h] = $byName[$norm($h)] ?? '';
        }

        return $out;
    }

    public function wizardSave(Request $request, string $token): RedirectResponse
    {
        Gate::authorize('admin.import');
        $w = (array) json_decode((string) @file_get_contents(self::dir($token).'/wizard.json'), true) ?: abort(404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'source' => ['required', 'regex:/^[a-z][a-z0-9_-]*$/'],
            'external_id' => ['nullable', 'string'],
            'encoding' => ['required', Rule::in(['utf8', 'latin1'])],
            'delimiter' => ['required', Rule::in([';', ',', "\t", 'auto'])],
            'date_format' => ['required', Rule::in(['iso', 'dmy'])],
            'mode' => ['required', Rule::in(['upsert', 'create', 'update'])],
            'map' => ['array'],
        ], ['source.regex' => __('admin.import.wizard.sourceHint')]);
        $columns = [];
        foreach ((array) ($data['map'] ?? []) as $column => $field) {
            if ($field !== '' && $field !== null && $column !== ($data['external_id'] ?? null)) {
                $columns[] = ['column' => (string) $column, 'field' => (string) $field];
            }
        }
        if (! $columns) {
            return back()->withErrors(['map' => 'Bitte mindestens eine Spalte einem Feld zuordnen.'])->withInput();
        }
        $target = Engine::target($w['target']);
        $mapped = array_column($columns, 'field');
        $missing = array_values(array_filter(array_map(fn ($f) => ! empty($f['required']) && ! in_array($f['key'], $mapped, true) ? __($f['label']) : null, $target->fields())));
        if ($missing) {
            return back()->withErrors(['map' => __('admin.import.wizard.missingRequired', ['fields' => implode(', ', $missing)])])->withInput();
        }
        $definition = Profile::validate([
            'formatVersion' => Profile::FORMAT_VERSION, 'source' => $data['source'],
            'formats' => [[
                'key' => preg_replace('/[^a-z0-9_]/', '_', strtolower(explode('.', $w['target'])[1] ?? 'data')),
                'target' => $w['target'], 'file' => '*.'.(pathinfo($w['file'], PATHINFO_EXTENSION) ?: 'csv'),
                'delimiter' => $data['delimiter'], 'encoding' => $data['encoding'], 'dateFormat' => $data['date_format'],
                'externalId' => $data['external_id'] ?: null, 'mode' => $data['mode'], 'columns' => $columns,
            ]],
        ]);
        $id = (string) Str::uuid7();
        DB::table('core_import_profiles')->insert(['id' => $id, 'name' => trim($data['name']), 'definition' => json_encode($definition, JSON_UNESCAPED_UNICODE), 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('core_import_profile', $id, 'created', ['name' => ['from' => null, 'to' => trim($data['name'])]]);
        @unlink(self::dir($token).'/wizard.json');

        $meta = [['name' => $w['file'], 'size' => filesize(self::dir($token).'/'.$w['file'])]];

        return $this->preview($request, self::profileOf($id), $meta, $token);
    }
}
