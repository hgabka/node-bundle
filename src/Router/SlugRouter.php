<?php

namespace Hgabka\NodeBundle\Router;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Controller\SlugController;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Repository\NodeTranslationRepository;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use LogicException;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

use function count;
use function in_array;

/**
 * The SlugRouter takes care of routing the paths for slugs. It should have the
 * lowest priority as it's a catch-all router that routes (almost) all requests
 * to the SlugController.
 */
class SlugRouter implements RouterInterface
{
    public const string STRATEGY_PREFIX = 'prefix';
    public const string STRATEGY_PREFIX_EXCEPT_DEFAULT = 'prefix_except_default';
    public const string STRATEGY_CUSTOM = 'custom';

    public static string $SLUG = '_slug';

    public static string $SLUG_PREVIEW = '_slug_preview';

    protected ?RequestContext $context = null;

    protected ?RouteCollection $routeCollection = null;

    protected ?UrlGenerator $urlGenerator = null;

    protected ?ContainerInterface $container = null;

    protected ?string $slugPattern = null;

    protected ?HgabkaUtils $hgabkaUtils = null;

    public function __construct(?ContainerInterface $container, HgabkaUtils $hgabkaUtils)
    {
        $this->container = $container;
        $this->slugPattern = "[a-zA-Z0-9\-_\/]*";
        $this->hgabkaUtils = $hgabkaUtils;
    }

    /**
     * @throws LogicException
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     * @throws MethodNotAllowedException
     * @throws ResourceNotFoundException
     *
     * @return array<string, mixed>
     */
    public function match(string $pathinfo): array
    {
        $urlMatcher = new UrlMatcher(
            $this->getRouteCollection(),
            $this->getContext()
        );
        $result = $urlMatcher->match($pathinfo);

        if (!empty($result)) {
            $nodeTranslation = $this->getNodeTranslation($result);
            if (null === $nodeTranslation) {
                throw new ResourceNotFoundException('No page found for slug ' . $pathinfo);
            }
            $result['_nodeTranslation'] = $nodeTranslation;
            if (!isset($result['_locale']) || $result['_locale'] !== $nodeTranslation->getLang()) {
                $result['_locale'] = $nodeTranslation->getLang();
            }
        }

        return $result;
    }

    /**
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function getContext(): RequestContext
    {
        if (!isset($this->context)) {
            /** @var Request $request */
            $request = $this->getMasterRequest();

