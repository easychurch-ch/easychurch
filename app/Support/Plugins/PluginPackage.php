<?php

namespace App\Support\Plugins;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;
use ZipArchive;

/**
 * Plugin-Paket holen und prüfen, bevor es installiert wird: aus einem GitHub-Repository (Release-ZIP oder Quellcode eines Tags/Branches)
 * oder aus einer hochgeladenen ZIP-Datei. Das Paket wird sicher in einen Zwischenordner entpackt (storage/app/plugin-staging/<token>/),
 * plugin.json gesucht (im Wurzelordner oder im einzigen Unterordner, wie bei GitHub-Archiven) und geprüft.
 * Erst nach der Bestätigung der Scopes verschiebt Plugins::install() den Ordner an seinen Platz.
 */
final class PluginPackage
{
    public const MAX_ZIP_BYTES = 50 * 1024 * 1024;

    public const MAX_FILES_BYTES = 200 * 1024 * 1024;

    public const MAX_ENTRIES = 20000;

    public static function stagingRoot(): string
    {
        return storage_path('app/plugin-staging');
    }

    /**
     * Repository-Angabe vereinheitlichen: «besitzer/name», «https://github.com/besitzer/name(.git)» oder «…/tree/<ref>».
     *
     * @return array{0: string, 1: ?string} Repository und (aus der Adresse) Ref
     */
    public static function parseRepo(string $input): array
    {
        $s = trim($input);
        $s = (string) preg_replace('#^(https?://)?(www\.)?github\.com/#i', '', $s);
        $ref = null;
        if (preg_match('#^([^/]+/[^/]+)/tree/(.+)$#', $s, $m)) {
            [$s, $ref] = [$m[1], $m[2]];
        }
        $s = (string) preg_replace('#\.git$#', '', rtrim($s, '/'));
        if (! preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $s)) {
            throw new PluginException('Repository bitte als «besitzer/name» oder als GitHub-Adresse angeben.');
        }

