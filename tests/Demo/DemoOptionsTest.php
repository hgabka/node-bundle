<?php

namespace Hgabka\NodeBundle\Tests\Demo;

use Hgabka\NodeBundle\Demo\DemoException;
use Hgabka\NodeBundle\Demo\DemoOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class DemoOptionsTest extends TestCase
{
    public function testPagesAreParsedWithTheirCounts(): void
    {
        $this->assertSame(
            [['class' => 'App\Entity\Pages\ContentPage', 'count' => 10], ['class' => 'App\Entity\Pages\NewsPage', 'count' => 1], ['class' => 'App\Entity\Pages\Home', 'count' => 25]],
            DemoOptions::parsePages('\App\Entity\Pages\ContentPage:10, App\Entity\Pages\NewsPage ,App\Entity\Pages\Home:25')
        );
        $this->assertSame([], DemoOptions::parsePages(' , '));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badCounts(): iterable
    {
        yield 'zero' => ['App\Page:0'];
        yield 'text' => ['App\Page:many'];
        yield 'too many' => ['App\Page:1000'];
        yield 'negative' => ['App\Page:-1'];
    }

    #[DataProvider('badCounts')]
    public function testABadCountIsAnError(string $definition): void
    {
        $this->expectException(DemoException::class);
        $this->expectExceptionMessage('is not a number of pages');

        DemoOptions::parsePages($definition);
    }

    public function testThePrefixOfARunAndOfEveryRun(): void
    {
        $options = new DemoOptions([['class' => 'App\Page', 'count' => 1]], ['hu'], 'chk1');

        $this->assertSame('demo-chk1-', $options->prefix());
        $this->assertSame('demo-', DemoOptions::prefixOf(null));
        $this->assertSame('demo-261221-ab12-', DemoOptions::prefixOf('261221-ab12'));
    }

    /**
     * @return iterable<string, array{callable(): DemoOptions, string}>
     */
    public static function invalid(): iterable
    {
        $pages = [['class' => 'App\Page', 'count' => 1]];

        yield 'no pages' => [static fn (): DemoOptions => new DemoOptions([], ['hu'], 'run'), 'There is no page to make'];
        yield 'a backwards range' => [static fn (): DemoOptions => new DemoOptions($pages, ['hu'], 'run', minParts: 3, maxParts: 1), 'range'];
        yield 'a negative range' => [static fn (): DemoOptions => new DemoOptions($pages, ['hu'], 'run', minParts: -1, maxParts: 1), 'range'];
        yield 'a run with a wildcard' => [static fn (): DemoOptions => new DemoOptions($pages, ['hu'], 'a%'), 'cannot be the name of a run'];
        yield 'an upper case run' => [static fn (): DemoOptions => new DemoOptions($pages, ['hu'], 'Run1'), 'cannot be the name of a run'];
        yield 'a run too short' => [static fn (): DemoOptions => new DemoOptions($pages, ['hu'], 'a'), 'cannot be the name of a run'];
    }

    /**
     * @param callable(): DemoOptions $make
     */
    #[DataProvider('invalid')]
    public function testInvalidOptions(callable $make, string $message): void
    {
        $this->expectException(DemoException::class);
        $this->expectExceptionMessage($message);

        $make();
    }
}
