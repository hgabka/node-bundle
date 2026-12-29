<?php

namespace Hgabka\NodeBundle\Tests\Api;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Api\PageSerializer;
use Hgabka\NodeBundle\EventListener\ApiExceptionListener;
use Hgabka\NodeBundle\Tests\Fixtures\ContentPage;
use Hgabka\NodeBundle\Tests\Fixtures\PagePartsPage;
use Hgabka\PagePartBundle\Api\PagePartSerializer;
use Hgabka\SeoBundle\Entity\Seo;
use Hgabka\SeoBundle\Repository\SeoRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

use const JSON_PRESERVE_ZERO_FRACTION;
use const JSON_PRETTY_PRINT;
use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * The JSON of the headless API is a contract with the frontends: every response is compared with the file in
 * tests/Api/snapshots. A failing test means the API changed. If the change is deliberate (a new field is fine, a
 * removed or renamed one is a breaking change: new API version), regenerate the files and commit them with the change:
 *
 *     UPDATE_SNAPSHOTS=1 vendor/bin/phpunit tests/Api/ApiContractTest.php
 *
 * @coversNothing
 */
class ApiContractTest extends TestCase
{
    use ApiTestHelper;

    public function testLocales(): void
    {
        $response = $this->apiController([], [])->locales(new Request());

        $this->assertMatchesSnapshot('locales', $response->getContent());
    }

    public function testPage(): void
    {
        $seo = new Seo()->setMetaTitle('Title')->setMetaDescription('Description')->setMetaRobots('index,follow')->setOgTitle('OG');
        $seoRepository = $this->createStub(SeoRepository::class);
        $seoRepository->method('findFor')->willReturn($seo);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($seoRepository);
        $pageParts = $this->createStub(PagePartSerializer::class);
        $pageParts->method('serializeAll')->willReturn(['main' => [['type' => 'text', 'id' => 1, 'content' => '<p>Hi</p>']]]);

        $serializer = new PageSerializer($em, $pageParts, [$this->apiNormalizer()]);
        $translation = $this->apiNode(7, 'About', refClass: PagePartsPage::class);
        $translation->getNode()->addNodeTranslation($this->apiNode(8, 'Rólunk')->setLang('en')->setUrl('about'));

        $data = $serializer->serialize($translation, new PagePartsPage(), 'hu');

        $this->assertMatchesSnapshot('page', json_encode($data));
    }

    public function testPageWithoutANormalizerHasAnEmptyObject(): void
    {
        $data = $this->serializerWithoutNormalizers()->serialize($this->apiNode(7, 'About'), new ContentPage(), 'hu');

        $this->assertStringContainsString('"page":{}', json_encode($data));
        $this->assertStringContainsString('"parts":{}', json_encode($data));
    }

    public function testChildrenWithoutANormalizerHaveAnEmptyPageObject(): void
    {
        $item = $this->serializerWithoutNormalizers()->serializeSummary($this->apiNode(7, 'About'), 'hu', new ContentPage());

        $this->assertStringContainsString('"page":{}', json_encode($item));
    }

    public function testChildren(): void
    {
        $parent = $this->apiNode(1, 'News');
        $children = [
            $this->apiNode(2, 'First', $parent->getNode(), '2026-01-02'),
            $this->apiNode(3, 'Second', $parent->getNode(), '2026-01-03', '2026-02-01'),
        ];

        $response = $this->apiController([$parent->getNode(), $children[0]->getNode(), $children[1]->getNode()], [1 => $children])
            ->children(new Request(['expand' => 'page', 'limit' => '10']), 1, 'hu');

        $this->assertMatchesSnapshot('children', $response->getContent());
    }

    public function testError(): void
    {
        $request = new Request();
        $request->attributes->set('_route', 'hgabka_node_api_page');
        $event = new ExceptionEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, new NotFoundHttpException('No page found for slug x'));

        new ApiExceptionListener()($event);

        $this->assertSame(404, $event->getResponse()->getStatusCode());
        $this->assertMatchesSnapshot('error', $event->getResponse()->getContent());
    }

    private function serializerWithoutNormalizers(): PageSerializer
    {
        return new PageSerializer($this->createStub(EntityManagerInterface::class), $this->createStub(PagePartSerializer::class), []);
    }

    private function assertMatchesSnapshot(string $name, string|false $json): void
    {
        $this->assertIsString($json);
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $actual = json_encode(self::sortKeys($data), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION) . "\n";
        $file = __DIR__ . '/snapshots/' . $name . '.json';

        if ('' !== (string) getenv('UPDATE_SNAPSHOTS')) {
            file_put_contents($file, $actual);
            $this->addToAssertionCount(1);

            return;
        }

        $this->assertFileExists($file, 'Missing snapshot, generate it with UPDATE_SNAPSHOTS=1');
        $this->assertSame(file_get_contents($file), $actual, 'The API response "' . $name . '" changed (see the class comment).');
    }

    /** the key order is no part of the contract; the types of the values are */
    private static function sortKeys(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        $value = array_map(self::sortKeys(...), $value);
        if (!array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }
}
