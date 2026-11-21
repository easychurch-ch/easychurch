<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Modules\Portal\PortalLists;
use App\Support\Audit;
use App\Support\Lists\ListQuery;
use App\Support\Lists\ListState;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Verwaltung → Infoseiten: Markdown-Seiten und externe Links des Portals (Recht portal.pages.manage). */
class PageController extends Controller
{
    private const RIGHT = 'portal.pages.manage';

    public static function markdown(string $md): string
    {
        return Str::markdown($md, ['html_input' => 'strip', 'allow_unsafe_links' => false]);
    }

    private function query(Request $request): ListQuery
    {
        $def = PortalLists::pages();

        return new ListQuery($def, ListState::fromRequest($request, $def), $request->user());
    }

    public function index(Request $request): View
    {
        Gate::authorize(self::RIGHT);
        $list = $this->query($request);

        return view('admin.pages.index', [
            'list' => $list, 'result' => $list->page(),
            'links' => DB::table('portal_links')->orderBy('sort_order')->orderBy('title')->get(),
            'editLink' => $request->query('link') ? DB::table('portal_links')->where('id', $request->query('link'))->first() : null,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        Gate::authorize(self::RIGHT);

        return $this->query($request)->export((string) $request->query('format', 'xlsx'), 'infoseiten');
    }

    public function create(): View
    {
        Gate::authorize(self::RIGHT);

        return view('admin.pages.form', ['page' => null]);
    }

    public function edit(string $id): View
    {
        Gate::authorize(self::RIGHT);

        return view('admin.pages.form', ['page' => DB::table('portal_pages')->where('id', $id)->first() ?? abort(404)]);
    }

    public function save(Request $request, ?string $id = null): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        $d = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'max:80', 'unique:portal_pages,slug'.($id ? ",{$id}" : '')],
            'content_markdown' => ['nullable', 'string', 'max:200000'],
            'visibility' => ['required', 'in:'.implode(',', PortalLists::VISIBILITY)],
            'sort_order' => ['nullable', 'integer', 'between:0,9999'],
        ], ['title.required' => 'Bitte einen Titel angeben.', 'slug.regex' => 'Kurzname: nur Kleinbuchstaben, Ziffern und Bindestriche (z. B. gottesdienst-zeiten).', 'slug.unique' => 'Dieser Kurzname ist schon vergeben.']);
        $v = ['title' => trim($d['title']), 'slug' => $d['slug'], 'content_markdown' => (string) ($d['content_markdown'] ?? ''), 'visibility' => $d['visibility'],
            'sort_order' => (int) ($d['sort_order'] ?? 100), 'published' => $request->boolean('published'), 'updated_by' => $request->user()->id, 'updated_at' => now()];
        if ($id) {
            abort_unless(DB::table('portal_pages')->where('id', $id)->exists(), 404);
            DB::table('portal_pages')->where('id', $id)->update($v);
            Audit::log('portal_page', $id, 'updated', ['title' => ['from' => null, 'to' => $v['title']], 'published' => ['from' => null, 'to' => $v['published']]]);
        } else {
            $id = (string) Str::uuid7();
            DB::table('portal_pages')->insert($v + ['id' => $id, 'created_at' => now()]);
            Audit::log('portal_page', $id, 'created', ['title' => ['from' => null, 'to' => $v['title']]]);
        }

        return redirect()->route('admin.pages.edit', $id)->with('status', 'Infoseite gespeichert.');
    }

    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        $p = DB::table('portal_pages')->where('id', $id)->first() ?? abort(404);
        DB::table('portal_pages')->where('id', $id)->delete();
        Audit::log('portal_page', $id, 'deleted', ['title' => ['from' => $p->title, 'to' => null]]);

        return redirect()->route('admin.pages')->with('status', "Seite «{$p->title}» gelöscht.");
    }

    /** Vorschau für den Editor: gerendertes Markdown. */
    public function preview(Request $request)
    {
        Gate::authorize(self::RIGHT);

        return response(self::markdown((string) $request->input('md', '')));
    }

    public function saveLink(Request $request): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        $d = $request->validate([
            'id' => ['nullable', 'uuid'], 'title' => ['required', 'string', 'max:255'], 'url' => ['required', 'url:http,https', 'max:500'],
            'description' => ['nullable', 'string', 'max:255'], 'visibility' => ['required', 'in:'.implode(',', PortalLists::VISIBILITY)], 'sort_order' => ['nullable', 'integer', 'between:0,9999'],
        ], ['title.required' => 'Bitte einen Titel angeben.', 'url.url' => 'Bitte eine gültige Adresse mit http:// oder https:// angeben.']);
        $v = ['title' => trim($d['title']), 'url' => $d['url'], 'description' => $d['description'] ?? null, 'visibility' => $d['visibility'], 'sort_order' => (int) ($d['sort_order'] ?? 100), 'updated_at' => now()];
        if (! empty($d['id'])) {
            DB::table('portal_links')->where('id', $d['id'])->update($v);
            Audit::log('portal_link', $d['id'], 'updated', ['title' => ['from' => null, 'to' => $v['title']]]);
        } else {
            $id = (string) Str::uuid7();
            DB::table('portal_links')->insert($v + ['id' => $id, 'created_at' => now()]);
            Audit::log('portal_link', $id, 'created', ['title' => ['from' => null, 'to' => $v['title']]]);
        }

        return redirect()->route('admin.pages')->with('status', 'Link gespeichert.');
    }

    public function destroyLink(string $id): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        $l = DB::table('portal_links')->where('id', $id)->first() ?? abort(404);
        DB::table('portal_links')->where('id', $id)->delete();
        Audit::log('portal_link', $id, 'deleted', ['title' => ['from' => $l->title, 'to' => null]]);

        return redirect()->route('admin.pages')->with('status', 'Link gelöscht.');
    }
}
