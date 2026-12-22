<?php

namespace Hgabka\NodeBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Entity\PageInterface;
use Hgabka\NodeBundle\Event\Events;
use Hgabka\NodeBundle\Event\SlugEvent;
use Hgabka\NodeBundle\Event\SlugSecurityEvent;
use Hgabka\NodeBundle\Helper\NodeMenu;
use Hgabka\NodeBundle\Helper\RenderContext;
use Hgabka\UtilsBundle\Helper\RequestHelper;
use LogicException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * This controller is for showing frontend pages based on slugs.
 */
class SlugController extends AbstractController
{
    /**
     * SlugController constructor.
     */
    public function __construct(
        protected readonly NodeMenu $nodeMenu,
        protected readonly EventDispatcherInterface $eventDispatcher,
        protected readonly ManagerRegistry $doctrine,
    ) {
    }

    /**
     * Handle the page requests.
     *
     * @throws NotFoundHttpException
     * @throws AccessDeniedException
     * @throws LogicException
     * @throws BadRequestException
     */
    public function slug(Request $request, ?string $url = null, bool $preview = false): Response
    {
        $em = $this->doctrine->getManager();
        if (!$em instanceof EntityManagerInterface) {
            throw new LogicException('The slug controller needs the ORM entity manager');
        }
        $locale = $request->getLocale();

        // @var NodeTranslation $nodeTranslation
        $nodeTranslation = $request->attributes->get('_nodeTranslation');

        // If no node translation -> 404
        if (!$nodeTranslation) {
            throw $this->createNotFoundException('No page found for slug ' . $url);
        }

        $entity = $this->getPageEntity(
            $request,
            $preview,
            $em,
            $nodeTranslation
        );
        $node = $nodeTranslation->getNode();

        $securityEvent = new SlugSecurityEvent();
        $securityEvent
            ->setNode($node)
            ->setEntity($entity)
            ->setRequest($request)
            ->setNodeTranslation($nodeTranslation);

        $nodeMenu = $this->nodeMenu;
        $nodeMenu->setLocale($locale);
        $nodeMenu->setCurrentNode($node);
        $nodeMenu->setIncludeOffline($preview);

        $eventDispatcher = $this->eventDispatcher;
        $eventDispatcher->dispatch($securityEvent, Events::SLUG_SECURITY);

        $params = [
            'nodetranslation' => $nodeTranslation,
            'slug' => $url,
            'page' => $entity,
            'resource' => $entity,
            'nodemenu' => $nodeMenu,
        ];

        if ($preview) {
            $params['isPreview'] = $preview;
        }
        // render page
        $renderContext = new RenderContext($params);

        if (method_exists($entity, 'getDefaultView')) {
            // @noinspection PhpUndefinedMethodInspection
            $renderContext->setView($entity->getDefaultView());
        }
        $preEvent = new SlugEvent(null, $renderContext);
        $eventDispatcher->dispatch($preEvent, Events::PRE_SLUG_ACTION);
        $renderContext = $preEvent->renderContext;

        if (!$entity instanceof PageInterface) {
            throw new LogicException(sprintf('%s does not implement %s: it cannot serve a request', $entity::class, PageInterface::class));
        }

        if (!$this->container instanceof ServiceLocator) {
            throw new LogicException('The controller container has to be a service locator');
        }

        $response = $entity->service($this->container, $request, $renderContext);

        $postEvent = new SlugEvent($response, $renderContext);
        $eventDispatcher->dispatch($postEvent, Events::POST_SLUG_ACTION);

        $response = $postEvent->response;
        $renderContext = $postEvent->renderContext;

        if ($response instanceof Response) {
            return $response;
        }

        $view = $renderContext->getView();
        if (empty($view)) {
            throw $this->createNotFoundException('No page found for slug ' . $url);
        }

        return $this->render($view, $renderContext->getArrayCopy());
    }

    /**
     * @throws NotFoundHttpException
     * @throws BadRequestException
     */
    private function getPageEntity(Request $request, bool $preview, EntityManagerInterface $em, NodeTranslation $nodeTranslation): HasNodeInterface
    {
        $entity = null;
        if ($preview) {
            $version = RequestHelper::get($request, 'version');
            if (!empty($version) && is_numeric($version)) {
                $nodeVersion = $em->getRepository(NodeVersion::class)->find($version);
                if (null !== $nodeVersion) {
                    $entity = $nodeVersion->getRef($em);
                }
            }
        }
        $entity ??= $nodeTranslation->getPublicNodeVersion()?->getRef($em);

        if (null === $entity) {
            throw $this->createNotFoundException('The page of the node translation does not exist');
        }

        return $entity;
    }
}
