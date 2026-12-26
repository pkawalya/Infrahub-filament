<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Turns the HTML of an email template into the one simple design of
 * emails/layouts/brand: the heading and the main button are taken out, coloured
 * boxes become white cards, and every colour, size and emoji in it is dropped.
 */
class EmailBody
{
    private const EMOJI = '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{23E9}-\x{23FA}\x{2B00}-\x{2BFF}\x{FE0F}\x{200D}]+\s?/u';

    private const CARD = 'margin:0 0 14px; padding:18px 20px; background-color:#ffffff; border:1px solid #e2e8f0; border-radius:12px; text-align:left;';

    /** @return array{heading: ?string, url: ?string, label: ?string, html: string} */
    public static function simplify(string $html): array
    {
        $dom = new DOMDocument;
        $quiet = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div id="body">'.preg_replace(self::EMOJI, '', static::withoutBlanks($html)).'</div>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($quiet);

        $body = $dom->getElementById('body');
        $xpath = new DOMXPath($dom);
        if (! $body) {
            return ['heading' => null, 'url' => null, 'label' => null, 'html' => e(strip_tags($html))];
        }

        foreach (iterator_to_array($xpath->query('//script|//style|//title|//meta|//link', $body)) as $node) {
            $node->parentNode->removeChild($node);
        }

        $title = $xpath->query('.//h1|.//h2', $body)->item(0);
        $heading = $title ? trim($title->textContent) : null;
        $title?->parentNode->removeChild($title);

        $url = $label = null;
        foreach (iterator_to_array($xpath->query('.//a', $body)) as $link) {
            if (! str_contains($link->getAttribute('style'), 'inline-block')) {
                continue;
            }
            $label ??= trim($link->textContent, " \t\n\r→");
            $url ??= trim($link->getAttribute('href')) ?: null;
            $link->parentNode->removeChild($link);
            if ($url) {
                break;
            }
        }

        static::restyle($body, false);

        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return ['heading' => $heading ?: null, 'url' => $url, 'label' => $label ?: null, 'html' => $out];
    }

    /** Leave out variables nobody filled in, with the label in front of them ("Due: {{due_date}} · "). */
    public static function withoutBlanks(string $text): string
    {
        $text = preg_replace('/(?:\b[A-Z][\w ]*:\s*)?\{\{\w+\}\}(?:\s*·\s*)?/u', '', $text);

        return preg_replace('/\s*\(\s*\)/', '', $text);
    }

    private static function restyle(DOMElement $parent, bool $inCard): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($node->tagName);
            $was = $node->getAttribute('style');
            $isCard = ! $inCard && ($tag === 'table' || ($tag === 'div' && str_contains($was, 'background')));
            static::restyle($node, $inCard || $isCard);

            if (! in_array($tag, ['br', 'hr', 'img', 'td', 'th'], true) && static::isBlank($node)) {
                $node->parentNode->removeChild($node);

                continue;
            }

            foreach (['style', 'class', 'bgcolor', 'color'] as $attribute) {
                if ($tag !== 'img') {
                    $node->removeAttribute($attribute);
                }
            }

            $firstCell = in_array($tag, ['td', 'th'], true) && ! static::previousElement($node) && static::nextElement($node);
            $style = match (true) {
                $tag === 'p' => $inCard ? 'margin:0 0 6px;' : 'margin:0 16px 14px; text-align:center;',
                $tag === 'div' => $isCard ? self::CARD : '',
                in_array($tag, ['h1', 'h2', 'h3', 'h4'], true) => 'margin:0 0 10px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; color:#172033;',
                $tag === 'table' => 'width:100%; border-collapse:collapse;',
                $tag === 'td', $tag === 'th' => 'padding:6px 8px 6px 0; font-size:13px; text-align:left; vertical-align:top; color:'.($firstCell ? '#64748b' : '#172033').';',
                $tag === 'strong', $tag === 'b' => 'color:#172033;',
                $tag === 'a' => 'color:#152d4a; font-weight:600;',
                in_array($tag, ['ul', 'ol'], true) => 'margin:0 0 14px; padding-left:20px; text-align:left;',
                default => '',
            };
            if ($style !== '') {
                $node->setAttribute('style', $style);
            }

            if ($isCard && $tag === 'table') {
                $card = $node->ownerDocument->createElement('div');
                $card->setAttribute('style', self::CARD);
                $node->parentNode->replaceChild($card, $node);
                $card->appendChild($node);
            }
        }
    }

    private static function isBlank(DOMElement $node): bool
    {
        return trim(str_replace("\u{A0}", ' ', $node->textContent)) === '' && $node->getElementsByTagName('img')->length === 0;
    }

    private static function previousElement(DOMNode $node): ?DOMElement
    {
        while ($node = $node->previousSibling) {
            if ($node instanceof DOMElement) {
                return $node;
            }
        }

        return null;
    }

    private static function nextElement(DOMNode $node): ?DOMElement
    {
        while ($node = $node->nextSibling) {
            if ($node instanceof DOMElement) {
                return $node;
            }
        }

        return null;
    }
}
