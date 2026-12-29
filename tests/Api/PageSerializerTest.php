<?php

namespace Hgabka\NodeBundle\Tests\Api;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Api\PageNormalizerInterface;
use Hgabka\NodeBundle\Api\PageSerializer;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Event\PageNormalizeEvent;
use Hgabka\NodeBundle\Helper\NodeManager;
use Hgabka\NodeBundle\Tests\Fixtures\HomePage;
use Hgabka\NodeBundle\Tests\Fixtures\PagePartsPage;
use Hgabka\PagePartBundle\Api\PagePartSerializer;
use Hgabka\SeoBundle\Entity\Seo;
use Hgabka\SeoBundle\Helper\SeoManager;
use Hgabka\SeoBundle\JsonLd\JsonLdBuilder;
use Hgabka\SeoBundle\Repository\SeoRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * @coversNothing
 */
class PageSerializerTest extends TestCase
{
    public function testCoreFieldsAndTranslations(): void
    {
        $data = $this->serializer()->serialize($this->translations(), $this->page(), 'hu');

        $this->assertSame(7, $data['id']);
        $this->assertSame('hu', $data['locale']);
        $this->assertSame('Rólunk', $data['title']);
        $this->assertSame('rolunk', $data['url']);
        $this->assertSame(['en' => 'about', 'hu' => 'rolunk'], $data['translations']);
        $this->assertNull($data['seo']);
        $this->assertNull($data['canonical'], 'no request: no address');
        $this->assertNull($data['jsonLd']);
        $this->assertThat($data['parts'], $this->equalTo((object) []), 'a page without pageparts has an empty (object) parts');
        $this->assertThat($data['page'], $this->equalTo((object) []), 'a page without normalizer has an empty (object) page');
    }

    public function testOfflineTranslationsAreLeftOut(): void
    {
        $hu = $this->translations();
        $hu->getNode()->getNodeTranslation('en', true)->setOnline(false);

        $data = $this->serializer()->serialize($hu, $this->page(), 'hu');

        $this->assertSame(['hu' => 'rolunk'], $data['translations']);
    }

    public function testCanonicalAndJsonLdPointToTheFrontend(): void
    {
        $data = $this->searchSerializer('https://front.example/')->serialize($this->translations(), $this->page(), 'hu');

        $this->assertSame('https://front.example/rolunk', $data['canonical']);
        $this->assertSame('https://front.example/', $data['jsonLd']['@graph'][1]['url']);
        $this->assertSame('https://api.example/logo.png', $data['jsonLd']['@graph'][0]['logo']);
    }

    public function testWithoutAFrontendAddressTheAddressesAreOfThisSite(): void
    {
        $data = $this->searchSerializer(null)->serialize($this->translations(), $this->page(), 'hu');

        $this->assertSame('https://api.example/rolunk', $data['canonical']);
    }

    public function testAPreviewHasNoCanonicalAndJsonLd(): void
    {
        $data = $this->searchSerializer(null)->serialize($this->translations(), $this->page(), 'hu', true);

        $this->assertNull($data['canonical']);
        $this->assertNull($data['jsonLd']);
    }

    public function testHomepageUrlIsEmptyAndSlashesAreTrimmed(): void
    {
        $serializer = $this->serializer();

        $this->assertSame('', $serializer->normalizeUrl(null));
        $this->assertSame('', $serializer->normalizeUrl('/'));
        $this->assertSame('a/b', $serializer->normalizeUrl('/a/b/'));
    }

    public function testPagePartsAreIncludedForPagesWithPageParts(): void
    {
        $page = new PagePartsPage();

        $data = $this->serializer(parts: ['main' => [['type' => 'text', 'id' => 1]]])->serialize($this->translations(), $page, 'hu');

        $this->assertSame(['main' => [['type' => 'text', 'id' => 1]]], $data['parts']);
    }

    public function testSeoIsNormalized(): void
    {
        $seo = new Seo()->setMetaTitle('Title')->setMetaDescription('Desc');

        $data = $this->serializer($seo)->serialize($this->translations(), $this->page(), 'hu');

        $this->assertSame('Title', $data['seo']['title']);
        $this->assertSame('Desc', $data['seo']['description']);
        $this->assertNull($data['seo']['og']['image']);
    }

    public function testFirstSupportingPageNormalizerFillsThePageKey(): void
    {
        $normalizer = new class implements PageNormalizerInterface {
            public function supports(HasNodeInterface $page): bool
            {
                return true;
            }

            public function normalize(HasNodeInterface $page, NodeTranslation $nodeTranslation, string $locale): array
            {
                return ['summary' => 'x', 'locale' => $locale];
            }
        };

        $data = $this->serializer(normalizers: [$normalizer])->serialize($this->translations(), $this->page(), 'hu');

        $this->assertSame(['summary' => 'x', 'locale' => 'hu'], $data['page']);
    }

    public function testEventCanAdjustTheResult(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(PageNormalizeEvent::NAME, static function (PageNormalizeEvent $event): void {
            $event->setData($event->getData() + ['extra' => $event->getLocale()]);
        });

        $data = $this->serializer(dispatcher: $dispatcher)->serialize($this->translations(), $this->page(), 'hu');

        $this->assertSame('hu', $data['extra']);
    }

    public function testTypeIsTheSnakeCasedClassName(): void
    {
        $this->assertSame('home_page', $this->serializer()->getType(new HomePage()));
    }

    private function translations(): NodeTranslation
    {
        $node = new Node()->setId(7);
        $hu = new NodeTranslation()->setLang('hu')->setSlug('rolunk')->setTitle('Rólunk')->setUrl('rolunk')->setOnline(true);
        $en = new NodeTranslation()->setLang('en')->setSlug('about')->setTitle('About')->setUrl('about')->setOnline(true);
        $node->addNodeTranslation($hu);
        $node->addNodeTranslation($en);

        return $hu;
    }

    private function serializer(?Seo $seo = null, iterable $normalizers = [], ?EventDispatcher $dispatcher = null, array $parts = []): PageSerializer
    {
        $seoRepository = $this->createStub(SeoRepository::class);
        $seoRepository->method('findFor')->willReturn($seo);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($seoRepository);

        $pageParts = $this->createStub(PagePartSerializer::class);
        $pageParts->method('serializeAll')->willReturn($parts);

        return new PageSerializer($em, $pageParts, $normalizers, $dispatcher);
    }

    private function page(): HasNodeInterface
    {
        return $this->createStub(HasNodeInterface::class);
    }

    private function searchSerializer(?string $frontendUrl): PageSerializer
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($this->createStub(SeoRepository::class));
        $nodeManager = $this->createStub(NodeManager::class);
        $nodeManager->method('getPathByNodeTranslation')->willReturn('/rolunk');
        $stack = new RequestStack();
        $stack->push(Request::create('https://api.example/api/v1/pages/hu/rolunk'));
        $builder = new JsonLdBuilder($stack, new EventDispatcher(), $this->createStub(SeoManager::class), 'My site', ['name' => null, 'logo' => '/logo.png', 'same_as' => []], $nodeManager);

        return new PageSerializer($em, $this->createStub(PagePartSerializer::class), [], null, $nodeManager, $stack, $builder, $frontendUrl);
    }
}
