<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Profilbilder: eigenes Bild vor Gravatar vor Initialen. Bilder gibt es nur für Konten; Personen zeigen das Bild ihres verknüpften Kontos.
 *
 * Gravatar fragt nur der Server (mit dem Hash der E-Mail-Adresse), nie der Browser: So erfährt Gravatar nicht, wer easychurch benutzt,
 * und der Hash steht in keiner Seite. Für Personen ohne Konto wird nichts angefragt.
 */
class Avatar
{
    public const SIZE = 256;

    private const FRESH_DAYS = 7;   // Bild von Gravatar

    private const EMPTY_DAYS = 1;   // Gravatar hat kein Bild

    private const DOWN = 'avatar.gravatar-down';

    private const MAP = 'avatars.map';

    /** Alle Konten in einer Abfrage pro Seite, ohne die Bilder selbst. @return array{users: array<int, object>, persons: array<string, int>} */
    private static function map(): array
    {
        if (! app()->bound(self::MAP)) {
            try {
                $map = [
                    'users' => DB::table('users as u')->leftJoin('core_avatars as a', 'a.user_id', '=', 'u.id')
                        ->selectRaw('u.id, u.email, a.own_at, a.gravatar_hash, a.gravatar_at, (a.gravatar is not null) as has_gravatar')->get()->keyBy('id')->all(),
                    'persons' => DB::table('people_persons')->whereNotNull('user_id')->pluck('user_id', 'id')->all(),
                ];
            } catch (Throwable) {
                $map = ['users' => [], 'persons' => []];   // Datenbank-Anpassung beim Update steht noch aus
            }
            app()->instance(self::MAP, $map);
        }

        return app(self::MAP);
    }

    public static function flush(): void
    {
        app()->forgetInstance(self::MAP);
    }

    public static function hash(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email === '' ? null : hash('sha256', $email);
    }

    /** Adresse des Bildes oder null, wenn es sicher keines gibt. */
    public static function url(?int $userId): ?string
    {
        $u = $userId ? (self::map()['users'][$userId] ?? null) : null;
        if (! $u) {
            return null;
        }
        if ($u->own_at) {
            $version = 'o'.strtotime($u->own_at);
        } else {
            $hash = self::hash($u->email);
            if ($hash === null || (self::fresh($u, $hash) && ! $u->has_gravatar)) {
                return null;
            }
            $version = $u->gravatar_hash === $hash && $u->gravatar_at ? 'g'.strtotime($u->gravatar_at) : 'g0';
        }

        return route('avatar', ['user' => $u->id, 'key' => self::key($u->id), 'v' => $version]);
    }

    /** Die Adressen sind nicht erratbar: Bilder sieht nur, wer die Person in easychurch auch sieht. */
    public static function key(int $userId): string
    {
        return substr(hash_hmac('sha256', 'avatar:'.$userId, (string) config('app.key')), 0, 24);
    }

    public static function personUser(?string $personId): ?int
    {
        $id = $personId ? (self::map()['persons'][$personId] ?? null) : null;

        return $id === null ? null : (int) $id;
    }

    public static function initials(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (! $parts) {
            return '?';
        }

        return mb_strtoupper(count($parts) > 1 ? mb_substr($parts[0], 0, 1).mb_substr(end($parts), 0, 1) : mb_substr($parts[0], 0, 2));
    }

    /** Rundes Bild; darunter liegen die Initialen und bleiben sichtbar, wenn kein Bild geladen werden kann. */
    public static function html(?int $userId, string $name, int $size = 24, string $class = ''): HtmlString
    {
        $url = self::url($userId);

        return new HtmlString('<span class="av'.($class !== '' ? ' '.e($class) : '').'" style="--av:'.$size.'px" aria-hidden="true"><span class="av-i">'.e(self::initials($name)).'</span>'
            .($url ? '<img src="'.e($url).'" alt="" width="'.$size.'" height="'.$size.'" loading="lazy" draggable="false" onerror="this.remove()">' : '').'</span>');
    }

    public static function forPerson(?string $personId, string $name, int $size = 24, string $class = ''): HtmlString
    {
        return self::html(self::personUser($personId), $name, $size, $class);
    }

