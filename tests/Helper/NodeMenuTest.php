<?php

namespace Hgabka\NodeBundle\Tests\Helper;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Helper\NodeMenu;
use Hgabka\NodeBundle\Helper\NodeMenuItem;
use Hgabka\NodeBundle\Repository\NodeRepository;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Hgabka\UtilsBundle\Helper\Security\Acl\AclHelper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

class NodeMenuTest extends TestCase
{
    private function node(int $id, ?Node $parent, ?string $lang = 'hu'): Node
    {
        $node = (new Node())->setId($id)->setParent($parent);
        if (null !== $lang) {
            $node->addNodeTranslation((new NodeTranslation())->setLang($lang)->setOnline(true)->setTitle('Node ' . $id)->setSlug('node-' . $id));
        }

        return $node;
    }

    /**
     * @param list<Node> $nodes
     */
    private function menu(array $nodes): NodeMenu
    {
        $repository = $this->createStub(NodeRepository::class);
        $repository->method('getChildNodes')->willReturn($nodes);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        $menu = new NodeMenu($em, $this->createStub(TokenStorageInterface::class), $this->createStub(AclHelper::class), $this->createStub(HgabkaUtils::class));
        $menu->setLocale('hu');

        return $menu;
    }

    public function testTheParentIsAMenuItemOfTheParentNode(): void
    {
        $root = $this->node(1, null);
        $child = $this->node(2, $root);
        $menu = $this->menu([$root, $child]);

        $parent = $menu->getParent($child);

        $this->assertInstanceOf(NodeMenuItem::class, $parent);
        $this->assertSame($root, $parent->getNode());
    }

    public function testATopNodeHasNoParent(): void
    {
        $root = $this->node(1, null);

        $this->assertNull($this->menu([$root])->getParent($root));
    }

    public function testAParentWithoutTranslationInTheLocaleIsNull(): void
    {
        $root = $this->node(1, null, 'en');
        $child = $this->node(2, $root);

        $this->assertNull($this->menu([$root, $child])->getParent($child));
    }

    public function testAParentOutsideTheLoadedNodesIsNull(): void
    {
        $outside = $this->node(9, null);
        $child = $this->node(2, $outside);

        $this->assertNull($this->menu([$child])->getParent($child));
    }

    public function testTheSiblingsAreTheOtherChildrenOfTheParent(): void
    {
        $root = $this->node(1, null);
        $a = $this->node(2, $root);
        $b = $this->node(3, $root);
        $c = $this->node(4, $root);
        $menu = $this->menu([$root, $a, $b, $c]);

        $siblings = $menu->getSiblings($b);

        $this->assertSame([$a, $c], array_map(static fn (NodeMenuItem $item): Node => $item->getNode(), $siblings));
        $this->assertSame([], $menu->getSiblings($root), 'a top node has no siblings (and no parent to ask)');
    }

    public function testThePreviousAndTheNextSibling(): void
    {
        $root = $this->node(1, null);
        $a = $this->node(2, $root);
        $b = $this->node(3, $root);
        $c = $this->node(4, $root);
        $menu = $this->menu([$root, $a, $b, $c]);

        $this->assertSame($a, $menu->getPreviousSibling($b)->getNode());
        $this->assertSame($c, $menu->getNextSibling($b)->getNode());
        $this->assertFalse($menu->getPreviousSibling($a));
        $this->assertFalse($menu->getNextSibling($c));
        $this->assertFalse($menu->getNextSibling($root));
    }

    public function testEntityNamespaceAliasesAreRefusedWithAClearMessage(): void
    {
        $root = $this->node(1, null);
        $item = new NodeMenuItem($root, $root->getNodeTranslation('hu', true), null, $this->menu([$root]));

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('full class name');

        $item->getChildOfClass('App:Page');
    }

    public function testChildrenOfAFullClassNameAreFound(): void
    {
        $root = $this->node(1, null);
        $item = new NodeMenuItem($root, $root->getNodeTranslation('hu', true), null, $this->menu([$root]));

        $this->assertSame([], $item->getChildrenOfClass(\stdClass::class));
    }
}
