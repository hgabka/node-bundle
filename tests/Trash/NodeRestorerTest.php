<?php

namespace Hgabka\NodeBundle\Tests\Trash;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\QueuedNodeTranslationAction;
use Hgabka\NodeBundle\Helper\PagesConfiguration;
use Hgabka\NodeBundle\Repository\NodeTranslationRepository;
use Hgabka\NodeBundle\Trash\NodeRemover;
use Hgabka\NodeBundle\Trash\NodeRestorer;
use Hgabka\NodeBundle\Trash\NodeTrash;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * @coversNothing
 */
class NodeRestorerTest extends TestCase
{
    /** @var list<Node> */
    private array $nodes = [];

    /** @var list<QueuedNodeTranslationAction> */
    private array $queued = [];

    /** @var list<object> */
    private array $removed = [];

    /** @var array<string, NodeTranslation> the addresses taken by other pages */
    private array $taken = [];

    public function testWhatWasDeletedWithItComesBackWithItButNotWhatWasDeletedEarlier(): void
    {
        $together = new DateTimeImmutable('2027-01-01 10:00');
        $page = $this->node($this->node(null), 'page', $together);
        $child = $this->node($page, 'child', $together);
        $earlier = $this->node($page, 'earlier', new DateTimeImmutable('2026-12-01 10:00'));

        $result = $this->restorer()->restore($page);

        self::assertSame([$page, $child], $result['nodes']);
        self::assertFalse($child->isDeleted());
        self::assertNull($child->getDeletedAt());
        self::assertTrue($earlier->isDeleted());
    }

    public function testTheDeletedPagesAboveComeBackWithoutTheirOtherContent(): void
    {
        $time = new DateTimeImmutable('2027-01-01 10:00');
        $top = $this->node($this->node(null), 'top', $time);
        $middle = $this->node($top, 'middle', $time);
        $page = $this->node($middle, 'page', $time);
        $sibling = $this->node($top, 'sibling', $time);

        $result = $this->restorer()->restore($page);

        self::assertSame([$top, $middle, $page], $result['nodes']);
        self::assertTrue($sibling->isDeleted());
    }

    public function testAPageDeletedWithoutATimeBringsItsChildrenOnlyWhenAsked(): void
    {
        $page = $this->node($this->node(null), 'page')->setDeleted(true);
        $child = $this->node($page, 'child')->setDeleted(true);

        self::assertSame([$page], $this->restorer()->restore($page)['nodes']);
        self::assertTrue($child->isDeleted());

        $page->setDeleted(true);
        self::assertSame([$page, $child], $this->restorer()->restore($page, true)['nodes']);
        self::assertFalse($child->isDeleted());
    }

    public function testItComesBackOfflineWithoutItsScheduledPublishing(): void
    {
        $page = $this->node($this->node(null), 'page', new DateTimeImmutable());
        $this->translation($page)->setOnline(true);
        $action = new QueuedNodeTranslationAction();
        $action->setNodeTranslation($this->translation($page))->setAction(QueuedNodeTranslationAction::ACTION_PUBLISH);
        $this->queued[] = $action;

        $this->restorer()->restore($page);

        self::assertFalse($this->translation($page)->isOnline());
        self::assertSame([$action], $this->removed);
    }

    public function testATakenAddressGetsANumberAndTheChildrenFollow(): void
    {
        $time = new DateTimeImmutable();
        $page = $this->node($this->node(null), 'news', $time);
        $child = $this->node($page, 'first', $time);
        $this->taken = ['news' => new NodeTranslation(), 'news-2' => new NodeTranslation()];

        $result = $this->restorer()->restore($page);

        self::assertSame('news-3', $this->translation($page)->getSlug());
        self::assertSame('news-3', $this->translation($page)->getUrl());
        self::assertSame('news-3/first', $this->translation($child)->getUrl());
        self::assertSame([$this->translation($page)], $result['renamed']);
    }

    public function testAFreeAddressStays(): void
    {
        $page = $this->node($this->node(null), 'news', new DateTimeImmutable());

        self::assertSame([], $this->restorer()->restore($page)['renamed']);
        self::assertSame('news', $this->translation($page)->getUrl());
    }

    private function node(?Node $parent, string $slug = '', ?DateTimeImmutable $deletedAt = null): Node
    {
        $node = new Node();
        new ReflectionProperty(Node::class, 'parent')->setValue($node, $parent);
        if (null !== $deletedAt) {
            $node->markDeleted($deletedAt, 'Anna');
        }
        $translation = new NodeTranslation();
        $translation->setNode($node)->setLang('hu')->setSlug($slug);
        $node->setNodeTranslations([$translation]);
        $this->nodes[] = $node;

        return $node;
    }

    private function translation(Node $node): NodeTranslation
    {
        return $node->getNodeTranslation('hu', true);
    }

    private function restorer(): NodeRestorer
    {
        $nodes = $this->createStub(EntityRepository::class);
        $nodes->method('findBy')->willReturnCallback(fn (array $criteria): array => array_values(array_filter(
            $this->nodes,
            static fn (Node $node): bool => $node->getParent() === $criteria['parent'],
        )));
        $translations = $this->createStub(NodeTranslationRepository::class);
        $translations->method('findBy')->willReturnCallback(fn (array $criteria): array => [$this->translation($criteria['node'])]);
        $translations->method('getAllNodeTranslationsForUrl')->willReturnCallback(fn (string $url): array => isset($this->taken[$url]) ? [$this->taken[$url]] : []);
        $actions = $this->createStub(EntityRepository::class);
        $actions->method('findBy')->willReturnCallback(fn (array $criteria): array => array_values(array_filter(
            $this->queued,
            static fn (QueuedNodeTranslationAction $action): bool => $action->getNodeTranslation() === $criteria['nodeTranslation'],
        )));

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn (string $class) => match ($class) {
            NodeTranslation::class => $translations,
            QueuedNodeTranslationAction::class => $actions,
            default => $nodes,
        });
        $em->method('remove')->willReturnCallback(function (object $entity): void {
            $this->removed[] = $entity;
        });

        return new NodeRestorer($em, new NodeTrash($em, $this->createStub(NodeRemover::class)), $this->createStub(PagesConfiguration::class));
    }
}
