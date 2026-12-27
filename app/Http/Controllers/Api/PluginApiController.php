<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Access\AccessExport;
use App\Modules\Access\AccessGroups;
use App\Modules\Keys\Keys;
use App\Support\Audit;
use App\Support\Design;
use App\Support\Plugins\Manifest;
use App\Support\Plugins\Plugins;
use App\Support\Plugins\Ticket;
use App\Support\Permissions;
use App\Support\Settings;
use App\Support\Todos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Plugin-API v1 (/api/plugin/v1): der einzige Weg eines Plugins an Daten von easychurch. Jeder Aufruf prüft den Scope;
 * ohne Freigabe 403 und ein Eintrag im Protokoll. Die Antworten enthalten nur Kontodaten (ID, Name, E-Mail, Stufe, aktiv,
 * Rechte im Plugin) – keine Personendaten, Gruppen oder sensiblen Felder. Einzige Ausnahme sind access:read und keys:assign für das
 * Schliesssystem (Namen der Berechtigten und ihre Schlüssel). Beschreibung: docs/plugins.md.
 */
class PluginApiController extends Controller
{
    private function plugin(Request $request): object
    {
        return $request->attributes->get('plugin');
    }

    private function need(Request $request, string $scope): void
    {
        $p = $this->plugin($request);
        if (! in_array($scope, $p->scopes, true)) {
            Audit::log('plugin', $p->id, 'api_denied', ['scope' => $scope, 'path' => '/'.$request->path()]);
            abort(response()->json(['error' => "Scope «{$scope}» ist für dieses Plugin nicht freigegeben."], 403));
        }
    }

    /** Wer bin ich: Plugin, freigegebene Scopes, Adressen. */
    public function info(Request $request): JsonResponse
    {
        $p = $this->plugin($request);

        return response()->json(['plugin' => $p->id, 'name' => $p->name, 'version' => $p->version, 'api_version' => Plugins::API_VERSION, 'scopes' => $p->scopes,
            'portal' => ['name' => Settings::congregationName(), 'url' => url('/'), 'app_url' => route('apps.show', $p->id)]]);
    }

    /** Start-Ticket einlösen (einmalig): liefert die angemeldete Person. Scope user:self. */
    public function ticket(Request $request): JsonResponse
    {
        $this->need($request, 'user:self');
        $p = $this->plugin($request);
        $claims = Ticket::redeem($p, (string) $request->input('ticket', ''));
        if (! $claims) {
            return response()->json(['error' => 'Ticket ungültig, abgelaufen oder schon verwendet.'], 422);
        }
        $user = User::find((int) $claims['sub']);
        if (! $user || $user->locked_at || ! Plugins::canView($p, $user)) {
            return response()->json(['error' => 'Konto gesperrt oder ohne Recht für dieses Plugin.'], 403);
        }
        Audit::log('plugin', $p->id, 'ticket_redeemed', ['user' => $user->id, 'impersonated_by' => $claims['impersonated_by']['id'] ?? null]);

        return response()->json(['user' => Ticket::userPayload($p, $user), 'impersonated_by' => $claims['impersonated_by'] ?? null, 'expires_at' => $claims['exp']]);
    }

