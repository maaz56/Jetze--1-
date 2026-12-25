<?php

namespace App\Support;

use DOMDocument;
use DOMElement;

/** Formatting helpers for the server-rendered public pages. */
class PublicContent
{
    private const TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'a', 'blockquote',
        'img', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'span', 'div', 'pre', 'code',
    ];

    private const ATTRIBUTES = ['href', 'src', 'alt', 'title', 'class', 'target', 'rel'];

    /** Same "AED 1,234.00" shape the Vue app shows. Empty when there is no real price. */
    public static function money(?array $price): string
    {
        $amount = (float) ($price['amount'] ?? 0);

        return $amount > 0 ? ($price['currency'] ?? 'AED') . ' ' . number_format($amount, 2) : '';
    }

    public static function photo(string $id, int $width = 800): string
    {
        return "https://images.unsplash.com/{$id}?w={$width}&auto=format&fit=crop&q=75";
    }

    /** Allow-list clean of editor HTML: it is printed unescaped on the page. */
    public static function html(?string $html): string
    {
        if (!$html) {
            return '';
        }

        $html = preg_replace('#<(script|style|iframe|object)\b[^>]*>.*?</\1>#is', '', $html);
        $html = strip_tags($html, self::TAGS);

        $document = new DOMDocument();
        libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();

        /** @var DOMElement $element */
        foreach (iterator_to_array($document->getElementsByTagName('*')) as $element) {
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $name = strtolower($attribute->nodeName);
                $value = strtolower(preg_replace('/[\x00-\x20]+/', '', $attribute->nodeValue));
                $unsafeLink = in_array($name, ['href', 'src'], true)
                    && preg_match('/^(javascript|data|vbscript):/', $value);

                if (!in_array($name, self::ATTRIBUTES, true) || $unsafeLink) {
                    $element->removeAttribute($attribute->nodeName);
                }
            }
        }

        $root = $document->getElementsByTagName('div')->item(0);
        $clean = '';
        foreach ($root?->childNodes ?? [] as $child) {
            $clean .= $document->saveHTML($child);
        }

        return $clean;
    }
}
