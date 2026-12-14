<?php

namespace Hgabka\NodeBundle\Tests\Fixtures;

use Hgabka\NodeBundle\Entity\TreeIconInterface;

class IconPage extends ContentPage implements TreeIconInterface
{
    public function getIcon(): string
    {
        return 'fa fa-envelope';
    }
}
