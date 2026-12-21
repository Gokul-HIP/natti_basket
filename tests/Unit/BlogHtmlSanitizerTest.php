<?php

namespace Tests\Unit;

use App\Support\BlogHtmlSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BlogHtmlSanitizerTest extends TestCase
{
    private function sanitize(string $html): string
    {
        return (new BlogHtmlSanitizer)->sanitize($html);
    }

    public function test_allowed_tags_are_preserved(): void
    {
        $html = '<h2>T</h2><h3>S</h3><p>a <strong>b</strong> <em>c</em><br>d</p><ul><li>x</li></ul><ol><li>y</li></ol><blockquote>q</blockquote>';

        $this->assertSame($html, $this->sanitize($html));
    }

    public function test_scripts_and_event_attributes_are_stripped(): void
    {
        $out = $this->sanitize('<p onclick="a()" onmouseover="b()">Hi</p><script>alert(1)</script><style>p{}</style><iframe src="x"></iframe>');

        $this->assertSame('<p>Hi</p>', $out);
    }

    public function test_links_get_rel_noopener_and_unsafe_hrefs_are_removed(): void
    {
        $this->assertSame(
            '<p><a href="https://example.com" rel="noopener">ok</a></p>',
            $this->sanitize('<p><a href="https://example.com" target="_blank" rel="opener" onclick="x()">ok</a></p>'),
        );

        $this->assertStringNotContainsString('javascript', $this->sanitize('<a href="javascript:alert(1)">x</a>'));
        $this->assertStringNotContainsString('javascript', $this->sanitize('<a href=" JaVa&#x09;script:alert(1)">x</a>'));
        $this->assertStringNotContainsString('<a', $this->sanitize('<a href="data:text/html,<b>">x</a>'));
        $this->assertStringContainsString('x', $this->sanitize('<a href="javascript:alert(1)">x</a>'));
    }

    public function test_images_survive_only_as_an_id_placeholder_with_alt_and_size_class(): void
    {
        $out = $this->sanitize('<p><img data-blog-image="42" alt="Kale" class="blog-img-small evil" src="https://x.test/a.png" onerror="x()" style="x" width="9"></p>');

        $this->assertSame('<p><img data-blog-image="42" alt="Kale" class="blog-img-small"></p>', $out);
    }

    public function test_images_without_a_numeric_id_or_with_external_sources_are_removed(): void
    {
        $this->assertSame('', $this->sanitize('<img src="https://cdn.example.com/a.png" alt="A">'));
        $this->assertSame('', $this->sanitize('<img src="javascript:alert(1)" onerror="x()">'));
        $this->assertSame('', $this->sanitize('<img src="data:image/svg+xml;base64,PHN2Zz4=">'));
        $this->assertSame('', $this->sanitize('<img data-blog-image="12abc">'));
        $this->assertSame('', $this->sanitize('<img data-blog-image="javascript:alert(1)">'));
        $this->assertSame('', $this->sanitize('<img data-blog-image="">'));
    }

    public function test_unknown_image_classes_are_dropped_and_only_one_size_class_is_kept(): void
    {
        $this->assertSame('<img data-blog-image="7">', $this->sanitize('<img data-blog-image="7" class="foo bar">'));
        $this->assertSame('<img data-blog-image="7" class="blog-img-full">', $this->sanitize('<img data-blog-image="7" class="blog-img-full blog-img-small">'));
    }

    public function test_unknown_elements_are_unwrapped_and_formatting_tags_normalised(): void
    {
        $this->assertSame('<p><strong>a</strong> <em>b</em> text</p>', $this->sanitize('<p><b>a</b> <i>b</i> <span class="x">text</span></p>'));
        $this->assertSame('<h2>Big</h2>', $this->sanitize('<h1>Big</h1>'));
        $this->assertSame('<p>boxed</p>', $this->sanitize('<div style="x">boxed</div>'));
    }

    #[DataProvider('hostilePayloads')]
    public function test_hostile_payloads_never_survive(string $payload): void
    {
        $out = strtolower($this->sanitize($payload));

        $this->assertStringNotContainsString('<script', $out);
        $this->assertStringNotContainsString('onerror', $out);
        $this->assertStringNotContainsString('onload', $out);
        $this->assertStringNotContainsString('javascript:', $out);
        $this->assertStringNotContainsString('<svg', $out);
        $this->assertStringNotContainsString('<iframe', $out);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function hostilePayloads(): array
    {
        return [
            'svg onload' => ['<svg onload="alert(1)"><circle/></svg>'],
            'img onerror' => ['<img src=x onerror=alert(1)>'],
            'nested script' => ['<p><scr<script>ipt>alert(1)</scr</script>ipt></p>'],
            'iframe' => ['<iframe src="javascript:alert(1)"></iframe>'],
            'form' => ['<form action="javascript:alert(1)"><input onfocus="x()" autofocus></form>'],
            'math' => ['<math><mi xlink:href="javascript:alert(1)">x</mi></math>'],
            'anchor entity' => ['<a href="jav&#x61;script:alert(1)">x</a>'],
        ];
    }

    public function test_empty_input_returns_empty_string(): void
    {
        $this->assertSame('', $this->sanitize(''));
        $this->assertSame('', $this->sanitize('   '));
        $this->assertSame('', $this->sanitize('<script>1</script>'));
    }
}
