<?php

namespace Hgabka\NodeBundle\Tests\Demo;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Hgabka\NodeBundle\Demo\DemoException;
use Hgabka\NodeBundle\Demo\DemoGenerator;
use Hgabka\NodeBundle\Demo\DemoOptions;
use Hgabka\NodeBundle\Entity\AbstractPage;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Helper\Services\PageCreatorService;
use Hgabka\NodeBundle\Tests\Demo\Fixtures\DemoPage;
use Hgabka\NodeBundle\Tests\Demo\Fixtures\DemoParentPage;
use Hgabka\PagePartBundle\Helper\Services\PagePartCreatorService;
use Hgabka\PagePartBundle\PagePartConfigurationReader\PagePartConfigurationReaderInterface;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * The plan of a demo run: what the options are checked against and the names of the pages. (Nothing is written.)
 *
 * @coversNothing
 */
class DemoGeneratorPlanTest extends TestCase
{
    public function testThePagesGetTheirNamesAndTitlesInEveryLocale(): void
    {
        $plan = $this->generator([$this->home()])->plan($this->options([['class' => DemoPage::class, 'count' => 2], ['class' => DemoPage::class, 'count' => 1]], 'chk1'));

        $this->assertSame(['demo-chk1-1', 'demo-chk1-2', 'demo-chk1-3'], array_map(static fn ($page): string => $page->internalName, $plan->pages));
        foreach ($plan->pages as $page) {
            $this->assertSame(DemoPage::class, $page->class);
            $this->assertSame(['hu', 'en'], array_keys($page->titles));
            $this->assertNotSame($page->titles['hu'], $page->titles['en']);
        }
        $this->assertSame('homepage', $plan->parent->getInternalName(), 'the homepage is the default parent');
    }

    public function testTheSameSeedMakesTheSamePlan(): void
    {
        $titles = fn (?int $seed): array => array_map(static fn ($page): array => $page->titles, $this->generator([$this->home()])->plan($this->options(seed: $seed))->pages);

        $this->assertSame($titles(42), $titles(42));
        $this->assertNotSame($titles(42), $titles(43));
    }

    public function testTheParentIsFoundByIdOrByInternalName(): void
    {
        $other = new Node()->setId(7)->setInternalName('projects');
        $generator = $this->generator([$this->home(), $other]);

        $this->assertSame($other, $generator->plan($this->options(parent: 7))->parent);
        $this->assertSame($other, $generator->plan($this->options(parent: 'projects'))->parent);
        $this->assertSame($other, $generator->plan($this->options(parent: '7'))->parent, 'a number given as text is an id');
    }

    public function testAMissingOrDeletedParentIsAnError(): void
    {
        $deleted = new Node()->setId(9)->setInternalName('old')->setDeleted(true);
        $generator = $this->generator([$this->home(), $deleted]);

        foreach (['nowhere', 'old', 99] as $parent) {
            try {
                $generator->plan($this->options(parent: $parent));
                $this->fail('An error was expected for the parent ' . $parent);
            } catch (DemoException $e) {
                $this->assertStringContainsString('There is no page', $e->getMessage());
            }
        }
        $this->expectException(DemoException::class);
        $this->generator([])->plan($this->options());
    }

    public function testALanguageThatIsNotEnabledIsAnError(): void
    {
        $this->expectException(DemoException::class);
        $this->expectExceptionMessage('The language "de" is not enabled (enabled: hu, en)');

        $this->generator([$this->home()])->plan(new DemoOptions([['class' => DemoPage::class, 'count' => 1]], ['hu', 'de'], 'run'));
    }

