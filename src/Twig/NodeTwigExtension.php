<?php

namespace Hgabka\NodeBundle\Twig;

use Doctrine\DBAL\Exception;
use Doctrine\ORM\NonUniqueResultException;
use Hgabka\NodeBundle\Entity\AbstractPage;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\PageInterface;
use Hgabka\NodeBundle\Entity\StructureNode;
use Hgabka\NodeBundle\Helper\NodeManager;
use Hgabka\NodeBundle\Helper\NodeMenu;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use InvalidArgumentException;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Extension to fetch node / translation by page in Twig templates.
 */
class NodeTwigExtension extends AbstractExtension
{
    public function __construct(
        private NodeMenu $nodeMenu,
        private RequestStack $requestStack,
        protected HgabkaUtils $hgabkaUtils,
        private NodeManager $nodeManager,
    ) {
    }

    /**
     * Returns a list of functions to add to the existing list.
     *
     * @return list<TwigFunction> An array of functions
     */
    public function getFunctions(): array
    {
        return [
            new TwigFunction(
                'get_node_for',
                $this->getNodeFor(...),
            ),
            new TwigFunction(
                'get_node_translation_for',
                $this->getNodeTranslationFor(...),
            ),
            new TwigFunction(
                'get_node_by_internal_name',
                $this->getNodeByInternalName(...),
            ),
            new TwigFunction(
                'get_url_by_internal_name',
                $this->getUrlByInternalName(...),
            ),
            new TwigFunction(
                'get_path_by_internal_name',
                $this->getPathByInternalName(...),
            ),
            new TwigFunction(
                'get_url_by_node_translation',
                $this->getUrlByNodeTranslation(...),
            ),
            new TwigFunction(
                'get_path_by_node_translation',
                $this->getPathByNodeTranslation(...),
            ),
            new TwigFunction(
                'get_url_by_node',
                $this->getUrlByNode(...),
            ),
            new TwigFunction(
                'get_path_by_node',
                $this->getPathByNode(...),
            ),
            new TwigFunction(
                'get_url_by_page',
                $this->getUrlByPage(...),
            ),
            new TwigFunction(
                'get_path_by_page',
                $this->getPathByPage(...),
            ),
            new TwigFunction(
                'get_page_by_node_translation',
                $this->getPageByNodeTranslation(...),
            ),
            new TwigFunction(
                'get_node_menu',
                $this->getNodeMenu(...),
            ),
            new TwigFunction(
                'is_structure_node',
                $this->isStructureNode(...),
            ),
            new TwigFunction(
                'file_exists',
                $this->fileExists(...),
            ),
            new TwigFunction(
                'get_node_trans_by_node_id',
                $this->getNodeTranslationByNodeId(...),
            ),
            new TwigFunction(
                'get_children_by_node_id',
                $this->getChildrenByNodeId(...),
            ),
            new TwigFunction(
                'get_children_by_root_node',
                $this->getChildrenByRootNode(...),
            ),
            new TwigFunction(
                'get_page_title',
                $this->getPageTitle(...),
            ),
            new TwigFunction(
                'get_tree_path_for_page',
                $this->getTreePathForPage(...),
            ),
            new TwigFunction(
                'get_tree_path_for_node',
                $this->getTreePathForNode(...),
            ),
        ];
    }

    /**
     * Get the node translation object based on node id and language.
     *
     * @throws NonUniqueResultException
     */
    public function getNodeTranslationByNodeId(int $nodeId, string $lang): ?NodeTranslation
    {
        return $this->nodeManager->getNodeTranslationByNodeId($nodeId, $lang);
    }

    /**
     * @return null|object
     */
    public function getPageByNodeTranslation(NodeTranslation $nodeTranslation): mixed
    {
        return $this->nodeManager->getPageByNodeTranslation($nodeTranslation);
    }

    public function getNodeFor(PageInterface $page): ?Node
    {
        return $this->nodeManager->getNodeFor($page);
    }

    public function getNodeTranslationFor(PageInterface $page): ?NodeTranslation
    {
        return $this->nodeManager->getNodeTranslationFor($page);
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function getNodeByInternalName(string $internalName, ?string $locale = null): ?Node
    {
        return $this->nodeManager->getNodeByInternalName($internalName, $locale);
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
        return $this->nodeManager->getPathByInternalName($internalName, $locale, $parameters, $relative);
    }

    /**
     * @param string               $internalName   Internal name of the node
     * @param array<string, mixed> $parameters     (optional) extra parameters
     * @param bool                 $schemeRelative (optional) return relative scheme?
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
        return $this->nodeManager->getUrlByInternalName($internalName, $locale, $parameters, $schemeRelative);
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
        return $this->nodeManager->getPathByNodeTranslation($nodeTranslation, $parameters, $relative);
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
        return $this->nodeManager->getUrlByNodeTranslation($nodeTranslation, $parameters, $relative);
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
        return $this->nodeManager->getPathByNode($node, $locale, $parameters, $relative);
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
        return $this->nodeManager->getUrlByNode($node, $locale, $parameters, $relative);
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
        return $this->nodeManager->getPathByPage($page, $parameters, $relative);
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
        return $this->nodeManager->getUrlByPage($page, $parameters, $relative);
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     * @throws SessionNotFoundException
     */
    public function getNodeMenu(?string $locale = null, ?Node $node = null, bool $includeHiddenFromNav = false): NodeMenu
    {
        if (null === $locale) {
            $locale = $this->hgabkaUtils->getAdminLocale();
        }
        $request = $this->requestStack->getMainRequest();
        $isPreview = $request->attributes->has('preview') && true === $request->attributes->get('preview');
        $this->nodeMenu->setLocale($locale);
        $this->nodeMenu->setCurrentNode($node);
        $this->nodeMenu->setIncludeOffline($isPreview);
        $this->nodeMenu->setIncludeHiddenFromNav($includeHiddenFromNav);

        return $this->nodeMenu;
    }

    public function isStructureNode(mixed $page): bool
    {
        return $page instanceof StructureNode;
    }

    public function fileExists(string $filename): bool
    {
        return file_exists($filename);
    }

    /**
     * @throws InvalidArgumentException
     * @throws Exception
     *
     * @return Node[]
     */
    public function getChildrenByNodeId(int $nodeId, string $lang): array
    {
        return
            $this
                ->nodeManager
                ->getChildrenByNodeId($nodeId, $lang)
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
        return
            $this
                ->nodeManager
                ->getChildrenByRootNode($rootNode, $lang, $refEntityName)
        ;
    }

    public function getPageTitle(AbstractPage $page): ?string
    {
        $pageTitle = $page->getPageTitle();

        return empty($pageTitle) ? $page->getTitle() : $pageTitle;
    }

    /**
     * @return list<Node>
     */
    public function getTreePathForPage(PageInterface $page, ?int $topLevel = null, bool $includeSelf = false): array
    {
        return $this->nodeManager->getTreePathForPage($page, $topLevel, $includeSelf);
    }

    /**
     * @return list<Node>
     */
    public function getTreePathForNode(Node $node, ?int $topLevel = null, bool $includeSelf = false): array
    {
        return $this->nodeManager->getTreePathForNode($node, $topLevel, $includeSelf);
    }
}
