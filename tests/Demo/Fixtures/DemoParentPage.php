<?php

namespace Hgabka\NodeBundle\Tests\Demo\Fixtures;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\NodeBundle\Entity\AbstractPage;

/**
 * A page that allows a DemoPage under it.
 */
#[ORM\Entity]
class DemoParentPage extends AbstractPage
{
    public function getDefaultAdminType(): string
    {
        return 'x';
    }

    public function getPossibleChildTypes(): array
    {
        return [['name' => 'Demo', 'class' => '\\' . DemoPage::class]];
    }
}
