<?php

namespace Hgabka\NodeBundle\Tests\Helper;

use Hgabka\NodeBundle\Helper\Menu\SimpleTreeView;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class SimpleTreeViewTest extends TestCase
{
    public function testItemsWithoutAParentAreTheRootItems(): void
    {
        $tree = new SimpleTreeView();
        $tree->addItem(null, ['id' => 1]);
        $tree->addItem(0, ['id' => 2]);

        $this->assertSame([['id' => 1], ['id' => 2]], $tree->getRootItems());
        $this->assertSame([['id' => 1], ['id' => 2]], $tree->getChildren(0));
    }

    public function testItemsAreGroupedUnderTheirParent(): void
    {
        $tree = new SimpleTreeView();
        $tree->addItem(null, ['id' => 1]);
        $tree->addItem(1, ['id' => 2]);
        $tree->addItem(1, ['id' => 3]);
        $tree->addItem(2, ['id' => 4]);

        $this->assertSame([['id' => 2], ['id' => 3]], $tree->getChildren(1));
        $this->assertSame([['id' => 4]], $tree->getChildren(2));
        $this->assertSame([], $tree->getChildren(99));
        $this->assertSame([['id' => 1]], $tree->getRootItems());
    }
}
