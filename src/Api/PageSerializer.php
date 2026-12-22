<?php

namespace Hgabka\NodeBundle\Api;

use Doctrine\ORM\EntityManagerInterface;
use Exception;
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

use const DATE_ATOM;

/**
 * Builds the headless API representation of a page:
 * {type, locale, id, title, url, translations, page, seo, parts}, where parts is keyed by pagepart context.
 */
readonly class PageSerializer
{
    /**
     * @param iterable<PageNormalizerInterface> $normalizers
     */
    public function __construct(
        private EntityManagerInterface $em,
        private PagePartSerializer $pagePartSerializer,
        #[AutowireIterator('hgabka_node.page_normalizer')]
        private iterable $normalizers,
        private ?EventDispatcherInterface $eventDispatcher = null,
    ) {
    }

    /**
     * @throws Exception
     *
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

        return $this->emptyPageAsObject($data);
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
        return $this->getTypeForClass($page::class);
    }

    /**
     * The type of the pages of a class (the "refEntityName" of a node), without loading a page.
     *
     * @param class-string $class
     */
    public function getTypeForClass(string $class): string
    {
        $name = new ReflectionClass($class)->getShortName();

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }

    /**
     * The short form of a page for lists: {id, type, locale, title, url, created, updated}, and the type specific
     * "page" key when the page itself is given.
     *
     * @return array<string, mixed>
     */
    public function serializeSummary(NodeTranslation $nodeTranslation, string $locale, ?HasNodeInterface $page = null): array
    {
        $class = $nodeTranslation->getNode()->getRefEntityName();

        $data = [
            'id' => $nodeTranslation->getNode()->getId(),
            'type' => null !== $class && class_exists($class) ? $this->getTypeForClass($class) : null,
            'locale' => $locale,
            'title' => $nodeTranslation->getTitle(),
            'url' => $this->normalizeUrl($nodeTranslation->getUrl()),
            'created' => $nodeTranslation->getCreated()?->format(DATE_ATOM),
            'updated' => $nodeTranslation->getUpdated()?->format(DATE_ATOM),
        ];

        if (null !== $page) {
            $data['page'] = $this->normalizePage($page, $nodeTranslation, $locale);
        }

        return $this->emptyPageAsObject($data);
    }

    /**
     * An empty "page" is {} in the JSON, like "parts" (and not [], which is an array for a frontend).
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function emptyPageAsObject(array $data): array
    {
        if (isset($data['page']) && [] === $data['page']) {
            $data['page'] = (object) [];
        }

        return $data;
    }

    /**
     * @return array<string, string> locale => url of the online translations of the node
     */
    private function getTranslations(NodeTranslation $nodeTranslation): array
    {
        $result = [];
        foreach ($nodeTranslation->getNode()->getNodeTranslations() as $translation) {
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
