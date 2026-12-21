<?php

namespace Hgabka\NodeBundle\Tests\Demo\Fixtures;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\NodeBundle\Entity\AbstractPage;

/**
 * A page like the ones of a project: the title fields are the base class's, the summary is its own.
 */
#[ORM\Entity]
class DemoPage extends AbstractPage
{
    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $summary = null;

    public function getDefaultAdminType(): string
    {
        return 'x';
    }

    public function getPossibleChildTypes(): array
    {
        return [];
    }
}
