<?php

namespace Hgabka\NodeBundle\Controller;

use Collator;
use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Api\OpenApi\OpenApiBuilder;
use Hgabka\NodeBundle\Api\PageSerializer;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Helper\NodeMenu;
use Hgabka\NodeBundle\Helper\NodeMenuItem;
use Hgabka\NodeBundle\Helper\PreviewLink;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Polyfill\Intl\Icu\Exception\MethodArgumentValueNotImplementedException;

use function count;
use function in_array;
use function is_string;

use const DATE_ATOM;
use const FILTER_VALIDATE_INT;
use const PHP_INT_MAX;

/**
 * Read-only JSON API of the published page tree (for headless frontends).
 *
 * Opt-in: import "@HgabkaNodeBundle/Resources/config/routing_api.yaml" with the prefix you want (e.g. /api/v1).
 * Only online, non-deleted pages the anonymous user may VIEW are exposed; an unknown or disabled locale is a 404.
 */
readonly class ApiController
{
    public const int CHILDREN_DEFAULT_LIMIT = 20;

    public const int CHILDREN_MAX_LIMIT = 100;

    /** sort keys of the children list: the name of the field, a leading "-" reverses it */
    private const array CHILDREN_SORTS = ['weight', 'title', 'created', 'updated'];

    public function __construct(
        private EntityManagerInterface $em,
        private HgabkaUtils $hgabkaUtils,
        private PageSerializer $pageSerializer,
        private NodeMenu $nodeMenu,
        private AuthorizationCheckerInterface $authorizationChecker,
        private string $routeStrategy,
        private int $cacheMaxAge,
        private ?PreviewLink $previewLink = null,
        private ?OpenApiBuilder $openApiBuilder = null,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    #[Route('/locales', name: 'hgabka_node_api_locales', options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function locales(Request $request): JsonResponse
    {
        return $this->respond($request, [
            'default' => $this->hgabkaUtils->getDefaultLocale(),
            'enabled' => $this->hgabkaUtils->getAvailableLocales(),
            'strategy' => $this->routeStrategy,
        ]);
    }

    /**
     * @throws BadRequestException
     * @throws NotFoundHttpException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws \Exception
     */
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

    /**
     * @throws InvalidArgumentException
     * @throws NotFoundHttpException
     * @throws Exception
     */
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
     *
     * @throws InvalidArgumentException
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
     * The online, visible child pages of a page in a locale, e.g. the articles under a news page.
     *
     * Query: "type" (page types, comma separated), "sort" (weight, title, created, updated; "-" in front reverses),
     * "limit" (1-100, default 20), "offset", "expand=page" (adds the type specific data of every item).
     * The sort "weight" is the order of the page tree. The answer is {locale, parent, total, limit, offset, items}.
     *
     * @throws BadRequestException
     * @throws BadRequestHttpException
     * @throws MethodArgumentValueNotImplementedException
     * @throws NotFoundHttpException
     * @throws InvalidArgumentException
     */
    #[Route('/nodes/{id}/children/{locale}', name: 'hgabka_node_api_children', requirements: ['id' => '\d+'], options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function children(Request $request, int $id, string $locale): JsonResponse
    {
        $this->assertLocale($request, $locale);

        $limit = $this->intParameter($request, 'limit', self::CHILDREN_DEFAULT_LIMIT, 1, self::CHILDREN_MAX_LIMIT);
        $offset = $this->intParameter($request, 'offset', 0, 0, PHP_INT_MAX);
        $sort = (string) $request->query->get('sort', 'weight');
        $descending = str_starts_with($sort, '-');
        $sortField = ltrim($sort, '-');
        if (!in_array($sortField, self::CHILDREN_SORTS, true)) {
            throw new BadRequestHttpException('Unknown sort: ' . $sort);
        }

        $types = array_values(array_filter(explode(',', (string) $request->query->get('type', ''))));
        foreach ($types as $type) {
            if (1 !== preg_match('/^[a-z][a-z0-9_]*$/', $type)) {
                throw new BadRequestHttpException('Unknown type: ' . $type);
            }
        }

        $expand = array_filter(explode(',', (string) $request->query->get('expand', '')));
        if ([] !== array_diff($expand, ['page'])) {
            throw new BadRequestHttpException('Unknown expand: ' . implode(',', array_diff($expand, ['page'])));
        }

        // the same 404 for a missing, deleted, offline and hidden parent
        $parent = $this->em->getRepository(Node::class)->find($id);
        $parentTranslation = $parent?->isDeleted() ? null : $parent?->getNodeTranslation($locale);
        if (null === $parent || null === $parentTranslation || !$this->isVisible($parentTranslation)) {
            throw new NotFoundHttpException('No page found for id ' . $id);
        }

        $children = [];
        foreach ($this->em->getRepository(NodeTranslation::class)->getOnlineChildren($parent, $locale) as $translation) {
            if (!$this->isVisible($translation)) {
                continue;
            }

            $item = $this->pageSerializer->serializeSummary($translation, $locale);
            if ([] === $types || in_array($item['type'], $types, true)) {
                $children[] = [$translation, $item];
            }
        }

        if ('weight' !== $sortField) {
            // the titles by the rules of the language (á after a, not after z); without intl: case insensitive
            $collator = 'title' === $sortField && class_exists(Collator::class) ? new Collator($locale) : null;
            $compare = null === $collator
                ? static fn (mixed $a, mixed $b): int => is_string($a) && is_string($b) ? strcasecmp($a, $b) : $a <=> $b
                : static fn (mixed $a, mixed $b): int => (int) $collator->compare((string) $a, (string) $b);

            // stable: equal values stay in the order of the tree
            usort($children, static fn (array $a, array $b): int => $compare($a[1][$sortField], $b[1][$sortField]));
        }
        if ($descending) {
            $children = array_reverse($children);
        }

        $items = [];
        foreach (array_slice($children, $offset, $limit) as [$translation, $item]) {
            $page = in_array('page', $expand, true) ? $translation->getPublicNodeVersion()?->getRef($this->em) : null;
            $items[] = null === $page ? $item : $this->pageSerializer->serializeSummary($translation, $locale, $page);
        }

        return $this->respond($request, [
            'locale' => $locale,
            'parent' => $id,
            'total' => count($children),
            'limit' => $limit,
            'offset' => $offset,
            'items' => $items,
        ]);
    }

    /**
     * The description of this API (and of the other bundles that add to it) for code generators and documentation.
     *
     * @throws InvalidArgumentException
     * @throws NotFoundHttpException
     */
    #[Route('/openapi.json', name: 'hgabka_node_api_openapi', options: ['i18n' => false], defaults: ['_format' => 'json'], methods: ['GET'])]
    public function openApi(Request $request): JsonResponse
    {
        if (null === $this->openApiBuilder) {
            throw new NotFoundHttpException('No description');
        }

        return $this->respond($request, $this->openApiBuilder->build($request->getBaseUrl()));
    }

    /**
     * @throws BadRequestException
     * @throws BadRequestHttpException
     */
    private function intParameter(Request $request, string $name, int $default, int $min, int $max): int
    {
        if (!$request->query->has($name)) {
            return $default;
        }

        $value = filter_var($request->query->get($name), FILTER_VALIDATE_INT);
        if (false === $value || $value < $min || $value > $max) {
            throw new BadRequestHttpException(sprintf('Invalid %s: it must be an integer between %d and %d', $name, $min, $max));
        }

        return $value;
    }

    /**
     * "?preview=<token>" (see PreviewLink::generateToken()): the draft or the offline page, for the editor of the
     * page. The token is the permission, and it only opens the page it was made for. Never cached.
     *
     * @throws InvalidArgumentException
     * @throws NotFoundHttpException
     * @throws LogicException
     * @throws \Exception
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

        $response = new JsonResponse($this->pageSerializer->serialize($nodeTranslation, $page, $locale, true) + ['preview' => true]);
        $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     *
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
     *
     * @throws NotFoundHttpException
     * @throws ParameterNotFoundException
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
     *
     * @throws InvalidArgumentException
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
