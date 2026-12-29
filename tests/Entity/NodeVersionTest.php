<?php

namespace Hgabka\NodeBundle\Tests\Entity;

use DateTimeImmutable;
use Doctrine\Persistence\ObjectManager;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Tests\Fixtures\ContentPage;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Stringable;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * @coversNothing
 */
class NodeVersionTest extends TestCase
{
    public function testTypePredicates(): void
    {
        $version = new NodeVersion();
        $this->assertFalse($version->isDraft());
        $this->assertFalse($version->isPublic());

        $this->assertTrue($version->setType('draft')->isDraft());
        $this->assertTrue($version->setType('public')->isPublic());
        $this->assertFalse($version->isDraft());
    }

    public function testRefPointsAtThePage(): void
    {
        $page = new ContentPage();
        $page->setId(11);

        $version = new NodeVersion()->setRef($page);

        $this->assertSame(11, $version->getRefId());
        $this->assertSame(ContentPage::class, $version->getRefEntityName());
    }

    public function testTimestampsAndOwner(): void
    {
        $version = new NodeVersion()->setOwner('admin');
        $date = new DateTimeImmutable('2024-01-01');
        $version->setCreated($date)->setUpdated($date);

        $this->assertSame('admin', $version->getOwner());
        $this->assertSame($date, $version->getCreated());
        $this->assertSame($date, $version->getUpdated());
        $this->assertNull($version->getDefaultAdminType());
    }

    public function testTheOwnerIsStoredAsAString(): void
    {
        $user = new class implements UserInterface {
            public function getRoles(): array
            {
                return [];
            }

            public function eraseCredentials(): void
            {
            }

            public function getUserIdentifier(): string
            {
                return 'jane';
            }
        };
        $namedUser = new class implements Stringable, UserInterface {
            public function getRoles(): array
            {
                return [];
            }

            public function eraseCredentials(): void
            {
            }

            public function getUserIdentifier(): string
            {
                return 'john';
            }

            public function __toString(): string
            {
                return 'John Doe';
            }
        };

        $this->assertSame('jane', new NodeVersion()->setOwner($user)->getOwner());
        $this->assertSame('John Doe', new NodeVersion()->setOwner($namedUser)->getOwner());
        $this->assertNull(new NodeVersion()->setOwner(null)->getOwner());
    }

    public function testRefIsNullWithoutAPageClass(): void
    {
        $em = $this->createMock(ObjectManager::class);
        $em->expects($this->never())->method('getRepository');

        $this->assertNull(new NodeVersion()->getRef($em));

        $version = new NodeVersion();
        new ReflectionMethod($version, 'setRefEntityName')->invoke($version, 'Missing\\PageClass');
        $this->assertNull($version->getRef($em));
    }

    public function testOrigin(): void
    {
        $origin = new NodeVersion();

        $version = new NodeVersion()->setOrigin($origin);

        $this->assertSame($origin, $version->getOrigin());
    }
}
