<?php

namespace Hgabka\NodeBundle\Helper;

use Doctrine\DBAL\Exception;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\NonUniqueResultException;
use Doctrine\ORM\QueryBuilder;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\PageInterface;
use Hgabka\NodeBundle\Entity\Pages\LinkPage;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Hgabka\UtilsBundle\Helper\Security\Acl\AclHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class NodeManager
{
    /** @var array<string, array<string, array<string, mixed>>> */
    protected array $nodeDataByInternalName = [];

    /** @var array<int|string, null|string> */
    protected array $urlsByNodeTranslation = [];

    /**
     * NodeManager constructor.
     */
    public function __construct(
        protected EntityManagerInterface $manager,
        protected RequestStack $requestStack,
        protected UrlGeneratorInterface $router,
        protected HgabkaUtils $hgabkaUtils,
        protected AclHelper $aclHelper,
        protected URLHelper $urlHelper,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getNodeDataByInternalName(string $internalName, ?string $locale = null): array
    {
        if (null === $locale) {
            $locale = $this->requestStack->getCurrentRequest()->getLocale();
        }

        if (!array_key_exists($internalName, $this->nodeDataByInternalName) || !array_key_exists($locale, $this->nodeDataByInternalName[$internalName])) {
            $nodes = $this
                ->manager
                ->getRepository(Node::class)
                ->getNodesByInternalName($internalName, $locale);

            if (!empty($nodes)) {
                $node = $nodes[0];
            } else {
                $node = null;
            }
            $this->nodeDataByInternalName[$internalName][$locale] = $this->getNodeDataByNode($node, $locale);
        }

        return $this->nodeDataByInternalName[$internalName][$locale];
    }

    /**
     * @return array<string, mixed>
     */
    public function getNodeDataByNode(?Node $node, ?string $locale = null): array
    {
        if (null === $locale) {
            $locale = $this->requestStack->getCurrentRequest()->getLocale();
        }

        if (empty($node)) {
            return [
                'node' => $node,
                'nodeTranslation' => null,
                'page' => null,
            ];
        }
        $nodeTrans = $node->getNodeTranslation($locale);

        return [
            'node' => $node,
            'nodeTranslation' => $nodeTrans,
            'page' => $nodeTrans ? $nodeTrans->getRef($this->manager) : null,
        ];
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws Exception
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function getUrlByInternalName(string $internalName, ?string $locale = null, array $parameters = [], bool $schemeRelative = false): string
    {
        $locale = $this->hgabkaUtils->getCurrentLocale($locale);

        $routeParameters = $this->getRouteParametersByInternalName($internalName, $locale, $parameters);

        if (is_string($routeParameters)) {
            return $routeParameters;
        }

        return $this->router->generate(
            '_slug',
            $routeParameters,
            $schemeRelative ? UrlGeneratorInterface::NETWORK_PATH : UrlGeneratorInterface::ABSOLUTE_URL,
        );
    }

    /**
     * @param string               $internalName Internal name of the node
     * @param array<string, mixed> $parameters   (optional) extra parameters
     * @param bool                 $relative     (optional) return relative path?
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws Exception
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function getPathByInternalName(string $internalName, ?string $locale = null, array $parameters = [], bool $relative = false): string
    {
        $locale = $this->hgabkaUtils->getCurrentLocale($locale);

        $routeParameters = $this->getRouteParametersByInternalName($internalName, $locale, $parameters);

        if (is_string($routeParameters)) {
            return $routeParameters;
        }

        return $this->router->generate(
            '_slug',
            $routeParameters,
            $relative ? UrlGeneratorInterface::RELATIVE_PATH : UrlGeneratorInterface::ABSOLUTE_PATH,
        );
    }

    /**
     * @param array<string, mixed> $parameters (optional) extra parameters
     * @param bool                 $relative   (optional) return relative path?
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws Exception
     */
    public function getPathByNodeTranslation(NodeTranslation $nodeTranslation, array $parameters = [], bool $relative = false): string
    {
        $routeParameters = $this->getRouteParametersByNodeTranslation($nodeTranslation, $parameters);
        if (is_string($routeParameters)) {
            return $routeParameters;
        }

        return $this->router->generate(
            '_slug',
            $routeParameters,
            $relative ? UrlGeneratorInterface::RELATIVE_PATH : UrlGeneratorInterface::ABSOLUTE_PATH,
        );
    }

    /**
     * @param array<string, mixed> $parameters (optional) extra parameters
     * @param bool                 $relative   (optional) return relative path?
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws Exception
     */
    public function getUrlByNodeTranslation(NodeTranslation $nodeTranslation, array $parameters = [], bool $relative = false): string
    {
        $routeParameters = $this->getRouteParametersByNodeTranslation($nodeTranslation, $parameters);
        if (is_string($routeParameters)) {
            return $routeParameters;
        }

        return $this->router->generate(
            '_slug',
            $routeParameters,
            $relative ? UrlGeneratorInterface::NETWORK_PATH : UrlGeneratorInterface::ABSOLUTE_URL,
        );
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function getNodeByInternalName(string $internalName, ?string $locale = null): ?Node
    {
        $locale = $this->hgabkaUtils->getCurrentLocale($locale);

        $nodes =
            $this
                ->manager
                ->getRepository(Node::class)
                ->getNodesByInternalName($internalName, $locale);
        if (!empty($nodes)) {
            return $nodes[0];
        }

        return null;
    }

    /**
     * Get the node translation object based on node id and language.
     *
     * @throws NonUniqueResultException
     */
    public function getNodeTranslationByNodeId(int $nodeId, string $lang): ?NodeTranslation
    {
        $repo = $this->manager->getRepository(NodeTranslation::class);

        return $repo->getNodeTranslationByNodeIdQueryBuilder($nodeId, $lang);
    }

    /**
     * @return null|object
     */
    public function getPageByNodeTranslation(NodeTranslation $nodeTranslation): mixed
    {
        return $nodeTranslation->getRef($this->manager);
    }

    public function getNodeFor(PageInterface $page): ?Node
    {
        return $this->manager->getRepository(Node::class)->getNodeFor($page);
    }

    public function getNodeTranslationFor(PageInterface $page): ?NodeTranslation
    {
        return $this->manager->getRepository(NodeTranslation::class)->getNodeTranslationFor($page);
    }

    /**
     * @param null|list<string>|string $refEntityName
     *
     * @throws InvalidArgumentException
     * @throws Exception
     *
     * @return Node[]
     */
    public function getChildrenByNodeId(int $nodeId, string $lang, string|array|null $refEntityName = null, bool $includeOffline = true): array
    {
        return $this
            ->manager
            ->getRepository(Node::class)
            ->getChildNodes($nodeId, $lang, PermissionMap::PERMISSION_VIEW, $this->aclHelper, false, false, null, $refEntityName, $includeOffline)
        ;
    }

    /**
     * @param null|list<string>|string $refEntityName
     *
     * @throws InvalidArgumentException
     * @throws Exception
     *
     * @return Node[]
     */
    public function getChildrenByRootNode(Node $rootNode, string $lang, string|array|null $refEntityName = null): array
    {
        return $this
            ->manager
            ->getRepository(Node::class)
            ->getChildNodes(false, $lang, PermissionMap::PERMISSION_VIEW, $this->aclHelper, false, false, $rootNode, $refEntityName)
        ;
    }

    /**
     * @param null|list<string>|string $refEntityName
     */
    public function getChildrenByRootNodeQueryBuilder(Node $rootNode, string $lang, string|array|null $refEntityName = null): QueryBuilder
    {
        return $this
            ->manager
            ->getRepository(Node::class)
            ->getChildNodesQueryBuilder(false, $lang, false, false, $rootNode, $refEntityName)
        ;
    }

    /**
     * @param array<string, mixed> $parameters (optional) extra parameters
     * @param bool                 $relative   (optional) return relative path?
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws NonUniqueResultException
     * @throws Exception
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function getPathByNode(Node $node, ?string $locale = null, array $parameters = [], bool $relative = false): ?string
    {
        $nodeTranslation = $this->getNodeTranslationByNodeId($node->getId(), $this->hgabkaUtils->getCurrentLocale($locale));

        if (!$nodeTranslation) {
            return null;
        }

        return $this->getPathByNodeTranslation($nodeTranslation, $parameters, $relative);
    }

    /**
     * @param array<string, mixed> $parameters (optional) extra parameters
     * @param bool                 $relative   (optional) return relative path?
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws NonUniqueResultException
     * @throws Exception
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function getUrlByNode(Node $node, ?string $locale = null, array $parameters = [], bool $relative = false): ?string
    {
        $nodeTranslation = $this->getNodeTranslationByNodeId($node->getId(), $this->hgabkaUtils->getCurrentLocale($locale));

        if (!$nodeTranslation) {
            return null;
        }

        return $this->getUrlByNodeTranslation($nodeTranslation, $parameters, $relative);
    }

    /**
     * @param array<string, mixed> $parameters (optional) extra parameters
     * @param bool                 $relative   (optional) return relative path?
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws Exception
     */
    public function getPathByPage(PageInterface $page, array $parameters = [], bool $relative = false): ?string
    {
        $nodeTranslation = $this->getNodeTranslationFor($page);

        if (!$nodeTranslation) {
            return null;
        }

        return $this->getPathByNodeTranslation($nodeTranslation, $parameters, $relative);
    }

    /**
     * @param array<string, mixed> $parameters (optional) extra parameters
     * @param bool                 $relative   (optional) return relative path?
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws Exception
     */
    public function getUrlByPage(PageInterface $page, array $parameters = [], bool $relative = false): ?string
    {
        $nodeTranslation = $this->getNodeTranslationFor($page);

        if (!$nodeTranslation) {
            return null;
        }

        return $this->getUrlByNodeTranslation($nodeTranslation, $parameters, $relative);
    }

    /**
     * @return list<Node>
     */
    public function getTreePathForPage(PageInterface $page, ?int $topLevel = null, bool $includeSelf = false): array
    {
        $node = $this->getNodeFor($page);

        if (!$node) {
            return [];
        }

        return $this->getTreePathForNode($node, $topLevel, $includeSelf);
    }

    /**
     * @return list<Node>
     */
    public function getTreePathForNode(Node $node, ?int $topLevel = null, bool $includeSelf = false): array
    {
        $parent = $node->getParent();
        $nodes = [];

        while ($parent && (null === $topLevel || (int) $parent->getLevel() >= $topLevel)) {
            array_unshift($nodes, $parent);
            $parent = $parent->getParent();
        }

        if ($includeSelf) {
            $nodes[] = $node;
        }

        return $nodes;
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @throws Exception
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     *
     * @return array<string, mixed>|string
     */
    protected function getRouteParametersByInternalName(string $internalName, string $locale, array $parameters = []): array|string
    {
        $url = '';
        $data = $this->getNodeDataByInternalName($internalName, $locale);
        /** @var null|NodeTranslation $translation */
        $translation = $data['nodeTranslation'] ?? null;

        if (null !== $translation) {
            $remoteUrl = $this->getRemoteUrl($translation);
            if (!empty($remoteUrl)) {
                return $remoteUrl;
            }

            $url = $translation->getUrl();
        }

        return array_merge(
            [
                'url' => $url,
                '_locale' => $locale,
            ],
            $parameters,
        );
    }

    /**
     * @throws Exception
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    protected function getRemoteUrl(NodeTranslation $translation): ?string
    {
        if (!array_key_exists($translation->getId(), $this->urlsByNodeTranslation)) {
            $version = $translation->getNodeVersion('public');
            if ($version && LinkPage::class === $version->getRefEntityName()) {
                /** @var LinkPage $ref */
                $ref = $translation->getRef($this->manager);
                if (!empty($ref->getRemoteUrl())) {
                    $this->urlsByNodeTranslation[$translation->getId()] = $this->urlHelper->replaceUrl($ref->getRemoteUrl());
                } else {
                    $this->urlsByNodeTranslation[$translation->getId()] = null;
                }
            } else {
                $this->urlsByNodeTranslation[$translation->getId()] = null;
            }
        }

        return $this->urlsByNodeTranslation[$translation->getId()];
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @throws Exception
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     *
     * @return array<string, mixed>|string
     */
    protected function getRouteParametersByNodeTranslation(NodeTranslation $nodeTranslation, array $parameters = []): array|string
    {
        $remoteUrl = $this->getRemoteUrl($nodeTranslation);

        if (!empty($remoteUrl)) {
            return $remoteUrl;
        }

        $url = $nodeTranslation->getUrl();

        return array_merge(
            [
                'url' => $url,
                '_locale' => $nodeTranslation->getLang(),
            ],
            $parameters,
        );
    }
}
