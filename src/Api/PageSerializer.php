<?php

namespace Hgabka\NodeBundle\Api;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\MediaBundle\Entity\Media;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\Pages\LinkPage;
use Hgabka\NodeBundle\Event\PageNormalizeEvent;
use Hgabka\PagePartBundle\Api\PagePartSerializer;
use Hgabka\PagePartBundle\Helper\HasPagePartsInterface;
use Hgabka\SeoBundle\Entity\Seo;
use ReflectionClass;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Builds the headless API representation of a page:
 * {type, locale, id, title, url, translations, page, seo, parts}, where parts is keyed by pagepart context.
 */
class PageSerializer
{
    /**
     * @param iterable<PageNormalizerInterface> $normalizers
     */
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PagePartSerializer $pagePartSerializer,
        #[AutowireIterator('hgabka_node.page_normalizer')]
        private readonly iterable $normalizers,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function serialize(NodeTranslation $nodeTranslation, HasNodeInterface $page, string $locale): array
    {
        $data = [
            'type' => $this->getType($page),
            'locale' => $locale,
            'id' => $nodeTranslation->getNode()->getId(),
            'title' => $nodeTranslation->getTitle(),
            'url' => $this->normalizeUrl($nodeTranslation->getUrl()),
            'translations' => $this->getTranslations($nodeTranslation),
            'page' => $this->normalizePage($page, $nodeTranslation, $locale),
            'seo' => $this->normalizeSeo($page),
            'parts' => $page instanceof HasPagePartsInterface ? $this->pagePartSerializer->serializeAll($page, $locale) : (object) [],
        ];

        if ($page instanceof LinkPage) {
            $data['redirect'] = ['url' => $page->getRemoteUrl(), 'newWindow' => $page->isOpensInNewWindow()];
        }

        if (null !== $this->eventDispatcher) {
            $event = new PageNormalizeEvent($page, $nodeTranslation, $locale, $data);
            $this->eventDispatcher->dispatch($event, PageNormalizeEvent::NAME);
            $data = $event->getData();
        }

        return $data;
    }

    /**
     * The API URL of a page: "" is the homepage, otherwise the slug without leading slash.
     */
    public function normalizeUrl(?string $url): string
    {
        return trim((string) $url, '/');
    }

    /**
     * ProjectPage -> project_page.
     */
    public function getType(HasNodeInterface $page): string
    {
        $name = (new ReflectionClass($page))->getShortName();

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }

    /**
     * @return array<string, string> locale => url of the online translations of the node
     */
    private function getTranslations(NodeTranslation $nodeTranslation): array
    {
        $result = [];
        foreach ($nodeTranslation->getNode()->getNodeTranslations() ?? [] as $translation) {
            $result[$translation->getLang()] = $this->normalizeUrl($translation->getUrl());
        }
        ksort($result);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizePage(HasNodeInterface $page, NodeTranslation $nodeTranslation, string $locale): array
    {
        foreach ($this->normalizers as $normalizer) {
            if ($normalizer->supports($page)) {
                return $normalizer->normalize($page, $nodeTranslation, $locale);
            }
        }

        return [];
    }

    /**
     * @return null|array<string, mixed>
     */
    private function normalizeSeo(HasNodeInterface $page): ?array
    {
        /** @var null|Seo $seo */
        $seo = $this->em->getRepository(Seo::class)->findFor($page);
        if (null === $seo) {
            return null;
        }

        return [
            'title' => $seo->getMetaTitle(),
            'description' => $seo->getMetaDescription(),
            'author' => $seo->getMetaAuthor(),
            'robots' => $seo->getMetaRobots(),
            'og' => [
                'type' => $seo->getOgType(),
                'title' => $seo->getOgTitle(),
                'description' => $seo->getOgDescription(),
                'url' => $seo->getOgUrl(),
                'image' => $this->normalizeMedia($seo->getOgImage()),
            ],
            'twitter' => [
                'title' => $seo->getTwitterTitle(),
                'description' => $seo->getTwitterDescription(),
                'site' => $seo->getTwitterSite(),
                'creator' => $seo->getTwitterCreator(),
                'image' => $this->normalizeMedia($seo->getTwitterImage()),
            ],
        ];
    }

    /**
     * @return null|array{url: null|string}
     */
    private function normalizeMedia(?Media $media): ?array
    {
        return null === $media ? null : ['url' => $media->getUrl()];
    }
}
