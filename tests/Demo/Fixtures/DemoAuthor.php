<?php

namespace Hgabka\NodeBundle\Tests\Demo\Fixtures;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class DemoAuthor
{
    #[ORM\Id]
    #[ORM\Column]
    public ?int $id = null;
}
