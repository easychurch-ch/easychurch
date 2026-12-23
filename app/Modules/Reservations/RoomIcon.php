<?php

namespace App\Modules\Reservations;

use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Raumsymbol: ein SVG in der Form des Raums für die Kachel und den Kopf der Raumseite, in der Farbe des Raums.
 * Es liegt bei den Dateien des Raums (Art «icon»), ein Raum hat höchstens eines. Vom hochgeladenen SVG bleiben nur Formen und Masse;
 * Farben, Skripte, Verweise und Stile fallen weg. Darum darf es direkt in der Seite stehen.
 */
class RoomIcon
{
    public const KIND = 'icon';

    public const MIME = 'image/svg+xml';

    public const MAX_KB = 64;

    /** Erlaubte Formen mit ihren Massen. */
    private const SHAPES = [
        'polygon' => ['points'], 'polyline' => ['points'], 'path' => ['d'], 'line' => ['x1', 'y1', 'x2', 'y2'], 'circle' => ['cx', 'cy', 'r'],
        'ellipse' => ['cx', 'cy', 'rx', 'ry'], 'rect' => ['x', 'y', 'width', 'height', 'rx', 'ry'],
    ];

    private const NUMBERS = ['opacity', 'fill-opacity', 'stroke-opacity', 'stroke-width'];

    private const WORDS = ['stroke-linejoin' => ['miter', 'round', 'bevel'], 'stroke-linecap' => ['butt', 'round', 'square'], 'fill-rule' => ['nonzero', 'evenodd']];

    /** SVG auf einfarbige Formen reduzieren. @return string|null null = nicht lesbar oder keine Form darin */
    public static function clean(string $svg): ?string
    {
        if (strlen($svg) > self::MAX_KB * 1024 || stripos($svg, '<!DOCTYPE') !== false || stripos($svg, '<!ENTITY') !== false) {
            return null;
        }
        $doc = new \DOMDocument;
        $before = libxml_use_internal_errors(true);
        $ok = trim($svg) !== '' && $doc->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $root = $doc->documentElement;
        if (! $ok || $root?->localName !== 'svg') {
            return null;
        }
        $box = trim($root->getAttribute('viewBox')) ?: '0 0 '.(float) $root->getAttribute('width').' '.(float) $root->getAttribute('height');
        if (! preg_match('/^-?[\d.]+(?:[\s,]+-?[\d.]+){3}$/', $box) || min(array_slice(array_map('floatval', preg_split('/[\s,]+/', $box)), 2)) <= 0) {
            return null;
        }
        $shapes = '';
        foreach ((new \DOMXPath($doc))->query('//*[not(ancestor::*[local-name()="defs" or local-name()="mask" or local-name()="clipPath" or local-name()="symbol"])]') as $el) {
            $shapes .= isset(self::SHAPES[$el->localName]) ? self::shape($el) : '';
        }

        return $shapes === '' ? null : '<svg class="room-icon" viewBox="'.$box.'" fill="currentColor" aria-hidden="true">'.$shapes.'</svg>';
    }

    private static function shape(\DOMElement $el): string
    {
        $out = '';
        foreach (self::SHAPES[$el->localName] as $name) {
            $v = trim($el->getAttribute($name));
            if ($v !== '' && preg_match($name === 'd' ? '/^[MmLlHhVvCcSsQqTtAaZzeE\d\s.,+-]+$/' : '/^[eE\d\s.,+-]+$/', $v)) {
                $out .= " {$name}=\"{$v}\"";
            }
        }
        if ($out === '') {
            return '';
        }
        foreach (self::NUMBERS as $name) {
            $v = trim($el->getAttribute($name));
            $out .= preg_match('/^[\d.]+$/', $v) ? " {$name}=\"{$v}\"" : '';
        }
        foreach (self::WORDS as $name => $allowed) {
            $v = trim($el->getAttribute($name));
            $out .= in_array($v, $allowed, true) ? " {$name}=\"{$v}\"" : '';
        }
        $out .= trim($el->getAttribute('fill')) === 'none' ? ' fill="none"' : '';
        $out .= in_array(trim($el->getAttribute('stroke')), ['', 'none'], true) ? '' : ' stroke="currentColor"';

        return "<{$el->localName}{$out}/>";
    }

    /** Symbol setzen, ein bisheriges wird ersetzt. @return bool false = Datei nicht brauchbar */
    public static function store(string $roomId, UploadedFile $file, User $user): bool
    {
        if (($svg = self::clean((string) $file->getContent())) === null) {
            return false;
        }
        $title = mb_substr(trim(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'Raumsymbol', 0, 160);
        DB::transaction(function () use ($roomId, $svg, $title, $user) {
            DB::table('reservations_resource_files')->where('resource_id', $roomId)->where('kind', self::KIND)->delete();
            DB::table('reservations_resource_files')->insert(['id' => (string) Str::uuid7(), 'resource_id' => $roomId, 'kind' => self::KIND, 'title' => $title, 'mime' => self::MIME,
                'size' => strlen($svg), 'content' => base64_encode($svg), 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            Audit::log(Rooms::entity($roomId), $roomId, 'file_added', [self::KIND => ['from' => null, 'to' => $title]]);
        });

        return true;
    }

    /** Symbole zum direkten Einsetzen in die Seite. @param iterable<string> $roomIds @return array<string, string> Raum-ID → SVG */
    public static function for(iterable $roomIds): array
    {
        return DB::table('reservations_resource_files')->whereIn('resource_id', collect($roomIds))->where('kind', self::KIND)->pluck('content', 'resource_id')
            ->map(fn ($c) => self::clean((string) base64_decode($c)))->filter()->all();   // nochmals geprüft: Der Inhalt könnte aus einem Import stammen
    }

    /** Raumnummer am Anfang eines Raum- oder Dateinamens, ohne führende Nullen: «U04a Küche» und «U4a.svg» → «u4a». */
    public static function number(string $name): ?string
    {
        return preg_match('/^\s*([a-z]{1,2})[\s.\-]?0*(\d+)([a-z]?)(?![a-z0-9])/i', $name, $m) ? strtolower($m[1].$m[2].$m[3]) : null;
    }
}
