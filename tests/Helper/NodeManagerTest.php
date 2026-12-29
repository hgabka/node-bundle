<?php

namespace Hgabka\NodeBundle\Tests\Helper;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Helper\NodeManager;
use Hgabka\NodeBundle\Helper\URLHelper;
use Hgabka\NodeBundle\Repository\NodeTranslationRepository;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Hgabka\UtilsBundle\Helper\Security\Acl\AclHelper;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * @coversNothing
 */
class NodeManagerTest extends TestCase
{
    public function testTheUrlOfANodeIsTheAbsoluteUrlOfItsTranslation(): void
    {
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->expects($this->once())->method('generate')
            ->with('_slug', $this->anything(), UrlGeneratorInterface::ABSOLUTE_URL)
            ->willReturn('https://example.com/hu/page');

        // getUrlByNode() called a method that does not exist (getUrlNodeTranslation)
        $this->assertSame('https://example.com/hu/page', $this->manager($router, $this->translation())->getUrlByNode(new Node()->setId(5)));
    }

    public function testTheUrlOfAnUntranslatedNodeIsNull(): void
    {
        $this->assertNull($this->manager($this->createStub(UrlGeneratorInterface::class), null)->getUrlByNode(new Node()->setId(5)));
    }

    public function testThePathOfANodeIsTheAbsolutePathOfItsTranslation(): void
    {
        $router = $this->createMock(UrlGeneratorInterface::class);
        $router->expects($this->once())->method('generate')
            ->with('_slug', $this->anything(), UrlGeneratorInterface::ABSOLUTE_PATH)
            ->willReturn('/hu/page');

        $this->assertSame('/hu/page', $this->manager($router, $this->translation())->getPathByNode(new Node()->setId(5)));
    }

    private function manager(UrlGeneratorInterface $router, ?NodeTranslation $translation): NodeManager
    {
        $repository = $this->createStub(NodeTranslationRepository::class);
        $repository->method('getNodeTranslationByNodeIdQueryBuilder')->willReturn($translation);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        $utils = $this->createStub(HgabkaUtils::class);
        $utils->method('getCurrentLocale')->willReturn('hu');

        $urlHelper = $this->createStub(URLHelper::class);
        $urlHelper->method('replaceUrl')->willReturnArgument(0);

        return new NodeManager($em, new RequestStack(), $router, $utils, $this->createStub(AclHelper::class), $urlHelper);
    }

    private function translation(): NodeTranslation
    {
        return new NodeTranslation()->setLang('hu')->setSlug('page')->setUrl('page')->setNode(new Node()->setId(5));
    }
}
