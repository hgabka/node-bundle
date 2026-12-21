<?php

namespace Hgabka\NodeBundle\Tests\Api;

use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Api\PageNormalizerInterface;
use Hgabka\NodeBundle\Api\PageSerializer;
use Hgabka\NodeBundle\Controller\ApiController;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Helper\NodeMenu;
use Hgabka\NodeBundle\Repository\NodeRepository;
use Hgabka\NodeBundle\Repository\NodeTranslationRepository;
use Hgabka\NodeBundle\Tests\Fixtures\ContentPage;
use Hgabka\PagePartBundle\Api\PagePartSerializer;
use Hgabka\SeoBundle\Repository\SeoRepository;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Builds a real PageSerializer and ApiController over an in-memory page tree, so the tests see the real JSON.
 */
trait ApiTestHelper
{
    /**
     * @param list<Node>                  $nodes    every node of the tree (the first one is the parent of the list)
     * @param list<int>                   $hidden   ids of the nodes the anonymous user may not view
     * @param array<int, NodeTranslation> $children translations answered as the online children of the node with the id
     */
    private function apiController(array $nodes, array $children, array $hidden = []): ApiController
    {
        $nodeRepository = $this->createStub(NodeRepository::class);
        $nodeRepository->method('find')->willReturnCallback(static function (int $id) use ($nodes): ?Node {
            foreach ($nodes as $node) {
                if ($node->getId() === $id) {
                    return $node;
                }
            }

            return null;
        });

        $translationRepository = $this->createStub(NodeTranslationRepository::class);
        $translationRepository->method('getOnlineChildren')->willReturnCallback(
            static fn (Node $parent): array => $children[$parent->getId()] ?? []
        );

        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnCallback(
            static fn (string $class) => Node::class === $class ? $nodeRepository : $translationRepository
        );

        $utils = $this->createStub(HgabkaUtils::class);
        $utils->method('getAvailableLocales')->willReturn(['hu', 'en']);
        $utils->method('getDefaultLocale')->willReturn('hu');

        $checker = $this->createStub(AuthorizationCheckerInterface::class);
        $checker->method('isGranted')->willReturnCallback(
            static fn (string $attribute, Node $node): bool => !in_array($node->getId(), $hidden, true)
        );

        return new ApiController($em, $utils, $this->apiSerializer(), $this->createStub(NodeMenu::class), $checker, 'prefix_except_default', 120);
    }

    private function apiSerializer(): PageSerializer
    {
        $seoRepository = $this->createStub(SeoRepository::class);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($seoRepository);

        return new PageSerializer($em, $this->createStub(PagePartSerializer::class), [$this->apiNormalizer()]);
    }

    private function apiNormalizer(): PageNormalizerInterface
    {
        return new class implements PageNormalizerInterface {
            public function supports(HasNodeInterface $page): bool
            {
                return true;
            }

            public function normalize(HasNodeInterface $page, NodeTranslation $nodeTranslation, string $locale): array
            {
                return ['summary' => 'Summary of ' . $nodeTranslation->getTitle()];
            }
        };
    }

    /**
     * A node with an online hu translation and a ContentPage (or the given class) as its page.
     */
    private function apiNode(int $id, string $title, ?Node $parent = null, string $created = '2026-01-01', ?string $updated = null, bool $online = true, ?string $refClass = null): NodeTranslation
    {
        $node = new Node()->setId($id)->setParent($parent);
        $page = null === $refClass ? new ContentPage() : new $refClass();
        $node->setRef($page);

        $translation = new NodeTranslation()
            ->setId($id * 10)
            ->setLang('hu')
            ->setTitle($title)
            ->setUrl('s/' . $id)
            ->setWeight($id)
            ->setOnline($online)
            ->setCreated(new DateTimeImmutable($created))
            ->setUpdated(new DateTimeImmutable($updated ?? $created));
        $node->addNodeTranslation($translation);

        $version = $this->createStub(NodeVersion::class);
        $version->method('getRef')->willReturn($page);
        $translation->setPublicNodeVersion($version);

        return $translation;
    }
}
