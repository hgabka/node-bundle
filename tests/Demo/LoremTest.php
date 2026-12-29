<?php

namespace Hgabka\NodeBundle\Tests\Demo;

use Hgabka\NodeBundle\Demo\Lorem;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class LoremTest extends TestCase
{
    public function testTheSameSeedGivesTheSameContent(): void
    {
        $make = static function (int $seed): array {
            $lorem = new Lorem($seed);

            return [$lorem->title('hu'), $lorem->paragraph('en'), $lorem->int(1, 1000), $lorem->bool(), $lorem->html('hu')];
        };

        $this->assertSame($make(42), $make(42));
        $this->assertNotSame($make(42), $make(43));
    }

    public function testTheTextsAreShapedAsAskedFor(): void
    {
        $lorem = new Lorem(1);

        $title = $lorem->title('en', 2, 4);
        $this->assertMatchesRegularExpression('/^[A-Z][a-z]+( [a-z]+){1,3}$/', $title);
        $this->assertMatchesRegularExpression('/^[A-Z].*\.$/', $lorem->sentence());
        $this->assertMatchesRegularExpression('#^(<p>.+?</p>){3}$#', $lorem->html('en', 3));
        $this->assertSame(5, str_word_count($lorem->words(5)));
    }

    public function testTheWordsFollowTheLocaleAndFallBackToEnglish(): void
    {
        $this->assertMatchesRegularExpression('/[áéíóöőúüű]|^[a-z ]+$/u', new Lorem(3)->words(30, 'hu'));
        $this->assertSame(new Lorem(5)->words(6, 'en'), new Lorem(5)->words(6, 'de'), 'no german words: english');
    }

    public function testNumbersStayInTheirRange(): void
    {
        $lorem = new Lorem(7);
        for ($i = 0; $i < 200; ++$i) {
            $this->assertGreaterThanOrEqual(3, $number = $lorem->int(3, 9));
            $this->assertLessThanOrEqual(9, $number);
        }
        $this->assertTrue($lorem->bool(100));
        $this->assertFalse($lorem->bool(0));
    }

    public function testSlug(): void
    {
        $this->assertSame('elso-kor-orult', Lorem::slug('Első kör, Őrült!'));
        $this->assertSame('a-b', Lorem::slug('  A -- B  '));
        $this->assertSame('demo', Lorem::slug('???'));
    }
}
