<?php

namespace Hgabka\NodeBundle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Api\PageSerializer;
use Hgabka\NodeBundle\Controller\ApiController;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Helper\NodeMenu;
use Hgabka\NodeBundle\Helper\PreviewLink;
use Hgabka\NodeBundle\Repository\NodeTranslationRepository;
use Hgabka\NodeBundle\Tests\Fixtures\HomePage;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * @coversNothing
 */
class ApiControllerTest extends TestCase
{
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

    public function testPreviewShowsAnOfflinePageWithAValidToken(): void
    {
        $translation = $this->translationWithId(false);
        $version = $this->createStub(NodeVersion::class);
        $version->method('getRef')->willReturn(new HomePage());
        $translation->setPublicNodeVersion($version);
        $link = $this->previewLink();

        $serializer = $this->createStub(PageSerializer::class);
        $serializer->method('serialize')->willReturn(['title' => 'Home']);

        $response = $this->controller(found: $translation, serializer: $serializer, previewLink: $link)
            ->page(new Request(['preview' => $link->generateToken($translation, 60)]), 'hu', '');

        $this->assertSame(['title' => 'Home', 'preview' => true], json_decode($response->getContent(), true));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertFalse($response->headers->hasCacheControlDirective('public'));
    }

    public function testPreviewShowsTheVersionOfTheToken(): void
    {
        $translation = $this->translationWithId(true);
        $draft = $this->createStub(NodeVersion::class);
        $draft->method('getRef')->willReturn(new HomePage());
        $draft->method('getNodeTranslation')->willReturn($translation);
        $link = $this->previewLink();

        $repository = $this->createStub(NodeTranslationRepository::class);
        $repository->method('getNodeTranslationForUrl')->willReturn($translation);
        $repository->method('find')->willReturn($draft);

        $serializer = $this->createStub(PageSerializer::class);
        $serializer->method('serialize')->willReturn(['title' => 'Draft']);

        $response = $this->controller(serializer: $serializer, repository: $repository, previewLink: $link)
            ->page(new Request(['preview' => $link->generateToken($translation, 60, 42)]), 'hu', '');

        $this->assertSame('Draft', json_decode($response->getContent(), true)['title']);
    }

    public function testPreviewOfAVersionOfAnotherPageIsA404(): void
    {
        $translation = $this->translationWithId(true);
        $other = $this->translationWithId(true, 8);
        $foreign = $this->createStub(NodeVersion::class);
        $foreign->method('getRef')->willReturn(new HomePage());
        $foreign->method('getNodeTranslation')->willReturn($other);
        $link = $this->previewLink();

        $repository = $this->createStub(NodeTranslationRepository::class);
        $repository->method('getNodeTranslationForUrl')->willReturn($translation);
        $repository->method('find')->willReturn($foreign);

        $this->expectException(NotFoundHttpException::class);
        $this->controller(repository: $repository, previewLink: $link)
            ->page(new Request(['preview' => $link->generateToken($translation, 60, 42)]), 'hu', '');
    }

    public function testPreviewTokenOfAnotherPageOrAForgedOneIsA404(): void
    {
        $translation = $this->translationWithId(false);
        $link = $this->previewLink();

        foreach ([$link->generateToken($this->translationWithId(false, 8), 60), $link->generateToken($translation, -10), 'junk', ''] as $token) {
            try {
                $this->controller(found: $translation, previewLink: $link)->page(new Request(['preview' => $token]), 'hu', '');
                $this->fail('A 404 was expected for the token "' . $token . '"');
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testPreviewTokenDoesNotOpenAnythingWithoutTheService(): void
    {
        $translation = $this->translationWithId(false);

        $this->expectException(NotFoundHttpException::class);
        $this->controller(found: $translation)->page(new Request(['preview' => $this->previewLink()->generateToken($translation, 60)]), 'hu', '');
    }

    private function controller(bool $granted = true, ?NodeTranslation $found = null, ?PageSerializer $serializer = null, ?NodeTranslationRepository $repository = null, ?PreviewLink $previewLink = null): ApiController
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
            120,
            $previewLink
        );
    }

    private function onlineTranslation(bool $online = true): NodeTranslation
    {
        $node = new Node()->setId(1);
        $translation = new NodeTranslation()->setLang('hu')->setTitle('Home')->setOnline($online);
        $node->addNodeTranslation($translation);

        return $translation;
    }

    private function previewLink(): PreviewLink
    {
        return new PreviewLink(new UriSigner('s'), $this->createStub(UrlGeneratorInterface::class), $this->createStub(HgabkaUtils::class), 'secret');
    }

    private function translationWithId(bool $online, int $id = 7): NodeTranslation
    {
        $translation = $this->onlineTranslation($online);
        $translation->setId($id);

        return $translation;
    }
}
