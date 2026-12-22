<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\Avatar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Profilbilder ausliefern sowie das eigene Bild hochladen und entfernen (Regeln in App\Support\Avatar). */
class AvatarController extends Controller
{
    public function show(int $user, string $key): Response
    {
        abort_unless(hash_equals(Avatar::key($user), $key), 404);
        $image = Avatar::image($user);
        $mime = $image === null ? null : Avatar::mime($image);
        if ($mime === null) {
            return response('', 404)->header('Cache-Control', 'no-store');
        }

        // Die Adresse ändert sich mit jedem neuen Bild (?v=…)
        return response($image)->header('Content-Type', $mime)->header('Cache-Control', 'private, max-age=86400')->header('X-Content-Type-Options', 'nosniff');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['avatar' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp,image/gif', 'max:10240']], [
            'avatar.required' => 'Bitte ein Bild auswählen.', 'avatar.uploaded' => 'Das Bild ist zu gross. Bitte ein kleineres wählen.', 'avatar.max' => 'Das Bild ist zu gross (höchstens 10 MB).',
            'avatar.mimetypes' => 'Bitte ein Bild im Format JPG, PNG, WebP oder GIF wählen.',
        ]);
        if (! Avatar::saveOwn($request->user(), $request->file('avatar'))) {
            return back()->withErrors(['avatar' => 'Dieses Bild lässt sich nicht verarbeiten. Bitte ein anderes oder kleineres wählen.']);
        }
        Audit::log('user', (string) $request->user()->id, 'avatar_updated');

        return back()->with('status', 'Profilbild gespeichert.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Avatar::removeOwn($request->user());
        Audit::log('user', (string) $request->user()->id, 'avatar_removed');

        return back()->with('status', 'Eigenes Bild entfernt.');
    }
}
