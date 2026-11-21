<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Verwaltung → Infoseiten (wie im Prototyp): News mit einfachem HTML, erscheinen auf der Übersicht. */
class NewsController extends Controller
{
    public const RIGHT = 'portal.pages.manage';

    /** Nur harmloses HTML: erlaubte Tags, keine Ereignis-Attribute, keine javascript:-Links. */
    public static function cleanHtml(string $html): string
    {
        $html = strip_tags($html, '<p><br><b><strong><i><em><u><mark><a><ul><ol><li><h3><h4><blockquote><small>');
        $html = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html);
        $html = preg_replace('/\s(?:style|srcdoc)\s*=\s*("[^"]*"|\'[^\']*\')/i', '', (string) $html);

        return (string) preg_replace('/href\s*=\s*([\'"])\s*(?:javascript|data|vbscript):[^\'"]*\1/i', 'href="#"', (string) $html);
    }

    public function index(Request $request): View
    {
        Gate::authorize(self::RIGHT);
        $edit = $request->query('edit') ? DB::table('portal_news')->where('id', $request->query('edit'))->first() : null;

        return view('admin.news', [
            'news' => DB::table('portal_news')->orderBy('sort_order')->orderByDesc('published_on')->orderByDesc('created_at')->get(),
            'edit' => $edit, 'isNew' => $request->has('new'),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        $d = $request->validate(['id' => ['nullable', 'uuid'], 'title' => ['required', 'string', 'max:70'], 'subtitle' => ['nullable', 'string', 'max:90'], 'body_html' => ['nullable', 'string', 'max:20000'],
            'author' => ['nullable', 'string', 'max:120'], 'published_on' => ['nullable', 'date_format:Y-m-d'], 'sort_order' => ['nullable', 'integer']], ['title.required' => 'Bitte einen Titel angeben.']);
        if (mb_strlen(trim(strip_tags((string) ($d['body_html'] ?? '')))) > 1500) {
            return back()->withErrors(['body_html' => 'Der Text ist zu lang (höchstens 1500 Zeichen). Die Kachel zeigt den Anfang, «Öffnen» den ganzen Text.'])->withInput();
        }
        $v = ['title' => trim($d['title']), 'subtitle' => trim((string) ($d['subtitle'] ?? '')) ?: null, 'body_html' => self::cleanHtml((string) ($d['body_html'] ?? '')),
            'author' => trim((string) ($d['author'] ?? '')) ?: null, 'published_on' => $d['published_on'] ?? now()->toDateString(), 'is_visible' => $request->boolean('is_visible'),
            'sort_order' => (int) ($d['sort_order'] ?? 0), 'updated_at' => now()];
        if (! empty($d['id'])) {
            DB::table('portal_news')->where('id', $d['id'])->update($v);
            $id = $d['id'];
            Audit::log('portal_news', $id, 'updated', ['title' => ['from' => null, 'to' => $v['title']]]);
        } else {
            $id = (string) Str::uuid7();
            DB::table('portal_news')->insert($v + ['id' => $id, 'created_at' => now()]);
            Audit::log('portal_news', $id, 'created', ['title' => ['from' => null, 'to' => $v['title']]]);
        }

        return redirect()->route('admin.news', ['edit' => $id])->with('status', 'Infoseite gespeichert.');
    }

    public function destroy(string $id): RedirectResponse
    {
        Gate::authorize(self::RIGHT);
        $n = DB::table('portal_news')->where('id', $id)->first() ?? abort(404);
        DB::table('portal_news')->where('id', $id)->delete();
        Audit::log('portal_news', $id, 'deleted', ['title' => ['from' => $n->title, 'to' => null]]);

        return redirect()->route('admin.news')->with('status', 'Infoseite gelöscht.');
    }
}
