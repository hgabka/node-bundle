<?php

namespace Hgabka\NodeBundle\Tests\Trash;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Trash\NodeRemover;
use Hgabka\NodeBundle\Trash\NodeTrash;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

/**
 * @coversNothing
 */
class NodeTrashTest extends TestCase
{
    /** @var list<Node> */
    private array $nodes = [];

    public function testWhatWasDeletedTogetherIsOneEntry(): void
    {
        $together = new DateTimeImmutable('2027-01-01 10:00');
        $root = $this->node(null);
        $deleted = $this->node($root, $together);
        $child = $this->node($deleted, $together);
        $earlier = $this->node($deleted, new DateTimeImmutable('2026-12-01 10:00'));
        $trash = $this->trash();

        self::assertSame([$deleted, $earlier], $trash->getEntries());
        self::assertSame([$deleted, $child], $trash->getBranch($deleted));
        self::assertSame([$deleted, $child, $earlier], $trash->getSubtree($deleted));
    }

    public function testThePagesDeletedWithoutATimeStandAlone(): void
    {
        $parent = $this->node(null)->setDeleted(true);
        $child = $this->node($parent)->setDeleted(true);

        self::assertSame([$parent, $child], $this->trash()->getEntries());
    }

    public function testAPageUsedByItsNameIsNotRemovedForGood(): void
    {
        $node = $this->node(null, new DateTimeImmutable());
        $this->node($node, new DateTimeImmutable())->setInternalName('contact');

        $this->expectExceptionObject(new RuntimeException('hg_node.trash.internal_name'));
        $this->trash()->purge($node);
    }

    public function testAPageWithALivingOneUnderItIsNotRemovedForGood(): void
    {
        $node = $this->node(null, new DateTimeImmutable());
        $this->node($node);

        $this->expectExceptionObject(new RuntimeException('hg_node.trash.not_deleted'));
        $this->trash()->purge($node);
    }

    public function testRestoringForgetsWhoDeletedIt(): void
    {
        $node = $this->node(null)->markDeleted(new DateTimeImmutable(), 'Anna');
        self::assertTrue($node->isDeleted());
        self::assertSame('Anna', $node->getDeletedBy());

        $node->setDeleted(false);
        self::assertNull($node->getDeletedAt());
        self::assertNull($node->getDeletedBy());
    }

    private function node(?Node $parent, ?DateTimeImmutable $deletedAt = null): Node
    {
        $node = new Node();
        new ReflectionProperty(Node::class, 'parent')->setValue($node, $parent);
        if (null !== $deletedAt) {
            $node->markDeleted($deletedAt, null);
        }
        $this->nodes[] = $node;

        return $node;
    }

    private function trash(): NodeTrash
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturnCallback(fn (array $criteria): array => array_values(array_filter(
            $this->nodes,
            static fn (Node $node): bool => isset($criteria['parent']) ? $node->getParent() === $criteria['parent'] : $node->isDeleted(),
        )));
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        return new NodeTrash($em, $this->createStub(NodeRemover::class));
    }
}
