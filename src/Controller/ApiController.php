<?php

namespace Hgabka\NodeBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Api\PageSerializer;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Helper\NodeMenu;
use Hgabka\NodeBundle\Helper\NodeMenuItem;
use Hgabka\NodeBundle\Helper\PreviewLink;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

use function in_array;

use const DATE_ATOM;

/**
 * Read-only JSON API of the published page tree (for headless frontends).
 *
 * Opt-in: import "@HgabkaNodeBundle/Resources/config/routing_api.yaml" with the prefix you want (e.g. /api/v1).
 * Only online, non-deleted pages the anonymous user may VIEW are exposed; an unknown or disabled locale is a 404.
 */
readonly class ApiController
{
    public function __construct(
        private EntityManagerInterface $em,
        private HgabkaUtils $hgabkaUtils,
        private PageSerializer $pageSerializer,
        private NodeMenu $nodeMenu,
        private AuthorizationCheckerInterface $authorizationChecker,
        private string $routeStrategy,
        private int $cacheMaxAge,
        private ?PreviewLink $previewLink = null,
    ) {
    }

    #[Route('/locales', name: 'hgabka_node_api_locales', options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function locales(Request $request): JsonResponse
    {
        return $this->respond($request, [
            'default' => $this->hgabkaUtils->getDefaultLocale(),
            'enabled' => array_values($this->hgabkaUtils->getAvailableLocales()),
            'strategy' => $this->routeStrategy,
        ]);
    }

    #[Route('/pages/{locale}/{slug}', name: 'hgabka_node_api_page', requirements: ['slug' => '.*'], options: ['i18n' => false], defaults: ['slug' => '', '_format' => 'json'], methods: ['GET'], priority: -10)]
    public function page(Request $request, string $locale, string $slug = ''): JsonResponse
    {
        $this->assertLocale($request, $locale);

        $nodeTranslation = $this->em->getRepository(NodeTranslation::class)
            ->getNodeTranslationForUrl(trim($slug, '/'), $locale);

        $token = $request->query->get('preview');
        if (null !== $token) {
            return $this->preview($nodeTranslation, (string) $token, $locale, $slug);
        }

        if (null === $nodeTranslation || !$this->isVisible($nodeTranslation)) {
            throw new NotFoundHttpException('No page found for slug ' . $slug);
        }

        $page = $nodeTranslation->getPublicNodeVersion()?->getRef($this->em);
        if (null === $page) {
            throw new NotFoundHttpException('No page found for slug ' . $slug);
        }

        return $this->respond($request, $this->pageSerializer->serialize($nodeTranslation, $page, $locale));
    }

    #[Route('/menu/{locale}', name: 'hgabka_node_api_menu', options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function menu(Request $request, string $locale): JsonResponse
    {
        $this->assertLocale($request, $locale);

        $this->nodeMenu->setLocale($locale);
        $this->nodeMenu->setIncludeOffline(false);
        $this->nodeMenu->setIncludeHiddenFromNav(false);

        $items = [];
        foreach ($this->nodeMenu->getTopNodes() as $item) {
            $items[] = $this->normalizeMenuItem($item, $locale);
        }

        return $this->respond($request, ['locale' => $locale, 'items' => $items]);
    }

    /**
     * Every online page of every enabled locale, e.g. for generateStaticParams() / a sitemap.
     */
    #[Route('/nodes', name: 'hgabka_node_api_nodes', options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function nodes(Request $request): JsonResponse
    {
        $entries = [];
        $translations = $this->em->getRepository(NodeTranslation::class)->getOnlineNodeTranslationsQueryBuilder()->getQuery()->getResult();

        foreach ($translations as $translation) {
            if (!in_array($translation->getLang(), $this->hgabkaUtils->getAvailableLocales(), true) || !$this->isVisible($translation)) {
                continue;
            }

            $entries[] = [
                'id' => $translation->getNode()->getId(),
                'locale' => $translation->getLang(),
                'url' => $this->pageSerializer->normalizeUrl($translation->getUrl()),
                'title' => $translation->getTitle(),
                'updated' => $translation->getUpdated()?->format(DATE_ATOM),
            ];
        }

        usort($entries, static fn (array $a, array $b): int => [$a['locale'], $a['url']] <=> [$b['locale'], $b['url']]);

        return $this->respond($request, ['nodes' => $entries]);
    }

    /**
     * "?preview=<token>" (see PreviewLink::generateToken()): the draft or the offline page, for the editor of the
     * page. The token is the permission, and it only opens the page it was made for. Never cached.
     */
    private function preview(?NodeTranslation $nodeTranslation, string $token, string $locale, string $slug): JsonResponse
    {
        $parsed = $this->previewLink?->parseToken($token);
        // the same answer for everything that is wrong: it does not tell which pages exist
        if (null === $parsed || null === $nodeTranslation || $parsed['translation'] !== $nodeTranslation->getId() || $nodeTranslation->getNode()->isDeleted()) {
            throw new NotFoundHttpException('No page found for slug ' . $slug);
        }

        $nodeVersion = $nodeTranslation->getPublicNodeVersion();
        if (null !== $parsed['version']) {
            $nodeVersion = $this->em->getRepository(NodeVersion::class)->find($parsed['version']);
            // only versions of this page
            if (null !== $nodeVersion && $nodeVersion->getNodeTranslation()?->getId() !== $nodeTranslation->getId()) {
                $nodeVersion = null;
            }
        }

        $page = $nodeVersion?->getRef($this->em);
        if (null === $page) {
            throw new NotFoundHttpException('No page found for slug ' . $slug);
        }

        $response = new JsonResponse($this->pageSerializer->serialize($nodeTranslation, $page, $locale) + ['preview' => true]);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeMenuItem(NodeMenuItem $item, string $locale): array
    {
        $children = [];
        foreach ($item->getChildren(false) as $child) {
            if ($child->getOnline()) {
                $children[] = $this->normalizeMenuItem($child, $locale);
            }
        }

        return [
            'id' => $item->getNode()->getId(),
            'title' => $item->getTitle(),
            'url' => $this->pageSerializer->normalizeUrl($item->getUrl()),
            'type' => $this->pageSerializer->getType($item->getPage()),
            'children' => $children,
        ];
    }

    /**
     * The requested locale becomes the request locale, so translatable content and locale-aware services
     * (the same ones the Twig views use) answer in the language of the URL.
     */
    private function assertLocale(Request $request, string $locale): void
    {
        if (!in_array($locale, $this->hgabkaUtils->getAvailableLocales(), true)) {
            throw new NotFoundHttpException('Locale not enabled: ' . $locale);
        }

        $request->setLocale($locale);
    }

    private function isVisible(NodeTranslation $nodeTranslation): bool
    {
        $node = $nodeTranslation->getNode();

        return $nodeTranslation->isOnline()
            && !$node->isDeleted()
            && $this->authorizationChecker->isGranted(PermissionMap::PERMISSION_VIEW, $node);
    }

    /**
     * @param array<mixed> $data
     */
    private function respond(Request $request, array $data): JsonResponse
    {
        $response = new JsonResponse($data);

        // Same for everybody and never part of a session: cacheable, validated by ETag
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
        $response->setPublic();
        $response->setMaxAge($this->cacheMaxAge);
        $response->setEtag(md5((string) $response->getContent()));
        $response->isNotModified($request);

        return $response;
    }
}
