<?php

namespace Hgabka\NodeBundle\Tests\LinkCheck;

use Hgabka\NodeBundle\LinkCheck\LinkExtractor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class LinkExtractorTest extends TestCase
{
    /**
     * @return iterable<string, array{string, mixed, list<string>}>
     */
    public static function values(): iterable
    {
        yield 'attributes' => ['content', '<a href="/about?a=1&amp;b=2">x</a><img src=\'/uploads/a.jpg\'>', ['/about?a=1&b=2', '/uploads/a.jpg']];
        yield 'tokens, listed once' => ['content', '<a href="[NT12]">x</a> [hu:M3]', ['[NT12]', '[hu:M3]']];
        yield 'full address in any field' => ['name', ' https://example.com/x ', ['https://example.com/x']];
        yield 'path in a link field' => ['target', '/new-page', ['/new-page']];
        yield 'path in another field' => ['path', '/new-page', []];
        yield 'not addresses' => ['content', '<a href="mailto:a@b.hu">1</a><a href="#top">2</a><a href="tel:+36">3</a><a href="{{ url }}">4</a><a href="%%link%%">5</a>', []];
        yield 'json' => ['data', ['url' => '/a', 'nested' => ['text' => '<a href="/b">b</a>']], ['/a', '/b']];
        yield 'plain text' => ['content', 'see the https://example.com page', []];
        yield 'empty' => ['url', null, []];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('values')]
    public function testTheLinksOfAValue(string $field, mixed $value, array $expected): void
    {
        $this->assertSame($expected, new LinkExtractor()->extract($field, $value));
    }
}
