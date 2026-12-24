<?php

namespace App\Support;

/**
 * Einfaches HTML aus Eingaben (News): Der Text wird gelesen und aus einer festen Liste erlaubter Elemente neu aufgebaut. Attribute fallen
 * weg, ausser der Adresse eines Links (http, https, mailto, tel oder eine Seite dieser Anwendung). Alles andere bleibt als reiner Text.
 */
class SafeHtml
{
    private const TAGS = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 'mark', 'a', 'ul', 'ol', 'li', 'h3', 'h4', 'blockquote', 'small'];

    /** Elemente, deren Inhalt kein Text für Leser ist */
    private const DROP = ['script', 'style', 'template', 'noscript', 'iframe', 'object', 'embed', 'svg', 'math', 'head', 'title', 'textarea', 'select', 'noembed', 'noframes', 'xmp', 'plaintext'];

    public static function clean(?string $html): string
    {
        $html = str_replace("\0", '', (string) $html);
        if (trim($html) === '') {
            return '';
        }
        $doc = new \DOMDocument;
        $before = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $body = $doc->getElementsByTagName('body')->item(0);

        return $body ? trim(self::children($body)) : e(strip_tags($html));
    }

    private static function children(\DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= self::node($child);
        }

        return $out;
    }

    private static function node(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) {   // auch CDATA
            return htmlspecialchars($node->data, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }
        if (! $node instanceof \DOMElement) {
            return '';
        }
        $tag = strtolower($node->nodeName);
        if (in_array($tag, self::DROP, true)) {
            return '';
        }
        if (! in_array($tag, self::TAGS, true)) {
            return self::children($node);
        }
        if ($tag === 'br') {
            return '<br>';
        }
        $attributes = '';
        if ($tag === 'a' && ($href = self::href($node->getAttribute('href'))) !== null) {
            $attributes = ' href="'.htmlspecialchars($href, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'" rel="noopener noreferrer"';
        }

        return "<{$tag}{$attributes}>".self::children($node)."</{$tag}>";
    }

    private static function href(string $href): ?string
    {
        // Browser überlesen Steuerzeichen und Leerzeichen in der Adresse («java\nscript:»)
        $href = (string) preg_replace('/[\x00-\x20\x7F]+/', '', $href);
        if ($href === '') {
            return null;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
            return preg_match('#^(https?://|mailto:|tel:)#i', $href) ? $href : null;
        }

        return str_contains(strtok($href, '/?#') ?: '', ':') ? null : $href;
    }
}
