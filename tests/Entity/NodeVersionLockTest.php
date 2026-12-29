<?php

namespace Hgabka\NodeBundle\Tests\Entity;

use Hgabka\NodeBundle\Entity\NodeVersionLock;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class NodeVersionLockTest extends TestCase
{
    public function testTheSettersAreFluent(): void
    {
        $lock = new NodeVersionLock();

        // setPublicVersion() had a ": self" return type and no return statement
        $this->assertSame($lock, $lock->setPublicVersion(true));
        $this->assertTrue($lock->isPublicVersion());
        $this->assertSame($lock, $lock->setOwner('jane'));
        $this->assertSame('jane', $lock->getOwner());
    }
}
