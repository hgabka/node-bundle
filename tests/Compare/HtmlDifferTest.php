<?php

namespace Hgabka\NodeBundle\Tests\Compare;

use Hgabka\NodeBundle\Compare\DiffResult;
use Hgabka\NodeBundle\Compare\HtmlDiffer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class HtmlDifferTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function differences(): iterable
    {
        yield 'a changed word' => [
            '<p class="lead">A piros alma finom.</p>',
            '<p class="lead">A zöld alma finom.</p>',
            '<p class="lead">A <del class="hg-diff-del">piros</del> <ins class="hg-diff-add">zöld</ins> alma finom.</p>',
        ];
        yield 'words next to each other stay together' => [
            '<p>egy kettő három négy</p>',
            '<p>egy öt hat négy</p>',
            '<p>egy <del class="hg-diff-del">kettő három</del> <ins class="hg-diff-add">öt hat</ins> négy</p>',
        ];
        yield 'a word added before a comma' => [
            '<p>A felek rögzítik, hogy igen.</p>',
            '<p>A felek rögzítik még, hogy igen.</p>',
            '<p>A felek rögzítik <ins class="hg-diff-add">még</ins>, hogy igen.</p>',
        ];
        yield 'punctuation' => [
            '<p>Jó napot.</p>',
            '<p>Jó napot!</p>',
            '<p>Jó napot<del class="hg-diff-del">.</del><ins class="hg-diff-add">!</ins></p>',
        ];
        yield 'a new paragraph' => [
            '<p>first</p>',
            '<p>first</p><p>second</p>',
            '<p>first</p><p class="hg-diff-add">second</p>',
        ];
        yield 'a removed paragraph' => [
            '<p>first</p><h2 class="x">gone</h2><p>last</p>',
            '<p>first</p><p>last</p>',
            '<p>first</p><h2 class="x hg-diff-del">gone</h2><p>last</p>',
        ];
        yield 'formatting' => [
            '<p>one two three</p>',
            '<p>one <strong>two</strong> three</p>',
            '<p>one <del class="hg-diff-del">two</del> <ins class="hg-diff-add"><strong>two</strong></ins> three</p>',
        ];
        yield 'the address of a link' => [
            '<p><a href="/a" class="btn">more</a></p>',
            '<p><a href="/b" class="btn">more</a></p>',
            '<p><del class="hg-diff-del"><a href="/a" class="btn">more</a></del><ins class="hg-diff-add"><a href="/b" class="btn">more</a></ins></p>',
        ];
        yield 'another image' => [
            '<div><img src="/a.jpg"></div>',
            '<div><img src="/b.jpg"></div>',
            '<div><del class="hg-diff-del"><img src="/a.jpg"></del><ins class="hg-diff-add"><img src="/b.jpg"></ins></div>',
        ];
        yield 'a list item' => [
            '<ul><li>one</li><li>two</li></ul>',
            '<ul><li>one</li><li>new</li><li>two</li></ul>',
            '<ul><li>one</li><li class="hg-diff-add">new</li><li>two</li></ul>',
        ];
        yield 'a table cell' => [
            '<table><tbody><tr><td>Ár</td><td>100 Ft</td></tr></tbody></table>',
            '<table><tbody><tr><td>Ár</td><td>200 Ft</td></tr></tbody></table>',
            '<table><tbody><tr><td>Ár</td><td><del class="hg-diff-del">100</del><ins class="hg-diff-add">200</ins> Ft</td></tr></tbody></table>',
        ];
        yield 'a filled section' => [
            '<div class="timeline"><h2>Career</h2></div>',
            '<div class="timeline"><h2>Career</h2><p>one two three four five six seven eight</p></div>',
            '<div class="timeline"><h2>Career</h2><p class="hg-diff-add">one two three four five six seven eight</p></div>',
        ];
        yield 'a text which got a paragraph' => [
            '<div>one two three four five six</div>',
            '<div><p>one two three four five seven</p></div>',
            '<div><p>one two three four five <del class="hg-diff-del">six</del> <ins class="hg-diff-add">seven</ins></p></div>',
        ];
        yield 'the look of a block' => [
            '<div class="left"><p>same text</p></div>',
            '<div class="right"><p>same text</p></div>',
            '<div class="right hg-diff-changed"><p>same text</p></div>',
        ];
    }

    #[DataProvider('differences')]
    public function testTheDifferencesAreMarked(string $old, string $new, string $expected): void
    {
        $result = $this->compare($old, $new);

        $this->assertSame($expected, $this->content($result));
        $this->assertTrue($result->hasChanges());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function sameLooking(): iterable
    {
        yield 'white space' => ['<p>a  b</p>', "<p>a\n b</p>\n"];
        yield 'ids of the copied pageparts' => [
            '<div id="pp-12" data-target="#c-12"><a href="#c-12" aria-controls="c-12">open</a></div>',
            '<div id="pp-57" data-target="#c-57"><a href="#c-57" aria-controls="c-57">open</a></div>',
        ];
        yield 'preview version in a link' => ['<a href="/p?version=3">x</a>', '<a href="/p?version=8">x</a>'];
        yield 'scripts and tokens' => [
            '<p>a</p><script>var t = 1;</script><form><input type="hidden" name="_token" value="abc"></form>',
            '<p>a</p><script>var t = 2;</script><form><input type="hidden" name="_token" value="def"></form>',
        ];
        yield 'a paragraph around the same text' => ['<div>one two three</div>', '<div><p>one two three</p></div>'];
        yield 'a paragraph removed from around the text' => ['<div><p>one two three</p></div>', '<div>one two three</div>'];
        yield 'order of classes and attributes' => ['<p class="a b" title="t">x</p>', '<p title="t" class="a  b">x</p>'];
    }

    #[DataProvider('sameLooking')]
    public function testWhatLooksTheSameIsNotMarked(string $old, string $new): void
    {
        $result = $this->compare($old, $new);

        $this->assertSame(0, $result->changes, $this->content($result));
    }

    public function testOnlyTheContentIsComparedAndTheScriptsAreRemoved(): void
    {
        $result = new HtmlDiffer()->compare(
            '<html><head></head><body><header>old menu</header><main><p>a</p></main></body></html>',
            '<html><head><script src="/a.js"></script></head><body><header>new menu</header><main><p>a</p></main><script>x()</script></body></html>',
        );

        $this->assertSame(0, $result->changes);
        $this->assertStringNotContainsString('<script', $result->html);
        $this->assertStringContainsString('new menu', $result->html);
        $this->assertStringContainsString('ins.hg-diff-add', $result->html);
        $this->assertStringContainsString('<meta name="hg-diff-changes" content="0">', $result->html);
        $this->assertStringContainsString('<head><base target="_blank">', $result->html);
    }

    public function testTheBodyIsComparedWithoutAMatchingElement(): void
    {
        $result = new HtmlDiffer()->compare('<p>a</p>', '<p>b</p>', '#content');

        $this->assertTrue($result->hasChanges());
    }

    public function testALongPageIsComparedQuickly(): void
    {
        $paragraphs = static fn (string $changed): string => implode('', array_map(
            static fn (int $i): string => '<div class="part"><p>' . str_repeat('lorem ipsum dolor sit amet ', 40) . $i . (150 === $i ? $changed : '') . '</p></div>',
            range(1, 300),
        ));

        $start = hrtime(true);
        $result = $this->compare($paragraphs(''), $paragraphs(' new'));

        $this->assertSame(1, $result->changes);
        $this->assertLessThan(3.0, (hrtime(true) - $start) / 1e9);
    }

    public function testALongTextIsCompared(): void
    {
        $text = str_repeat('word ', 1400);
        $result = $this->compare('<p>a ' . $text . 'b</p>', '<p>c ' . $text . 'd</p>');

        $this->assertStringContainsString('<ins class="hg-diff-add">c</ins>', $result->html);
        $this->assertStringContainsString('<del class="hg-diff-del">a</del>', $result->html);
    }

    public function testATooLongTextIsShownAsReplaced(): void
    {
        $text = str_repeat('word ', 2000);
        $result = $this->compare('<p>a ' . $text . 'b</p>', '<p>c ' . $text . 'd</p>');

        $this->assertSame(2, $result->changes);
        $this->assertStringContainsString('<del class="hg-diff-del">a word', $result->html);
        $this->assertStringContainsString('<ins class="hg-diff-add">c word', $result->html);
    }

    private function compare(string $old, string $new): DiffResult
    {
        $page = static fn (string $content): string => '<!DOCTYPE html><html><head><title>t</title></head><body><header>menu</header><main>' . $content . '</main></body></html>';

        return new HtmlDiffer()->compare($page($old), $page($new));
    }

    private function content(DiffResult $result): string
    {
        preg_match('~<main>(.*)</main>~s', $result->html, $matches);

        return $matches[1];
    }
}