    public function testNoLanguageIsAnError(): void
    {
        $this->expectException(DemoException::class);
        $this->expectExceptionMessage('no language');

        $this->generator([$this->home()])->plan(new DemoOptions([['class' => DemoPage::class, 'count' => 1]], [], 'run'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badClasses(): iterable
    {
        yield 'a class that does not exist' => ['App\Nope', 'is not a page type'];
        yield 'a class that is not a page' => [stdClass::class, 'is not a page type'];
        yield 'an abstract page' => [AbstractPage::class, 'is abstract'];
    }

    #[DataProvider('badClasses')]
    public function testOnlyInstantiablePageTypesAreAccepted(string $class, string $message): void
    {
        $this->expectException(DemoException::class);
        $this->expectExceptionMessage($message);

        $this->generator([$this->home()])->plan($this->options([['class' => $class, 'count' => 1]]));
    }

    public function testTheParentHasToAllowThePageType(): void
    {
        // a page that allows nothing under it
        $generator = $this->generator([$this->nodeOf(new DemoPage())], new DemoPage());

        $this->expectException(DemoException::class);
        $this->expectExceptionMessage('"' . DemoPage::class . '" cannot be under the page "parent" (it allows: nothing)');

        $generator->plan($this->options(ignore: false, parent: 'parent'));
    }

    public function testAnAllowedTypeIsPlanned(): void
    {
        $generator = $this->generator([$this->nodeOf(new DemoParentPage())], new DemoParentPage());

        $plan = $generator->plan($this->options(ignore: false, parent: 'parent'));

        $this->assertCount(3, $plan->pages);
    }

    public function testTheCheckOfTheChildTypesCanBeSwitchedOff(): void
    {
        $generator = $this->generator([$this->nodeOf(new DemoPage())], new DemoPage());

        $this->assertCount(3, $generator->plan($this->options(ignore: true, parent: 'parent'))->pages);
    }

    /**
     * @param list<Node> $nodes the nodes the repository knows, with their ids and internal names
     */
    private function generator(array $nodes, ?object $parentPage = null): DemoGenerator
    {
        $nodeRepository = $this->createStub(EntityRepository::class);
        $nodeRepository->method('find')->willReturnCallback(static fn (int $id): ?Node => array_values(array_filter($nodes, static fn (Node $node): bool => $node->getId() === $id))[0] ?? null);
        $nodeRepository->method('findOneBy')->willReturnCallback(static fn (array $criteria): ?Node => array_values(array_filter($nodes, static fn (Node $node): bool => $node->getInternalName() === $criteria['internalName']))[0] ?? null);

        $pageRepository = $this->createStub(EntityRepository::class);
        $pageRepository->method('find')->willReturn($parentPage);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn (string $class): EntityRepository => Node::class === $class ? $nodeRepository : $pageRepository);

        $utils = $this->createStub(HgabkaUtils::class);
        $utils->method('getAvailableLocales')->willReturn(['hu', 'en']);

        return new DemoGenerator($em, $this->createStub(PageCreatorService::class), $this->createStub(PagePartCreatorService::class), $this->createStub(PagePartConfigurationReaderInterface::class), $utils);
    }

    private function home(): Node
    {
        return new Node()->setId(1)->setInternalName('homepage');
    }

    /**
     * A node whose page is the given one, as the ones of the tree are.
     */
    private function nodeOf(object $page, int $id = 2, string $internalName = 'parent'): Node
    {
        $node = new Node()->setId($id)->setInternalName($internalName);
        $version = $this->createStub(NodeVersion::class);
        $version->method('getRefEntityName')->willReturn($page::class);
        $version->method('getRefId')->willReturn(5);
        $translation = new NodeTranslation()->setLang('hu')->setPublicNodeVersion($version);
        $node->addNodeTranslation($translation);

        return $node;
    }

    /**
     * @param null|list<array{class: string, count: int}> $pages
     */
    private function options(?array $pages = null, string $run = 'run', ?int $seed = 42, bool $ignore = true, int|string|null $parent = null): DemoOptions
    {
        return new DemoOptions($pages ?? [['class' => DemoPage::class, 'count' => 3]], ['hu', 'en'], $run, $parent, seed: $seed, ignoreChildTypes: $ignore);
    }
}
