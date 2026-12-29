<?php

namespace Hgabka\NodeBundle\Tests\Controller;

use Collator;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Tests\Api\ApiTestHelper;
use Hgabka\NodeBundle\Tests\Fixtures\HomePage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @coversNothing
 */
class ApiChildrenTest extends TestCase
{
    use ApiTestHelper;

    public function testListsTheVisibleOnlineChildrenInTheTreeOrder(): void
    {
        $data = $this->list();

        $this->assertSame([2, 3, 4], array_column($data['items'], 'id'));
        $this->assertSame(3, $data['total']);
        $this->assertSame(20, $data['limit']);
        $this->assertSame(0, $data['offset']);
        $this->assertSame(1, $data['parent']);
        $this->assertSame('content_page', $data['items'][0]['type']);
        $this->assertArrayNotHasKey('page', $data['items'][0]);
    }

    public function testTypeFilter(): void
    {
        $this->assertSame([4], array_column($this->list(['type' => 'home_page'])['items'], 'id'));
        $this->assertSame([2, 3, 4], array_column($this->list(['type' => 'home_page,content_page'])['items'], 'id'));
        $this->assertSame([], $this->list(['type' => 'nothing'])['items']);
    }

    public function testSorting(): void
    {
        $this->assertSame([3, 2, 4], array_column($this->list(['sort' => 'title'])['items'], 'id'));
        $this->assertSame([4, 3, 2], array_column($this->list(['sort' => '-created'])['items'], 'id'));
        $this->assertSame([3, 4, 2], array_column($this->list(['sort' => '-updated'])['items'], 'id'));
        $this->assertSame([4, 3, 2], array_column($this->list(['sort' => '-weight'])['items'], 'id'));
    }

    public function testTitlesAreSortedByTheRulesOfTheLanguage(): void
    {
        if (!class_exists(Collator::class)) {
            $this->markTestSkipped('The intl extension is needed.');
        }

        $parent = $this->apiNode(1, 'Projects');
        $children = [
            $this->apiNode(2, 'Új Bútor', $parent->getNode()),
            $this->apiNode(3, 'Haldepó', $parent->getNode()),
            $this->apiNode(4, 'HR Felhő', $parent->getNode()),
            $this->apiNode(5, 'Ábel', $parent->getNode()),
            $this->apiNode(6, 'Zsolt', $parent->getNode()),
        ];
        $nodes = array_map(static fn ($t) => $t->getNode(), [$parent, ...$children]);

        $response = $this->apiController($nodes, [1 => $children])->children(new Request(['sort' => 'title']), 1, 'hu');

        // the byte order would be: Haldepó, HR Felhő, Zsolt, Ábel, Új Bútor
        $this->assertSame([5, 3, 4, 2, 6], array_column(json_decode($response->getContent(), true)['items'], 'id'));
    }

    public function testPagination(): void
    {
        $data = $this->list(['limit' => '2', 'offset' => '1']);

        $this->assertSame([3, 4], array_column($data['items'], 'id'));
        $this->assertSame(3, $data['total'], 'the total does not depend on the page');
        $this->assertSame(2, $data['limit']);
        $this->assertSame(1, $data['offset']);
        $this->assertSame([], $this->list(['offset' => '10'])['items']);
    }

    public function testExpandPageAddsTheTypeSpecificData(): void
    {
        $data = $this->list(['expand' => 'page', 'limit' => '1']);

        $this->assertSame(['summary' => 'Summary of Beta'], $data['items'][0]['page']);
    }

    public function testTheHiddenPageIsNotListedAndNotCounted(): void
    {
        $this->assertSame([2, 3, 4, 6], array_column($this->list(hidden: [])['items'], 'id'));
        $this->assertSame(3, $this->list()['total']);
    }

    #[DataProvider('invalidQueries')]
    public function testInvalidQueryIsA400(array $query): void
    {
        $this->expectException(BadRequestHttpException::class);

        $this->list($query);
    }

    public static function invalidQueries(): iterable
    {
        yield 'limit zero' => [['limit' => '0']];
        yield 'limit too big' => [['limit' => '101']];
        yield 'limit text' => [['limit' => 'a']];
        yield 'negative offset' => [['offset' => '-1']];
        yield 'unknown sort' => [['sort' => 'secret']];
        yield 'dql in sort' => [['sort' => 'title; DROP']];
        yield 'bad type' => [['type' => 'Home Page']];
        yield 'unknown expand' => [['expand' => 'seo']];
    }

    public function testMissingOfflineHiddenOrDisabledLocaleParentIsA404(): void
    {
        [, $nodes, $children] = $this->tree();

        foreach ([[99, 'hu', []], [1, 'en', []], [1, 'de', []], [1, 'hu', [1]], [5, 'hu', []]] as [$id, $locale, $hidden]) {
            try {
                $this->apiController($nodes, $children, $hidden)->children(new Request(), $id, $locale);
                $this->fail("A 404 was expected for $id/$locale");
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDeletedParentIsA404(): void
    {
        [$parent, $nodes, $children] = $this->tree();
        $parent->setDeleted(true);

        $this->expectException(NotFoundHttpException::class);
        $this->apiController($nodes, $children)->children(new Request(), 1, 'hu');
    }

    public function testResponseIsCacheable(): void
    {
        [, $nodes, $children] = $this->tree();

        $response = $this->apiController($nodes, $children)->children(new Request(), 1, 'hu');

        $this->assertTrue($response->headers->hasCacheControlDirective('public'));
        $this->assertNotNull($response->getEtag());
    }

    /**
     * Parent 1 (online) with the children 2 "Beta" (2026-01-02), 3 "Alfa" (2026-01-03), 4 "Gamma" (home page type),
     * 5 offline, 6 hidden from the anonymous user.
     *
     * @return array{Node, list<Node>, array<int, list<\Hgabka\NodeBundle\Entity\NodeTranslation>>}
     */
    private function tree(): array
    {
        $root = $this->apiNode(1, 'News');
        $parent = $root->getNode();
        $children = [
            $this->apiNode(2, 'Beta', $parent, '2026-01-02'),
            $this->apiNode(3, 'Alfa', $parent, '2026-01-03', '2026-02-01'),
            $this->apiNode(4, 'Gamma', $parent, '2026-01-04', refClass: HomePage::class),
            $this->apiNode(5, 'Draft', $parent, online: false),
            $this->apiNode(6, 'Secret', $parent),
        ];

        $nodes = [$parent];
        foreach ($children as $child) {
            $nodes[] = $child->getNode();
        }

        // getOnlineChildren() already answers only online pages
        return [$parent, $nodes, [1 => array_values(array_filter($children, static fn ($t) => $t->isOnline()))]];
    }

    private function list(array $query = [], array $hidden = [6]): array
    {
        [, $nodes, $children] = $this->tree();

        $response = $this->apiController($nodes, $children, $hidden)->children(new Request($query), 1, 'hu');

        return json_decode($response->getContent(), true);
    }
}
