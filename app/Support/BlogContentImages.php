<?php

namespace App\Support;

use DOMDocument;
use DOMElement;

/**
 * Helpers for the <img data-blog-image="ID"> placeholders that live in sanitised blog HTML.
 * The stored HTML never contains a URL; URLs are only attached at render time.
 */
class BlogContentImages
{
    /**
     * @return list<int>
     */
    public function extractIds(string $html): array
    {
        $ids = [];

        foreach ($this->imageElements($this->load($html)) as $img) {
            $ids[] = (int) $img->getAttribute('data-blog-image');
        }

        return array_values(array_unique($ids));
    }

    /**
     * Remove every image placeholder whose ID is not in the allowed list.
     *
     * @param  list<int>  $allowedIds
     */
    public function keepOnly(string $html, array $allowedIds): string
    {
        $document = $this->load($html);

        foreach ($this->imageElements($document) as $img) {
            if (! in_array((int) $img->getAttribute('data-blog-image'), $allowedIds, true)) {
                $img->parentNode?->removeChild($img);
            }
        }

        return $this->export($document);
    }

    /**
     * Replace image IDs with URLs; placeholders without a known URL are skipped (removed).
     *
     * @param  array<int, string>  $urlsById
     */
    public function withUrls(string $html, array $urlsById): string
    {
        $document = $this->load($html);

        foreach ($this->imageElements($document) as $img) {
            $id = (int) $img->getAttribute('data-blog-image');

            if (! isset($urlsById[$id])) {
                $img->parentNode?->removeChild($img);

                continue;
            }

            $img->removeAttribute('data-blog-image');
            $img->setAttribute('src', $urlsById[$id]);
            $img->setAttribute('loading', 'lazy');
        }

        return $this->export($document);
    }

    private function load(string $html): DOMDocument
    {
        $previous = libxml_use_internal_errors(true);
        $document = new DOMDocument('1.0', 'UTF-8');
        $document->loadHTML(
            '<?xml encoding="UTF-8"><html><body><div id="blog-root">'.$html.'</div></body></html>',
            LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET,
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $document;
    }

    /**
     * @return list<DOMElement>
     */
    private function imageElements(DOMDocument $document): array
    {
        $elements = [];

        foreach ($document->getElementsByTagName('img') as $img) {
            if ($img instanceof DOMElement && $img->hasAttribute('data-blog-image')) {
                $elements[] = $img;
            }
        }

        return $elements;
    }

    private function export(DOMDocument $document): string
    {
        $root = $document->getElementById('blog-root');
        if (! $root instanceof DOMElement) {
            return '';
        }

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $document->saveHTML($child);
        }

        return trim($output);
    }
}
