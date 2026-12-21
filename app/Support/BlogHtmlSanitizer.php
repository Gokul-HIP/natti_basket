<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Allowlist HTML sanitizer for blog rich text.
 *
 * Only p, h2, h3, ul, ol, li, strong, em, a, blockquote, img and br survive.
 * An img survives only as <img data-blog-image="ID"> (digits), with an optional
 * alt and one size class; src, external URLs and every other attribute are dropped.
 * Unknown elements are unwrapped (their text is kept); script/style-like
 * elements are removed with their contents. Every attribute outside the
 * per-tag allowlist is dropped, which removes event handlers and styles.
 */
class BlogHtmlSanitizer
{
    /** @var array<string, list<string>> */
    private const ALLOWED_TAGS = [
        'p' => [],
        'h2' => [],
        'h3' => [],
        'ul' => [],
        'ol' => [],
        'li' => [],
        'strong' => [],
        'em' => [],
        'a' => ['href', 'title'],
        'blockquote' => [],
        'img' => ['data-blog-image', 'alt', 'class'],
        'br' => [],
    ];

    /** @var list<string> */
    private const IMAGE_SIZE_CLASSES = ['blog-img-small', 'blog-img-medium', 'blog-img-full'];

    /** @var list<string> */
    private const REMOVE_WITH_CONTENT = [
        'script', 'style', 'iframe', 'object', 'embed', 'noscript', 'template',
        'svg', 'math', 'form', 'input', 'button', 'textarea', 'select', 'link', 'meta', 'base', 'head', 'title',
    ];

    /** @var array<string, string> */
    private const NORMALISE = ['b' => 'strong', 'i' => 'em', 'div' => 'p', 'h1' => 'h2', 'h4' => 'h3', 'h5' => 'h3', 'h6' => 'h3'];

    public function sanitize(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->loadHTML(
            '<?xml encoding="UTF-8"><html><body><div id="blog-root">'.$html.'</div></body></html>',
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $document->getElementById('blog-root');
        if (! $root instanceof DOMElement) {
            return '';
        }

        $this->cleanChildren($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }

    private function cleanChildren(DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            if ($child instanceof DOMElement) {
                $this->cleanElement($child);

                continue;
            }

            if ($child->nodeType !== XML_TEXT_NODE) {
                $parent->removeChild($child);
            }
        }
    }

    private function cleanElement(DOMElement $element): void
    {
        $name = strtolower($element->tagName);
        $name = self::NORMALISE[$name] ?? $name;

        if (in_array($name, self::REMOVE_WITH_CONTENT, true)) {
            $element->parentNode?->removeChild($element);

            return;
        }

        if (! array_key_exists($name, self::ALLOWED_TAGS)) {
            $this->cleanChildren($element);
            $this->unwrap($element);

            return;
        }

        if ($name !== strtolower($element->tagName)) {
            $element = $this->rename($element, $name);
        }

        $this->cleanChildren($element);
        $this->cleanAttributes($element, $name);

        if ($name === 'a' && ! $element->hasAttribute('href')) {
            $this->unwrap($element);

            return;
        }

        if ($name === 'img' && ! $element->hasAttribute('data-blog-image')) {
            $element->parentNode?->removeChild($element);
        }
    }

    private function cleanAttributes(DOMElement $element, string $name): void
    {
        $allowed = self::ALLOWED_TAGS[$name];

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $attributeName = strtolower($attribute->name);

            if (! in_array($attributeName, $allowed, true)) {
                $element->removeAttribute($attribute->name);

                continue;
            }

            if ($attributeName === 'href') {
                $safe = $this->safeUrl($attribute->value, false);
                if ($safe === null) {
                    $element->removeAttribute($attribute->name);
                } else {
                    $element->setAttribute($attribute->name, $safe);
                }
            }

            if ($attributeName === 'data-blog-image' && preg_match('/^\d{1,18}$/', trim($attribute->value)) !== 1) {
                $element->removeAttribute($attribute->name);
            }

            if ($attributeName === 'class') {
                $classes = array_values(array_intersect(
                    preg_split('/\s+/', trim($attribute->value)) ?: [],
                    self::IMAGE_SIZE_CLASSES,
                ));
                if ($classes === []) {
                    $element->removeAttribute($attribute->name);
                } else {
                    $element->setAttribute('class', $classes[0]);
                }
            }

            if ($attributeName === 'alt') {
                $element->setAttribute('alt', mb_substr($attribute->value, 0, 200));
            }
        }

        if ($name === 'a') {
            $element->setAttribute('rel', 'noopener');
        }
    }

    private function safeUrl(string $value, bool $image): ?string
    {
        $url = trim(preg_replace('/[\x00-\x20\x7F]+/', '', $value) ?? '');
        if ($url === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }

        if (! $image && preg_match('#^(mailto:|tel:)#i', $url) === 1) {
            return $url;
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $url;
        }

        return null;
    }

    private function unwrap(DOMElement $element): void
    {
        $parent = $element->parentNode;
        if ($parent === null) {
            return;
        }

        while ($element->firstChild !== null) {
            $parent->insertBefore($element->firstChild, $element);
        }

        $parent->removeChild($element);
    }

    private function rename(DOMElement $element, string $name): DOMElement
    {
        $replacement = $element->ownerDocument->createElement($name);
        while ($element->firstChild !== null) {
            $replacement->appendChild($element->firstChild);
        }
        $element->parentNode?->replaceChild($replacement, $element);

        return $replacement;
    }
}
