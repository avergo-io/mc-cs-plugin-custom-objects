<?php

declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Service;

class HtmlSanitizer
{
    private const DANGEROUS_TAGS = [
        'script', 'iframe', 'form', 'object', 'embed', 'applet',
        'meta', 'link', 'base', 'frameset', 'frame',
    ];

    /**
     * Sanitize HTML for safe email rendering.
     * Strips dangerous tags and event handler attributes.
     */
    public function sanitize(string $html): string
    {
        // Strip dangerous tags and their content
        foreach (self::DANGEROUS_TAGS as $tag) {
            $html = preg_replace(
                '/<'.$tag.'[^>]*>.*?<\/'.$tag.'>/is',
                '',
                $html
            ) ?? $html;
            // Also strip self-closing/unclosed tags
            $html = preg_replace(
                '/<'.$tag.'[^>]*\/?>/i',
                '',
                $html
            ) ?? $html;
        }

        // Strip on* event handler attributes
        $html = preg_replace(
            '/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i',
            '',
            $html
        ) ?? $html;

        // Strip javascript: protocol in href/src/action attributes
        $html = preg_replace(
            '/(href|src|action)\s*=\s*["\']?\s*javascript\s*:/i',
            '$1="blocked:',
            $html
        ) ?? $html;

        return trim($html);
    }
}