    /** Konten (seitenweise, Suche mit q). Scope users:read. */
    public function users(Request $request): JsonResponse
    {
        $this->need($request, 'users:read');
        $p = $this->plugin($request);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:200'], 'active' => ['nullable', 'boolean']]);
        $q = User::query()->orderBy('name');
        if ($t = trim((string) ($data['q'] ?? ''))) {
            $q->where(fn ($w) => $w->where('name', 'like', "%{$t}%")->orWhere('email', 'like', "%{$t}%"));
        }
        if (isset($data['active'])) {
            $request->boolean('active') ? $q->whereNull('locked_at') : $q->whereNotNull('locked_at');
        }
        $page = $q->paginate((int) ($data['per_page'] ?? 50), ['*'], 'page', (int) ($data['page'] ?? 1));
        Audit::log('plugin', $p->id, 'api_read', ['path' => '/users', 'q' => $t ?: null, 'page' => $page->currentPage(), 'amount' => $page->count()]);

        return response()->json([
            'data' => collect($page->items())->map(fn (User $u) => Ticket::userPayload($p, $u))->values(),
            'meta' => ['page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]);
    }

    /** Ein Konto. Mit users:read jedes; mit user:self nur Konten, die das Plugin nutzen dürfen. */
    public function user(Request $request, int $id): JsonResponse
    {
        $p = $this->plugin($request);
        $user = User::find($id);
        if (! in_array('users:read', $p->scopes, true)) {
            $this->need($request, 'user:self');
            if ($user && ! Plugins::canView($p, $user)) {
                $user = null;
            }
        }
        if (! $user) {
            return response()->json(['error' => 'Konto nicht gefunden.'], 404);
        }
        Audit::log('plugin', $p->id, 'api_read', ['path' => '/users/'.$id]);

        return response()->json(['data' => Ticket::userPayload($p, $user)]);
    }

    /**
     * Schliesssystem: alle Schliessgruppen mit den berechtigten Personen, dazu deren ausgegebene Schlüssel. Scope access:read.
     * Bewusst alles in einer Antwort: Ein Abgleich mit einem Schliesssystem darf nie mit einem halben Stand rechnen.
     */
    public function access(Request $request): JsonResponse
    {
        $this->need($request, 'access:read');
        if (! AccessGroups::ready() || ! Keys::ready()) {
            return response()->json(['error' => 'Die Datenbank-Anpassung für das Schliesssystem fehlt noch.'], 503);
        }
        $data = AccessExport::data();
        Audit::log('plugin', $this->plugin($request)->id, 'api_read', ['path' => '/access', 'groups' => count($data['groups']), 'amount' => count($data['people'])]);

        return response()->json(['data' => $data, 'meta' => ['generated_at' => now()->toIso8601String(), 'waiting' => array_sum(array_column($data['groups'], 'waiting'))]]);
    }

    /**
     * Schlüssel, der im Schliesssystem schon besteht, einer Person zuweisen; fehlt er in easychurch, wird er angelegt. Scope keys:assign.
     * Hat die Person schon einen Schlüssel, kommt er als weiterer dazu, der Primärschlüssel bleibt. user_id: wer es im Plugin bestätigt hat.
     */
    public function assignKey(Request $request): JsonResponse
    {
        $this->need($request, 'keys:assign');
        if (! Keys::ready()) {
            return response()->json(['error' => 'Die Datenbank-Anpassung für das Schliesssystem fehlt noch.'], 503);
        }
        $p = $this->plugin($request);
        $d = $request->validate(['person_id' => ['required', 'uuid'], 'number' => ['required', 'string', 'max:190'], 'user_id' => ['required', 'integer'], 'description' => ['nullable', 'string', 'max:500']]);
        $user = User::find($d['user_id']);
        if (! $user || $user->locked_at || ! Plugins::canView($p, $user) || ! Permissions::can($user, 'keys.assign')) {
            return response()->json(['error' => 'Dieses Konto darf keine Schlüssel ausgeben.'], 403);
        }
        $number = trim((string) preg_replace('/\s+/u', ' ', $d['number']));

        return DB::transaction(function () use ($p, $d, $user, $number) {
            // Person sperren: Zwei gleichzeitige Aufrufe legen den Schlüssel nicht doppelt an
            if (! DB::table('people_persons')->where('id', $d['person_id'])->whereNull('deleted_at')->whereNotIn('status', ['former', 'anonymized'])->lockForUpdate()->exists()) {
                return response()->json(['error' => 'Person nicht gefunden, ehemalig oder gelöscht.'], 404);
            }
            $key = Keys::findByName($number);
            $holders = $key ? DB::table('keys_assignments')->where('key_id', $key->id)->whereNull('returned_on')->pluck('person_id') : collect();
            $created = ! $holders->contains($d['person_id']);
            if ($created) {
                // Eine Nummer ist im Schliesssystem ein einziges Medium
                if ($holders->isNotEmpty()) {
                    return response()->json(['error' => "«{$number}» ist in easychurch schon einer anderen Person zugewiesen."], 409);
                }
                if ($key && ! $key->is_active) {
                    return response()->json(['error' => "«{$number}» wird in easychurch nicht mehr ausgegeben."], 422);
                }
                $keyId = $key->id ?? Keys::create($number, ['description' => $d['description'] ?? null]);
                if ($error = Keys::issue($keyId, $d['person_id'], null, "Aus {$p->name} zugewiesen")) {
                    return response()->json(['error' => $error], 422);
                }
                DB::table('keys_assignments')->where(['key_id' => $keyId, 'person_id' => $d['person_id']])->whereNull('returned_on')->update(['created_by' => $user->id]);
                Audit::log('plugin', $p->id, 'key_assigned', ['key' => $number, 'person' => $d['person_id'], 'user' => $user->id]);
            }
            $keys = Keys::ofPeople([$d['person_id']])->first()->map(fn ($k) => ['id' => $k->key_id, 'name' => $k->name, 'key_name' => $k->key_name, 'primary' => $k->primary, 'description' => $k->description, 'issued_on' => $k->issued_on]);

            return response()->json(['data' => ['person_id' => $d['person_id'], 'keys' => $keys], 'created' => $created], $created ? 201 : 200);
        });
    }

    /** Einstellungen des Plugins aus der Administration (auch geheime Werte, entschlüsselt). */
    public function config(Request $request): JsonResponse
    {
        return response()->json(['data' => (object) Plugins::config($this->plugin($request))]);
    }

    /** Farbschema und Logo, damit das Plugin wie easychurch aussieht. */
    public function design(Request $request): JsonResponse
    {
        $logo = logo_info();

        return response()->json(['data' => ['site_name' => site_name(), 'design' => Design::current(), 'css' => Design::css(), 'stylesheet' => asset('css/app.css'), 'logo' => $logo['url'], 'logo_custom' => $logo['custom']]]);
    }

    /**
     * Offene Aufgaben für die Ampel melden. Ersetzt alle bisherigen Einträge des Plugins.
     * todos: [{key, text, count, level (orange|red), permission (Recht im Plugin, Standard view), path}]
     */
    public function todos(Request $request): JsonResponse
    {
        $p = $this->plugin($request);
        $perms = array_keys((array) ($p->manifest['permissions'] ?? []));
        $data = $request->validate([
            'todos' => ['present', 'array', 'max:50'],
            'todos.*.key' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_.-]+$/', 'distinct'],
            'todos.*.text' => ['required', 'string', 'max:200'],
            'todos.*.count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'todos.*.level' => ['nullable', Rule::in(['orange', 'red'])],
            'todos.*.permission' => ['nullable', Rule::in($perms)],
            'todos.*.path' => ['nullable', 'string', 'max:200'],
        ]);
        DB::transaction(function () use ($p, $data) {
            DB::table('core_plugin_todos')->where('plugin_id', $p->id)->delete();
            foreach ($data['todos'] as $t) {
                if (($t['count'] ?? 1) < 1) {
                    continue;
                }
                DB::table('core_plugin_todos')->insert(['plugin_id' => $p->id, 'key' => $t['key'], 'text' => $t['text'], 'count' => $t['count'] ?? 1, 'level' => $t['level'] ?? 'orange',
                    'permission' => $t['permission'] ?? null, 'path' => isset($t['path']) && Manifest::relativePath($t['path']) ? $t['path'] : null, 'updated_at' => now()]);
            }
        });
        Todos::flush();

        return response()->json(['ok' => true]);
    }

    /**
     * E-Mail über easychurch verschicken (Scope mail:send). Empfänger: Konto-IDs (to_users) und/oder Adressen (to), zusammen höchstens 50.
     * Der E-Mail-Testmodus gilt automatisch. Im Protokoll stehen Empfänger und Betreff, nie der Inhalt.
     */
    public function mail(Request $request): JsonResponse
    {
        $this->need($request, 'mail:send');
        $p = $this->plugin($request);
        $data = $request->validate([
            'to' => ['nullable', 'array', 'max:50'], 'to.*' => ['email:rfc', 'max:200'],
            'to_users' => ['nullable', 'array', 'max:50'], 'to_users.*' => ['integer'],
            'subject' => ['required', 'string', 'max:200'],
            'text' => ['required_without:html', 'nullable', 'string', 'max:100000'],
            'html' => ['nullable', 'string', 'max:200000'],
            'reply_to' => ['nullable', 'email:rfc', 'max:200'],
        ]);
        $to = collect($data['to'] ?? [])->merge(User::whereIn('id', $data['to_users'] ?? [])->whereNull('locked_at')->whereNotNull('email')->pluck('email'))
            ->map(fn ($e) => strtolower(trim($e)))->unique()->values();
        if ($to->isEmpty()) {
            return response()->json(['error' => 'Keine Empfänger.'], 422);
        }
        if ($to->count() > 50) {
            return response()->json(['error' => 'Höchstens 50 Empfänger pro Aufruf.'], 422);
        }
        try {
            foreach ($to as $address) {
                Mail::send([], [], function ($m) use ($address, $data) {
                    $m->to($address)->subject($data['subject']);
                    if (! empty($data['reply_to'])) {
                        $m->replyTo($data['reply_to']);
                    }
                    $sm = $m->getSymfonyMessage();
                    if (! empty($data['text'])) {
                        $sm->text($data['text']);
                    }
                    if (! empty($data['html'])) {
                        $sm->html($data['html']);
                    }
                });
            }
        } catch (Throwable $e) {
            return response()->json(['error' => 'Versand fehlgeschlagen. Ist der E-Mail-Versand unter Administration → Einstellungen eingerichtet?'], 502);
        }
        Audit::log('plugin', $p->id, 'mail_sent', ['to' => $to->all(), 'subject' => $data['subject']]);

        return response()->json(['ok' => true, 'sent' => $to->count()]);
    }
}