            $this->context = new RequestContext();
            $this->context->fromRequest($request);
        }

        return $this->context;
    }

    public function setContext(RequestContext $context): void
    {
        $this->context = $context;
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @throws ParameterNotFoundException
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function generate(string $name, array $parameters = [], int $referenceType = UrlGeneratorInterface::ABSOLUTE_PATH): string
    {
        $strategy = $this->getRouteConfig()['strategy'];
        $prefixed = in_array($strategy, [self::STRATEGY_PREFIX, self::STRATEGY_PREFIX_EXCEPT_DEFAULT], true);
        if (self::STRATEGY_PREFIX_EXCEPT_DEFAULT === $strategy
            && ((isset($parameters['_locale']) && $parameters['_locale'] === $this->hgabkaUtils->getDefaultLocale())
                || !isset($parameters['_locale']) && $this->hgabkaUtils->getCurrentLocale() === $this->hgabkaUtils->getDefaultLocale())
        ) {
            $prefixed = false;
        }

        if (in_array($name, [self::$SLUG, self::$SLUG_PREVIEW], true) && count($this->hgabkaUtils->getAvailableLocales()) > 1 && $prefixed) {
            $lang = $parameters['_locale'] ?? $this->hgabkaUtils->getCurrentLocale();
            $name .= '_' . $lang;
        }
        $this->urlGenerator = new UrlGenerator(
            $this->getRouteCollection(),
            $this->getContext()
        );

        return $this->urlGenerator->generate($name, $parameters, $referenceType);
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function getRouteCollection(): RouteCollection
    {
        if (null === $this->routeCollection) {
            $strategy = $this->getRouteConfig()['strategy'];
            $prefixed = in_array($strategy, [self::STRATEGY_PREFIX, self::STRATEGY_PREFIX_EXCEPT_DEFAULT], true);
            $this->routeCollection = new RouteCollection();
            $allLocales = $this->hgabkaUtils->getAvailableLocales();
            if (count($allLocales) < 2 || !$prefixed) {
                $this->addPreviewRoute($allLocales[0] ?? null, false);
                $this->addSlugRoute($allLocales[0] ?? null, false);
            } else {
                foreach ($allLocales as $locale) {
                    if ($locale !== $this->hgabkaUtils->getDefaultLocale()) {
                        $this->addPreviewRoute($locale, $prefixed);
                        $this->addSlugRoute($locale, $prefixed);
                    }
                }
                $this->addPreviewRoute($this->hgabkaUtils->getDefaultLocale(), self::STRATEGY_PREFIX === $strategy);
                $this->addSlugRoute($this->hgabkaUtils->getDefaultLocale(), self::STRATEGY_PREFIX === $strategy);
            }
        }

        return $this->routeCollection;
    }

    /**
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    protected function getMasterRequest(): ?Request
    {
        $requestStack = $this->container?->get('request_stack');
        if (!$requestStack instanceof RequestStack) {
            return null;
        }

        return $requestStack->getMainRequest();
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    protected function addPreviewRoute(?string $locale = null, bool $addLocale = true): void
    {
        $routeParameters = $this->getPreviewRouteParameters($locale, $addLocale);
        $this->addRoute(self::$SLUG_PREVIEW . ($addLocale && $locale ? '_' . $locale : ''), $routeParameters);
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    protected function addSlugRoute(?string $locale = null, bool $addLocale = true): void
    {
        $routeParameters = $this->getSlugRouteParameters($locale, $addLocale);
        $this->addRoute(self::$SLUG . ($addLocale && $locale ? '_' . $locale : ''), $routeParameters);
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     *
     * @return array<string, mixed>
     */
    protected function getPreviewRouteParameters(?string $locale = null, bool $addLocale = false): array
    {
        return $this->buildRouteParameters('/preview' . $this->adjustPath($this->getRoutePattern()), true, $locale, $addLocale);
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     *
     * @return array<string, mixed>
     */
    protected function getSlugRouteParameters(?string $locale = null, bool $addLocale = false): array
    {
        return $this->buildRouteParameters($this->adjustPath($this->getRoutePattern()), false, $locale, $addLocale);
    }

    protected function adjustPath(string $path): string
    {
        return '/{_locale}' . str_replace('/{_locale}', '', $path);
    }

    /**
     * @throws ParameterNotFoundException
     *
     * @return array<string, mixed>
     */
    protected function getRouteConfig(): array
    {
        $config = $this->container?->getParameter('hgabka_node.route_config');

        return is_array($config) ? $config : [];
    }

    /**
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    protected function getRoutePattern(): string
    {
        $pattern = $this->getRouteConfig()['pattern'];
        if (isset($pattern[$this->hgabkaUtils->getCurrentLocale()])) {
            $slugPattern = $pattern[$this->hgabkaUtils->getCurrentLocale()];
        } else {
            $slugPattern = $pattern['default'];
        }

        return count($this->hgabkaUtils->getAvailableLocales()) < 2
            ? str_replace('/{_locale}', '', $slugPattern)
            : $slugPattern;
    }

    /**
     * @throws ParameterNotFoundException
     */
    protected function getDefaultLocale(): string
    {
        return $this->hgabkaUtils->getDefaultLocale();
    }

    protected function getSlugPattern(): string
    {
        return $this->slugPattern;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    protected function addRoute(string $name, array $parameters = []): void
    {
        $this->routeCollection->add(
            $name,
            new Route(
                $parameters['path'],
                $parameters['defaults'],
                $parameters['requirements']
            )
        );
    }

    /**
     * @param array<string, mixed> $matchResult
     *
     * @throws LogicException
     * @throws ServiceCircularReferenceException
     */
    protected function getNodeTranslation(array $matchResult): ?NodeTranslation
    {
        // The route matches, now check if it actually exists (needed for proper chain router chaining!)
        $nodeTranslationRepo = $this->getNodeTranslationRepository();

        // @var NodeTranslation $nodeTranslation
        $nodeTranslation = $nodeTranslationRepo->getNodeTranslationForUrl(
            $matchResult['url'],
            $matchResult['_locale']
        );

        return $nodeTranslation;
    }

    /**
     * @throws LogicException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    protected function getNodeTranslationRepository(): NodeTranslationRepository
    {
        $em = $this->container?->get('doctrine.orm.entity_manager');
        $nodeTranslationRepo = $em instanceof EntityManagerInterface ? $em->getRepository(NodeTranslation::class) : null;
        if (!$nodeTranslationRepo instanceof NodeTranslationRepository) {
            throw new LogicException('The slug router needs the ORM entity manager and the NodeTranslationRepository');
        }

        return $nodeTranslationRepo;
    }

    /**
     * @param list<string> $locales
     */
    protected function getEscapedLocales(array $locales): string
    {
        $escapedLocales = [];
        foreach ($locales as $locale) {
            $escapedLocales[] = str_replace('-', '\-', $locale);
        }

        return implode('|', $escapedLocales);
    }

    /**
     * @throws ParameterNotFoundException
     *
     * @return array<string, mixed>
     */
    private function buildRouteParameters(string $path, bool $preview, ?string $locale, bool $addLocale): array
    {
        if ($locale) {
            $path = $addLocale ? '/' . $locale . str_replace('/{_locale}', '', $path) : str_replace('/{_locale}', '', $path);
        }

        return [
            'path' => $path,
            'defaults' => [
                '_controller' => SlugController::class . '::slug',
                'preview' => $preview,
                'url' => '',
                '_locale' => $locale ?: $this->getDefaultLocale(),
            ],
            'requirements' => [
                'url' => $this->getSlugPattern(),
            ],
        ];
    }
}
