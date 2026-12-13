<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Facades\Storage;

class RichTextSanitizer
{
    const ALLOWED_TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'sub', 'sup', 'ul', 'ol', 'li', 'blockquote', 'figure', 'figcaption', 'img', 'h2', 'h3', 'h4'];
    const DROPPED_TAGS = ['script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'form', 'input', 'button', 'textarea', 'select', 'option', 'svg', 'math', 'link', 'meta', 'base', 'template', 'noscript', 'video', 'audio', 'source', 'title', 'head'];
    const MAX_IMAGES = 10;

    public static function clean($html)
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }

        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->documentElement;
        if (!$root) {
            return '';
        }

        $images = 0;
        self::sanitizeChildren($root, $images);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }

    public static function hasContent($html)
    {
        if (stripos($html, '<img') !== false) {
            return true;
        }

        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(str_replace("\xC2\xA0", ' ', $text)) !== '';
    }

    private static function sanitizeChildren(DOMNode $node, &$images)
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                continue;
            }

            if (!$child instanceof DOMElement) {
                $node->removeChild($child);
                continue;
            }

            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROPPED_TAGS, true)) {
                $node->removeChild($child);
                continue;
            }

            self::sanitizeChildren($child, $images);

            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            $src = trim($child->getAttribute('src'));
            $alt = trim($child->getAttribute('alt'));
            foreach (iterator_to_array($child->attributes) as $attribute) {
                $child->removeAttribute($attribute->nodeName);
            }

            if ($tag === 'img') {
                if ($images >= self::MAX_IMAGES || !self::isAllowedImage($src)) {
                    $node->removeChild($child);
                    continue;
                }
                $images++;
                $child->setAttribute('src', $src);
                if ($alt !== '') {
                    $child->setAttribute('alt', mb_substr($alt, 0, 200));
                }
            }

            if ($tag === 'figure') {
                $child->setAttribute('class', 'image');
            }
        }
    }

    private static function isAllowedImage($src)
    {
        if ($src === '' || preg_match('#[\s"\'<>]|\.\.#', $src)) {
            return false;
        }

        $prefix = Storage::disk('public')->url(EditorImage::FOLDER . '/');

        return strpos($src, $prefix) === 0;
    }
}
