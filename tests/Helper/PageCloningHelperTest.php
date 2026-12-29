<?php

namespace Hgabka\NodeBundle\Tests\Helper;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Hgabka\NodeBundle\Entity\DuplicateSubPageInterface;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Event\Events;
use Hgabka\NodeBundle\Event\PostNodeDuplicateEvent;
use Hgabka\NodeBundle\Event\PreNodeDuplicateEvent;
use Hgabka\NodeBundle\Helper\PageCloningHelper;
use Hgabka\NodeBundle\Repository\NodeRepository;
use Hgabka\NodeBundle\Tests\Fixtures\ContentPage;
use Hgabka\UtilsBundle\Helper\CloneHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\AclHelper;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;

use function in_array;

/**
 * @coversNothing
 */
class PageCloningHelperTest extends TestCase
{
    /** @var array<int, HasNodeInterface> */
    private array $pages = [];

    /** @var array<int, Node> */
    private array $nodes = [];

    private int $nextId = 100;

    private EventDispatcher $dispatcher;

    /** @var list<string> */
    private array $events = [];

    public function testTheWholeSubtreeIsCopiedAndTheCopiesKeepTheTreeShape(): void
    {
        $root = $this->node(1, null, $this->page(1, 'Root'));
        $original = $this->node(2, $root, $this->page(2, 'Original'));
        $this->node(3, $original, $this->page(3, 'Child'));
        $this->node(4, $this->nodes[3], $this->page(4, 'Grandchild'));

        $newNode = $this->helper()->duplicateWithChildren(2, 'hu', $this->createStub(UserInterface::class), 'The copy');

        $this->assertNotSame($original, $newNode);
        $this->assertSame('The copy', $this->pages[$newNode->getNodeTranslation('hu', true)->getPublicNodeVersion()->getRefId()]->getTitle());
        $this->assertSame(
            ['pre:2', 'post:2>101', 'pre:3', 'post:3>103', 'pre:4', 'post:4>105'],
            $this->events,
        );
    }

    public function testPagesThatOptOutAreSkippedTogetherWithTheirSubtree(): void
    {
        $root = $this->node(1, null, $this->page(1, 'Root'));
        $original = $this->node(2, $root, $this->page(2, 'Original'));
        $this->node(3, $original, $this->page(3, 'Skipped', true));
        $this->node(4, $this->nodes[3], $this->page(4, 'Under the skipped one'));
        $this->node(5, $original, $this->page(5, 'Kept'));

        $this->helper()->duplicateWithChildren(2, 'hu', $this->createStub(UserInterface::class));

        $this->assertNotContains('pre:3', $this->events);
        $this->assertNotContains('pre:4', $this->events);
        $this->assertContains('pre:5', $this->events);
    }

    public function testChildrenWithoutAPublicVersionInTheLanguageAreSkipped(): void
    {
        $root = $this->node(1, null, $this->page(1, 'Root'));
        $original = $this->node(2, $root, $this->page(2, 'Original'));
        $this->node(3, $original, null);

        $this->helper()->duplicateWithChildren(2, 'hu', $this->createStub(UserInterface::class));

        $this->assertSame(['pre:2', 'post:2>101'], $this->events);
    }

    public function testTheAclOfEveryCopiedNodeIsUpdatedFromTheOriginal(): void
    {
        $root = $this->node(1, null, $this->page(1, 'Root'));
        $original = $this->node(2, $root, $this->page(2, 'Original'));
        $child = $this->node(3, $original, $this->page(3, 'Child'));

        $acl = $this->createMock(AclHelper::class);
        $acl->expects($this->exactly(2))->method('updateAcl')->with(
            $this->callback(static fn (Node $n) => in_array($n, [$original, $child], true)),
            $this->isInstanceOf(Node::class),
        );

        $this->helper(true, $acl)->duplicateWithChildren(2, 'hu', $this->createStub(UserInterface::class));
    }

    public function testWithoutEditPermissionNothingIsCopied(): void
    {
        $root = $this->node(1, null, $this->page(1, 'Root'));
        $this->node(2, $root, $this->page(2, 'Original'));

        $helper = $this->helper(false);

        try {
            $helper->duplicateWithChildren(2, 'hu', $this->createStub(UserInterface::class));
            $this->fail('Access should be denied');
        } catch (AccessDeniedException) {
            $this->assertSame([], $this->events);
        }
    }

    public function testAnUnknownNodeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->helper()->duplicateWithChildren(999, 'hu', $this->createStub(UserInterface::class));
    }

    private function page(int $id, string $title, bool $skipClone = false): ContentPage
    {
        $page = $skipClone ? new class extends ContentPage implements DuplicateSubPageInterface {
            public function skipClone(): bool
            {
                return true;
            }
        } : new ContentPage();
        $page->setId($id)->setTitle($title);
        $this->pages[$id] = $page;

        return $page;
    }

    private function node(int $id, ?Node $parent, ?HasNodeInterface $page): Node
    {
        $node = new Node()->setId($id)->setParent($parent);
        $node->setChildren(new ArrayCollection());
        // getChildren() returns a filtered copy, so the collection has to be replaced
        $parent?->setChildren(new ArrayCollection([...$parent->getChildren()->toArray(), $node]));

        if (null !== $page) {
            $translation = new NodeTranslation()->setLang('hu')->setOnline(true)->setTitle($page->getTitle())->setSlug('n-' . $id);
            $version = new NodeVersion()->setType('public')->setRef($page);
            $translation->addNodeVersion($version);
            $translation->setPublicNodeVersion($version);
            $node->addNodeTranslation($translation);
        }

        $this->nodes[$id] = $node;

        return $node;
    }

    private function helper(bool $granted = true, ?AclHelper $acl = null): PageCloningHelper
    {
        $nodeRepository = $this->createStub(NodeRepository::class);
        $nodeRepository->method('find')->willReturnCallback(fn ($id) => $this->nodes[$id] ?? null);
        $nodeRepository->method('createNodeFor')->willReturnCallback(function (HasNodeInterface $page) {
            $node = $this->node($this->nextId++, null, $page);

            return $node;
        });

        $pageRepository = $this->createStub(EntityRepository::class);
        $pageRepository->method('find')->willReturnCallback(fn ($id) => $this->pages[$id] ?? null);

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(static fn (string $class) => Node::class === $class ? $nodeRepository : $pageRepository);

        $cloneHelper = $this->createStub(CloneHelper::class);
        $cloneHelper->method('deepCloneAndSave')->willReturnCallback(function (HasNodeInterface $original) {
            $copy = $this->page($this->nextId++, $original->getTitle());

            return $copy;
        });

        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($granted);

        $this->dispatcher = new EventDispatcher();
        $this->dispatcher->addListener(Events::PRE_DUPLICATE_WITH_CHILDREN, function (PreNodeDuplicateEvent $e) {
            $this->events[] = 'pre:' . $e->getNode()->getId();
        });
        $this->dispatcher->addListener(Events::POST_DUPLICATE_WITH_CHILDREN, function (PostNodeDuplicateEvent $e) {
            $this->events[] = 'post:' . $e->getNode()->getId() . '>' . $e->getNewNode()->getId();
        });

        return new PageCloningHelper($em, $cloneHelper, $acl ?? $this->createStub(AclHelper::class), $checker, $this->dispatcher);
    }
}
