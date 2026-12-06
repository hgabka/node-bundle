<?php

namespace Hgabka\NodeBundle\Tests\Fixtures;

use Hgabka\PagePartBundle\Helper\HasPagePartsInterface;

class PagePartsPage extends ContentPage implements HasPagePartsInterface
{
    public function getPagePartAdminConfigurations(): array
    {
        return ['main'];
    }
}
