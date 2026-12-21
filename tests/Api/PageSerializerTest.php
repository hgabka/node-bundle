<?php

namespace Hgabka\NodeBundle\Tests\Api;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Api\PageNormalizerInterface;
use Hgabka\NodeBundle\Api\PageSerializer;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Event\PageNormalizeEvent;
use Hgabka\NodeBundle\Tests\Fixtures\HomePage;
use Hgabka\NodeBundle\Tests\Fixtures\PagePartsPage;
use Hgabka\PagePartBundle\Api\PagePartSerializer;
use Hgabka\SeoBundle\Entity\Seo;
use Hgabka\SeoBundle\Repository\SeoRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

class PageSerializerTest extends TestCase
{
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

    public function testCoreFieldsAndTranslations(): void
    {
        $data = $this->serializer()->serialize($this->translations(), $this->page(), 'hu');

        $this->assertSame(7, $data['id']);
        $this->assertSame('hu', $data['locale']);
        $this->assertSame('Rólunk', $data['title']);
        $this->assertSame('rolunk', $data['url']);
        $this->assertSame(['en' => 'about', 'hu' => 'rolunk'], $data['translations']);
        $this->assertNull($data['seo']);
        $this->assertEquals((object) [], $data['parts'], 'a page without pageparts has an empty (object) parts');
        $this->assertEquals((object) [], $data['page'], 'a page without normalizer has an empty (object) page');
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
}