    /** Bild eines Kontos (Binärdaten) oder null. Fragt bei Bedarf Gravatar. */
    public static function image(int $userId): ?string
    {
        $u = DB::table('users as u')->leftJoin('core_avatars as a', 'a.user_id', '=', 'u.id')->where('u.id', $userId)
            ->first(['u.id', 'u.email', 'a.own', 'a.gravatar', 'a.gravatar_hash', 'a.gravatar_at']);
        if (! $u) {
            return null;
        }
        if ($u->own !== null) {
            return base64_decode($u->own);
        }
        $hash = self::hash($u->email);
        if ($hash === null) {
            return null;
        }
        $known = $u->gravatar_hash === $hash && $u->gravatar !== null ? base64_decode($u->gravatar) : null;
        if (self::fresh((object) ['gravatar_hash' => $u->gravatar_hash, 'gravatar_at' => $u->gravatar_at, 'has_gravatar' => $u->gravatar !== null], $hash)) {
            return $known;
        }
        $image = self::fetch($hash);
        if ($image === false) {
            return $known;   // nicht erreichbar: altes Bild behalten, später nochmals fragen
        }
        DB::table('core_avatars')->upsert(
            [['user_id' => $userId, 'gravatar' => $image === null ? null : base64_encode($image), 'gravatar_hash' => $hash, 'gravatar_at' => now()]],
            ['user_id'], ['gravatar', 'gravatar_hash', 'gravatar_at']);
        self::flush();

        return $image;
    }

    /** Auf «Mein Profil» soll ein neues Bild bei Gravatar sofort erscheinen, nicht erst nach Tagen. */
    public static function recheck(User $user): void
    {
        DB::table('core_avatars')->where('user_id', $user->id)->where('gravatar_at', '<', now()->subMinutes(5))->update(['gravatar_at' => null]);
        self::flush();
    }

    public static function hasOwn(int $userId): bool
    {
        return (bool) (self::map()['users'][$userId]->own_at ?? null);
    }

    public static function saveOwn(User $user, UploadedFile $file): bool
    {
        $image = self::square((string) $file->getContent());
        if ($image === null) {
            return false;
        }
        DB::table('core_avatars')->upsert([['user_id' => $user->id, 'own' => base64_encode($image), 'own_at' => now()]], ['user_id'], ['own', 'own_at']);
        self::flush();

        return true;
    }

    public static function removeOwn(User $user): void
    {
        DB::table('core_avatars')->where('user_id', $user->id)->update(['own' => null, 'own_at' => null]);
        self::flush();
    }

    private static function fresh(object $u, string $hash): bool
    {
        return $u->gravatar_hash === $hash && $u->gravatar_at
            && strtotime($u->gravatar_at) > now()->subDays($u->has_gravatar ? self::FRESH_DAYS : self::EMPTY_DAYS)->getTimestamp();
    }

    /** @return string|null|false Bild, null = kein Bild vorhanden, false = Gravatar nicht erreichbar */
    private static function fetch(string $hash): string|null|false
    {
        if (Cache::has(self::DOWN)) {
            return false;
        }
        try {
            $r = Http::connectTimeout(3)->timeout(5)->withHeaders(['User-Agent' => 'easychurch'])
                ->get('https://gravatar.com/avatar/'.$hash, ['s' => self::SIZE, 'd' => '404', 'r' => 'g']);
            if ($r->status() === 404) {
                return null;
            }
            if ($r->successful() && self::mime($r->body()) !== null) {
                return $r->body();
            }
        } catch (Throwable) {
            // unten: kurz nicht mehr fragen
        }
        Cache::put(self::DOWN, true, now()->addMinutes(10));   // sonst wartet jedes Bild einer langen Liste auf die Zeitgrenze

        return false;
    }

    /** Nur echte Bildformate, die der Browser nicht als Dokument ausführt (kein SVG). */
    public static function mime(string $data): ?string
    {
        $info = @getimagesizefromstring($data);

        return $info && in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) ? $info['mime'] : null;
    }

    /** Quadratisch aus der Mitte, 256 × 256, als JPEG neu gespeichert (ohne Aufnahmeort und andere Angaben aus dem Foto). */
    private static function square(string $data): ?string
    {
        $info = self::mime($data) ? getimagesizefromstring($data) : null;
        if (! $info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 20_000_000) {
            return null;
        }
        if (! function_exists('imagecreatefromstring')) {
            // PHP ohne gd: nur annehmen, was der Browser schon zugeschnitten hat
            return $info[0] === $info[1] && $info[0] <= 512 && $info['mime'] === 'image/jpeg' ? $data : null;
        }
        $src = @imagecreatefromstring($data);
        if (! $src) {
            return null;
        }
        if ($info['mime'] === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($data));
            $angle = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
            $src = $angle ? (imagerotate($src, $angle, 0) ?: $src) : $src;
        }
        [$w, $h] = [imagesx($src), imagesy($src)];
        $side = min($w, $h);
        $out = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::SIZE, self::SIZE, $side, $side);
        ob_start();
        imagejpeg($out, null, 88);

        return (string) ob_get_clean();
    }
}
