<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Rebuilds rich text article content from an allowlist that mirrors the shared
 * rich text editor: basic formatting, lists, quotes, links, colors, sizes, and spacing.
 */
class KnowledgeBaseContentService
{
    private const TAGS = [
        'p', 'div', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'a', 'span', 'sub', 'sup',
    ];

    private const REMOVED = [
        'head', 'script', 'style', 'title', 'template', 'noscript', 'iframe',
        'object', 'embed', 'svg', 'math', 'textarea', 'select', 'button',
    ];

    private const MAX_DEPTH = 100;

    private const SPACING_LIMITS = ['px' => 100, '%' => 100, 'pt' => 75, 'em' => 6, 'rem' => 6];

    private const FONT_SIZE_LIMITS = ['px' => 300, '%' => 2000, 'pt' => 200, 'em' => 20, 'rem' => 20];

    /**
     * Return safe HTML for storage and display, or an empty string when there is no visible text.
     */
    public function sanitize(string $html): string
    {
        $html = str_replace("\0", '', mb_scrub($html, 'UTF-8'));
        if (trim($html) === '') {
            return '';
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML(
            '<meta http-equiv="Content-Type" content="text/html; charset=utf-8"><body><kb-root>'.$html.'</kb-root></body>',
            LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $clean = $document->documentElement ? $this->children($document->documentElement, 0) : '';
        $text = html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/[^\s\p{Z}]/u', $text) === 1 ? $clean : '';
    }

    private function children(DOMNode $parent, int $depth): string
    {
        $html = '';
        foreach ($parent->childNodes as $child) {
            if ($child instanceof DOMText) {
                $html .= $this->escape($child->nodeValue ?? '', ENT_NOQUOTES);
            } elseif ($child instanceof DOMElement) {
                $html .= $this->element($child, $depth + 1);
            }
        }

        return $html;
    }

    private function element(DOMElement $node, int $depth): string
    {
        $tag = strtolower($node->nodeName);
        if (in_array($tag, self::REMOVED, true)) {
            return '';
        }
        if ($depth > self::MAX_DEPTH) {
            return $this->escape($node->textContent, ENT_NOQUOTES);
        }
        if ($tag === 'br') {
            return '<br>';
        }

        $styles = $this->styles($node->getAttribute('style'), $tag);
        if ($tag === 'font') {
            $tag = 'span';
            $color = trim($node->getAttribute('color'));
            if (! isset($styles['color']) && $this->allowsStyle('color', $color, $tag)) {
                $styles['color'] = $color;
            }
        }

        $inner = $this->children($node, $depth);
        if (! in_array($tag, self::TAGS, true)) {
            return $inner;
        }

        $attributes = '';
        if ($tag === 'a' && ($href = $this->url($node->getAttribute('href'))) !== null) {
            $attributes .= ' href="'.$this->escape($href, ENT_COMPAT).'"';
        }
        if ($styles !== []) {
            $declarations = array_map(fn (string $property, string $value): string => "$property: $value;", array_keys($styles), $styles);
            $attributes .= ' style="'.$this->escape(implode(' ', $declarations), ENT_COMPAT).'"';
        }

        return "<$tag$attributes>$inner</$tag>";
    }

    /**
     * Keep only the inline styles the editor produces, with strictly validated values.
     *
     * @return array<string, string>
     */
    private function styles(string $style, string $tag): array
    {
        $safe = [];
        foreach (explode(';', $style) as $declaration) {
            [$property, $value] = array_pad(explode(':', $declaration, 2), 2, '');
            $property = strtolower(trim($property));
            $value = trim((string) preg_replace('/\s+/', ' ', $value));
            if ($this->allowsStyle($property, $value, $tag)) {
                $safe[$property] = $value;
            }
        }

        return $safe;
    }

    private function allowsStyle(string $property, string $value, string $tag): bool
    {
        return match ($property) {
            'color', 'background-color' => $this->matches('/\A(?:#[0-9a-f]{3,8}|[a-z]{3,30}|(?:rgb|hsl)a?\([0-9.,%\/ ]{1,60}\))\z/i', $value),
            'font-weight' => $this->matches('/\A(?:normal|bold|bolder|lighter|[1-9]00)\z/i', $value),
            'font-style' => $this->matches('/\A(?:normal|italic|oblique)\z/i', $value),
            'text-decoration', 'text-decoration-line' => $this->matches('/\A(?:none|underline|line-through|overline|solid|double|dotted|dashed|wavy)(?: (?:underline|line-through|overline|solid|double|dotted|dashed|wavy)){0,3}\z/i', $value),
            'text-align' => $this->matches('/\A(?:left|right|center|justify|start|end)\z/i', $value),
            'font-size' => $this->matches('/\A(?:(?:xx?-)?(?:small|large)|medium|smaller|larger)\z/i', $value)
                || $this->length($value, self::FONT_SIZE_LIMITS),
            'margin-top', 'margin-bottom', 'padding-left' => $this->spacing($value),
            'line-height' => strtolower($value) === 'normal' || $this->spacing($value),
            'list-style-type' => in_array($tag, ['ul', 'ol'], true)
                && $this->matches('/\A(?:[a-z-]{1,30}|"[^"<>&\\\\]{1,4}")\z/iu', $value),
            default => false,
        };
    }

    private function matches(string $pattern, string $value): bool
    {
        return preg_match($pattern, $value) === 1;
    }

    private function spacing(string $value): bool
    {
        if (preg_match('/\A\d{1,2}(?:\.\d{1,3})?\z/', $value) === 1) {
            return (float) $value <= 3;
        }

        return $this->length($value, self::SPACING_LIMITS);
    }

    /**
     * @param  array<string, int>  $limits
     */
    private function length(string $value, array $limits): bool
    {
        $matches = [];
        if (preg_match('/\A(\d{1,4}(?:\.\d{1,3})?)(px|pt|em|rem|%)\z/i', $value, $matches) !== 1) {
            return false;
        }

        return (float) $matches[1] <= $limits[strtolower($matches[2])];
    }

    private function url(string $href): ?string
    {
        $href = trim($href);
        $allowed = $href !== '' && mb_strlen($href) <= 2048
            && preg_match('~\A(?:https?://|mailto:|tel:|/|#)~i', $href) === 1;

        return $allowed ? $href : null;
    }

    /**
     * Escape like a browser serializes innerHTML so saved content round-trips through the editor unchanged.
     */
    private function escape(string $value, int $quotes): string
    {
        return str_replace("\u{A0}", '&nbsp;', htmlspecialchars($value, $quotes | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'));
    }
}
