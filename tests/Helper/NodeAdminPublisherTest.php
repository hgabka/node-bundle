<?php

namespace Hgabka\NodeBundle\Tests\Helper;

use DateTimeImmutable;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityRepository;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\QueuedNodeTranslationAction;
use Hgabka\NodeBundle\Helper\NodeAdmin\NodeAdminPublisher;
use Hgabka\UtilsBundle\Helper\CloneHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @coversNothing
 */
class NodeAdminPublisherTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string}>
     */
    public static function actions(): array
    {
        return [
            'publish' => ['publishLater', PermissionMap::PERMISSION_PUBLISH, QueuedNodeTranslationAction::ACTION_PUBLISH],
            'unpublish' => ['unPublishLater', PermissionMap::PERMISSION_UNPUBLISH, QueuedNodeTranslationAction::ACTION_UNPUBLISH],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function permissions(): array
    {
        return array_map(static fn (array $action): array => [$action[0], $action[1]], self::actions());
    }

    #[DataProvider('actions')]
    public function testTheActionIsQueuedForTheDate(string $method, string $permission, string $action): void
    {
        $date = new DateTimeImmutable('2030-01-02 03:04:05');
        $translation = new NodeTranslation()->setNode(new Node());
        $existing = new QueuedNodeTranslationAction();

        $em = $this->entityManager($existing);
        $removed = [];
        $persisted = [];
        $em->method('remove')->willReturnCallback(static function (object $entity) use (&$removed): void {
            $removed[] = $entity;
        });
        $em->method('persist')->willReturnCallback(static function (object $entity) use (&$persisted): void {
            $persisted[] = $entity;
        });
        $em->expects($this->atLeastOnce())->method('flush');

        $checked = null;
        $this->publisher($em, true, $checked)->{$method}($translation, $date);

        $this->assertSame($permission, $checked);
        $this->assertSame([$existing], $removed, 'the earlier scheduled action is replaced');
        $this->assertCount(1, $persisted);
        $this->assertInstanceOf(QueuedNodeTranslationAction::class, $persisted[0]);
        $this->assertSame($action, $persisted[0]->getAction());
        $this->assertSame($date, $persisted[0]->getDate());
        $this->assertSame($translation, $persisted[0]->getNodeTranslation());
    }

    #[DataProvider('permissions')]
    public function testNothingIsQueuedWithoutPermission(string $method, string $permission): void
    {
        $em = $this->entityManager();
        $em->expects($this->never())->method('persist');
        $checked = null;

        try {
            $this->publisher($em, false, $checked)->{$method}(new NodeTranslation()->setNode(new Node()), new DateTimeImmutable());
            $this->fail('The missing permission has to be refused');
        } catch (AccessDeniedException) {
            $this->assertSame($permission, $checked);
        }
    }

    private function publisher(EntityManager $em, bool $granted, ?string &$checkedPermission = null): NodeAdminPublisher
    {
        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(static function (string $permission) use ($granted, &$checkedPermission): bool {
            $checkedPermission = $permission;

            return $granted;
        });

        return new NodeAdminPublisher($em, new TokenStorage(), $checker, new EventDispatcher(), $this->createStub(CloneHelper::class));
    }

    private function entityManager(?QueuedNodeTranslationAction $scheduled = null): EntityManager
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findOneBy')->willReturn($scheduled);

        $em = $this->createMock(EntityManager::class);
        $em->method('getRepository')->willReturn($repository);

        return $em;
    }
}