        return [$s, $ref];
    }

    /**
     * Von GitHub laden. Ohne Ref: neuestes Release (dessen ZIP-Datei, sonst der Quellcode des Tags), ohne Release der Standard-Branch.
     * Mit Ref (Tag oder Branch): Release-ZIP des Tags, sonst der Quellcode dieses Refs.
     *
     * @return array{token: string, manifest: array<string, mixed>, source: array<string, ?string>}
     */
    public static function fromGitHub(string $repo, ?string $ref = null): array
    {
        [$repo, $refFromUrl] = self::parseRepo($repo);
        $ref = trim((string) ($ref ?: $refFromUrl)) ?: null;
        if ($ref !== null && ! preg_match('#^[A-Za-z0-9._/-]{1,120}$#', $ref)) {
            throw new PluginException('Ungültiger Tag oder Branch.');
        }
        $api = self::apiBase()."/repos/{$repo}";
        $release = self::github($ref ? "{$api}/releases/tags/".rawurlencode($ref) : "{$api}/releases/latest");
        $tmp = self::newStaging();
        $zip = $tmp.'/package.zip';
        try {
            if ($release) {
                $tag = (string) ($release['tag_name'] ?? $ref);
                $asset = collect($release['assets'] ?? [])->first(fn ($a) => str_ends_with(strtolower((string) ($a['name'] ?? '')), '.zip'));
                if ($asset && isset($asset['url'])) {
                    self::download($asset['url'], $zip, 'application/octet-stream');
                } else {
                    self::download("{$api}/zipball/".rawurlencode($tag), $zip);
                }
                $ref = $tag;
            } else {
                self::download($ref ? "{$api}/zipball/".str_replace('%2F', '/', rawurlencode($ref)) : "{$api}/zipball", $zip);
            }

            return self::stage($tmp, $zip, ['type' => 'git', 'repo' => $repo, 'ref' => $ref, 'file' => null]);
        } catch (Throwable $e) {
            self::rrmdir($tmp);
            throw $e instanceof PluginException ? $e : new PluginException('Download fehlgeschlagen: '.mb_substr($e->getMessage(), 0, 160));
        }
    }

    /** Neuestes veröffentlichtes Release eines Repositorys oder null. @return array<string, mixed>|null */
    public static function latestRelease(string $repo): ?array
    {
        [$repo] = self::parseRepo($repo);

        return self::github(self::apiBase()."/repos/{$repo}/releases/latest");
    }

    /**
     * Hochgeladene ZIP-Datei prüfen.
     *
     * @return array{token: string, manifest: array<string, mixed>, source: array<string, ?string>}
     */
    public static function fromZip(string $path, string $originalName): array
    {
        if (! is_file($path) || filesize($path) > self::MAX_ZIP_BYTES) {
            throw new PluginException('Die ZIP-Datei fehlt oder ist grösser als 50 MB.');
        }
        $tmp = self::newStaging();
        try {
            copy($path, $tmp.'/package.zip');

            return self::stage($tmp, $tmp.'/package.zip', ['type' => 'zip', 'repo' => null, 'ref' => null, 'file' => mb_substr(basename($originalName), 0, 120)]);
        } catch (Throwable $e) {
            self::rrmdir($tmp);
            throw $e instanceof PluginException ? $e : new PluginException('Die ZIP-Datei konnte nicht gelesen werden.');
        }
    }

    /** Vorbereitetes Paket. @return array{token: string, manifest: array<string, mixed>, source: array<string, ?string>, root: string}|null */
    public static function load(string $token): ?array
    {
        if (! preg_match('/^[A-Za-z0-9]{32}$/', $token) || ! is_file($meta = self::stagingRoot()."/{$token}/meta.json")) {
            return null;
        }
        $m = json_decode((string) file_get_contents($meta), true);

        return is_array($m) ? $m + ['root' => self::stagingRoot()."/{$token}/files/".($m['subdir'] ?? '')] : null;
    }

    public static function discard(string $token): void
    {
        if (preg_match('/^[A-Za-z0-9]{32}$/', $token)) {
            self::rrmdir(self::stagingRoot().'/'.$token);
        }
    }

    /** Zwischenordner, die älter als einen Tag sind, wegräumen. */
    public static function cleanup(): void
    {
        foreach (glob(self::stagingRoot().'/*', GLOB_ONLYDIR) ?: [] as $d) {
            if (filemtime($d) < time() - 86400) {
                self::rrmdir($d);
            }
        }
    }

    /** @return array{token: string, manifest: array<string, mixed>, source: array<string, ?string>} */
    private static function stage(string $tmp, string $zip, array $source): array
    {
        if (filesize($zip) > self::MAX_ZIP_BYTES) {
            throw new PluginException('Das Paket ist grösser als 50 MB.');
        }
        self::extract($zip, $tmp.'/files');
        @unlink($zip);
        $subdir = self::locateRoot($tmp.'/files');
        [$manifest, $errors] = Manifest::parse((string) file_get_contents($tmp.'/files/'.($subdir === '' ? '' : $subdir.'/').Manifest::FILE));
        if (! $manifest) {
            throw new PluginException('plugin.json ist nicht in Ordnung: '.implode(' ', $errors));
        }
        $entry = explode('?', $manifest['entry'], 2)[0];
        if ($entry !== '' && ! file_exists($tmp.'/files/'.($subdir === '' ? '' : $subdir.'/').$entry)) {
            throw new PluginException("Der Einstiegspunkt «{$entry}» fehlt im Paket.");
        }
        $token = basename($tmp);
        file_put_contents($tmp.'/meta.json', json_encode(['token' => $token, 'manifest' => $manifest, 'source' => $source, 'subdir' => $subdir], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return ['token' => $token, 'manifest' => $manifest, 'source' => $source];
    }

    /** Sicher entpacken: keine absoluten Pfade, kein «..», keine Links, Grössen- und Anzahl-Grenzen. */
    public static function extract(string $zipFile, string $dest): void
    {
        $zip = new ZipArchive;
        if ($zip->open($zipFile) !== true) {
            throw new PluginException('Die Datei ist kein gültiges ZIP-Archiv.');
        }
        try {
            if ($zip->numFiles > self::MAX_ENTRIES) {
                throw new PluginException('Das Paket enthält zu viele Dateien.');
            }
            $total = 0;
            @mkdir($dest, 0775, true);
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $st = $zip->statIndex($i);
                $name = str_replace('\\', '/', (string) $st['name']);
                if ($name === '' || str_starts_with($name, '/') || preg_match('#^[A-Za-z]:#', $name) || in_array('..', explode('/', $name), true) || str_contains($name, "\0")) {
                    throw new PluginException('Das Paket enthält einen unzulässigen Pfad.');
                }
                if (str_starts_with($name, '__MACOSX/')) {
                    continue;
                }
                // Symbolische Links (Unix-Attribut) nicht übernehmen
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0170000) === 0120000) {
                    throw new PluginException('Das Paket enthält einen symbolischen Link.');
                }
                $total += (int) $st['size'];
                if ($total > self::MAX_FILES_BYTES) {
                    throw new PluginException('Das Paket ist entpackt grösser als 200 MB.');
                }
                $target = $dest.'/'.$name;
                if (str_ends_with($name, '/')) {
                    @mkdir($target, 0775, true);

                    continue;
                }
                @mkdir(dirname($target), 0775, true);
                $in = $zip->getStream($st['name']);
                $out = $in ? fopen($target, 'wb') : false;
                if (! $in || ! $out) {
                    throw new PluginException('Das Paket konnte nicht entpackt werden (Schreibrechte?).');
                }
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
            }
        } finally {
            $zip->close();
        }
    }

    /** Ordner mit plugin.json: der Wurzelordner oder dessen einziger Unterordner. */
    private static function locateRoot(string $dir): string
    {
        if (is_file($dir.'/'.Manifest::FILE)) {
            return '';
        }
        $entries = array_values(array_diff(scandir($dir) ?: [], ['.', '..']));
        if (count($entries) === 1 && is_dir($dir.'/'.$entries[0]) && is_file($dir.'/'.$entries[0].'/'.Manifest::FILE)) {
            return $entries[0];
        }
        throw new PluginException('Im Paket fehlt plugin.json im Wurzelordner.');
    }

    private static function newStaging(): string
    {
        self::cleanup();
        $d = self::stagingRoot().'/'.Str::random(32);
        if (! @mkdir($d, 0775, true) && ! is_dir($d)) {
            throw new PluginException('Zwischenordner kann nicht angelegt werden (storage/app/plugin-staging).');
        }

        return $d;
    }

    public static function apiBase(): string
    {
        return rtrim((string) (config('easychurch.github_api') ?: 'https://api.github.com'), '/');
    }

    /** GitHub-Token aus der .env oder null. */
    public static function token(): ?string
    {
        return trim((string) config('easychurch.plugin_token')) ?: null;
    }

    /** true, wenn GitHub den Token beim letzten Aufruf von api() abgelehnt hat und es ohne ging. */
    public static bool $tokenRejected = false;

    private static function request(string $accept = 'application/vnd.github+json', ?string $token = null)
    {
        $req = Http::timeout(60)->withHeaders(['Accept' => $accept, 'X-GitHub-Api-Version' => '2022-11-28', 'User-Agent' => 'easychurch-plugins']);
        if ($token) {
            $req = $req->withToken($token);
        }

        return $req;
    }

    /** GitHub-API lesen (Pfad wie «/repos/x/y/releases/latest»): Antwort oder null bei 404. Mit $auth = false ohne Token. @return array<int|string, mixed>|null */
    public static function api(string $path, bool $auth = true): ?array
    {
        return self::github(self::apiBase().$path, $auth);
    }

    /** Release-Angaben oder null (kein Release). @return array<string, mixed>|null */
    private static function github(string $url, bool $auth = true): ?array
    {
        self::$tokenRejected = false;
        $token = $auth ? self::token() : null;
        try {
            $res = self::request(token: $token)->get($url);
            if ($token && in_array($res->status(), [401, 403], true) && $res->header('X-RateLimit-Remaining') !== '0') {
                self::$tokenRejected = true;   // öffentliche Plugins sollen trotz abgelaufenem Token gehen
                $res = self::request()->get($url);
            }
        } catch (Throwable $e) {
            throw new PluginException('GitHub nicht erreichbar: '.mb_substr($e->getMessage(), 0, 160));
        }
        if ($res->status() === 404 && self::$tokenRejected) {
            throw new PluginException('GitHub lehnt den Token ab (abgelaufen, widerrufen oder ohne Leserecht «Contents» für dieses Repository).');
        }
        if ($res->status() === 404) {
            return null;
        }
        if (in_array($res->status(), [401, 403], true)) {
            throw new PluginException('GitHub verweigert den Zugriff (bei einem privaten Repository: EASYCHURCH_PLUGIN_TOKEN in der .env prüfen).');
        }
        if (! $res->ok()) {
            throw new PluginException('GitHub antwortete mit Status '.$res->status().'.');
        }

        return (array) $res->json();
    }

    private static function download(string $url, string $dest, string $accept = 'application/vnd.github+json'): void
    {
        $token = self::token();
        $res = self::request($accept, $token)->withOptions(['sink' => $dest])->get($url);
        if ($token && in_array($res->status(), [401, 403], true) && $res->header('X-RateLimit-Remaining') !== '0') {
            $res = self::request($accept)->withOptions(['sink' => $dest])->get($url);
        }
        if ($res->status() === 404) {
            throw new PluginException('Repository, Tag oder Branch nicht gefunden (bei einem privaten Repository: fehlt der Token?).');
        }
        if (! $res->successful()) {
            throw new PluginException('Download von GitHub fehlgeschlagen (Status '.$res->status().').');
        }
        if (! is_file($dest) || filesize($dest) === 0) {
            file_put_contents($dest, $res->body());   // Http::fake schreibt nicht in die sink-Datei
        }
    }

    public static function rrmdir(string $dir): void
    {
        if (is_link($dir) || is_file($dir)) {
            @unlink($dir);

            return;
        }
        if (! is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $e) {
            self::rrmdir($dir.'/'.$e);
        }
        @rmdir($dir);
    }

    /** Ordner verschieben (rename, sonst kopieren und löschen). */
    public static function move(string $from, string $to): void
    {
        [$from, $to] = [rtrim($from, '/'), rtrim($to, '/')];
        @mkdir(dirname($to), 0775, true);
        if (@rename($from, $to)) {
            return;
        }
        self::copyDir($from, $to);
        self::rrmdir($from);
    }

    public static function copyDir(string $from, string $to): void
    {
        @mkdir($to, 0775, true);
        foreach (array_diff(scandir($from) ?: [], ['.', '..']) as $e) {
            if (is_dir($from.'/'.$e) && ! is_link($from.'/'.$e)) {
                self::copyDir($from.'/'.$e, $to.'/'.$e);
            } elseif (! is_link($from.'/'.$e) && ! @copy($from.'/'.$e, $to.'/'.$e)) {
                throw new PluginException("Datei {$e} kann nicht kopiert werden (Schreibrechte?).");
            }
        }
    }
}
