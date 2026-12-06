<?php

namespace Hgabka\NodeBundle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Api\PageSerializer;
use Hgabka\NodeBundle\Controller\ApiController;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Helper\NodeMenu;
use Hgabka\NodeBundle\Repository\NodeTranslationRepository;
use Hgabka\NodeBundle\Tests\Fixtures\HomePage;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class ApiControllerTest extends TestCase
{
    private function controller(bool $granted = true, ?NodeTranslation $found = null, ?PageSerializer $serializer = null, ?NodeTranslationRepository $repository = null): ApiController
    {
        if (null === $repository) {
            $repository = $this->createStub(NodeTranslationRepository::class);
            $repository->method('getNodeTranslationForUrl')->willReturn($found);
        }

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($repository);

        $utils = $this->createStub(HgabkaUtils::class);
        $utils->method('getAvailableLocales')->willReturn(['hu', 'en']);
        $utils->method('getDefaultLocale')->willReturn('hu');

        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturn($granted);

        return new ApiController(
            $em,
            $utils,
            $serializer ?? $this->createStub(PageSerializer::class),
            $this->createStub(NodeMenu::class),
            $checker,
            'prefix_except_default',
            120
        );
    }

    private function onlineTranslation(bool $online = true): NodeTranslation
    {
        $node = (new Node())->setId(1);
        $translation = (new NodeTranslation())->setLang('hu')->setTitle('Home')->setOnline($online);
        $node->addNodeTranslation($translation);

        return $translation;
    }

    public function testLocalesDescribeTheLanguageSetup(): void
    {
        $response = $this->controller()->locales(new Request());

        $this->assertSame(
            ['default' => 'hu', 'enabled' => ['hu', 'en'], 'strategy' => 'prefix_except_default'],
            json_decode($response->getContent(), true)
        );
    }

    public function testResponsesArePublicCacheableAndValidatedByEtag(): void
    {
        $controller = $this->controller();

        $first = $controller->locales(new Request());

        $this->assertTrue($first->headers->hasCacheControlDirective('public'));
        $this->assertSame('120', $first->headers->getCacheControlDirective('max-age'));
        $this->assertNotNull($first->getEtag());

        $second = $controller->locales(new Request(server: ['HTTP_IF_NONE_MATCH' => $first->getEtag()]));
        $this->assertSame(304, $second->getStatusCode());
    }

    public function testDisabledLocaleIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller()->page(new Request(), 'de', 'about');
    }

    public function testRequestLocaleFollowsTheUrlLocale(): void
    {
        $request = new Request();

        try {
            $this->controller()->page($request, 'en', 'about');
        } catch (NotFoundHttpException) {
        }

        $this->assertSame('en', $request->getLocale());
    }

    public function testUnknownSlugIsA404AndTheSlugIsLookedUpTrimmed(): void
    {
        $repository = $this->createMock(NodeTranslationRepository::class);
        $repository->expects($this->once())->method('getNodeTranslationForUrl')->with('about/team', 'hu')->willReturn(null);
        $controller = $this->controller(repository: $repository);

        $this->expectException(NotFoundHttpException::class);
        $controller->page(new Request(), 'hu', '/about/team/');
    }

    public function testOfflinePageIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller(found: $this->onlineTranslation(false))->page(new Request(), 'hu', '');
    }

    public function testPageWithoutViewPermissionIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller(granted: false, found: $this->onlineTranslation())->page(new Request(), 'hu', '');
    }

    public function testOnlinePageIsSerialized(): void
    {
        $translation = $this->onlineTranslation();
        $version = $this->createStub(NodeVersion::class);
        $version->method('getRef')->willReturn(new HomePage());
        $translation->setPublicNodeVersion($version);

        $serializer = $this->createMock(PageSerializer::class);
        $serializer->expects($this->once())->method('serialize')->with($translation, $this->isInstanceOf(HomePage::class), 'hu')->willReturn(['title' => 'Home']);

        $response = $this->controller(found: $translation, serializer: $serializer)->page(new Request(), 'hu', '');

        $this->assertSame(['title' => 'Home'], json_decode($response->getContent(), true));
    }

    public function testMenuOfADisabledLocaleIsA404(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->controller()->menu(new Request(), 'de');
    }
}
