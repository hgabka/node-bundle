<?php

namespace Hgabka\NodeBundle\EventListener;

use Doctrine\ORM\EntityManager;
use Exception;
use Hgabka\NodeBundle\Controller\SlugActionInterface;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Event\Events;
use Hgabka\NodeBundle\Event\SlugSecurityEvent;
use Symfony\Component\HttpKernel\Controller\ControllerResolverInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

readonly class SlugListener
{
    /**
     * SlugListener constructor.
     */
    public function __construct(
        protected EntityManager $em,
        protected ControllerResolverInterface $resolver,
        protected EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * @throws Exception
     */
    public function onKernelController(ControllerEvent $event): void
    {
        $request = $event->getRequest();

        // Check if the event has a nodeTranslation, if not this method can be skipped
        if (!$request->attributes->has('_nodeTranslation')) {
            return;
        }

        $nodeTranslation = $request->attributes->get('_nodeTranslation');
        if (!$nodeTranslation instanceof NodeTranslation) {
            throw new Exception('Invalid _nodeTranslation value found in request attributes');
        }
        $entity = $nodeTranslation->getRef($this->em);

        // If the entity is an instance of the SlugActionInterface, change the controller
        if ($entity instanceof SlugActionInterface) {
            $request->attributes->set('_entity', $entity);

            // Do security check by firing an event that gets handled by the SlugSecurityListener
            $securityEvent = new SlugSecurityEvent();
            $securityEvent
                ->setNode($nodeTranslation->getNode())
                ->setEntity($entity)
                ->setRequest($request)
                ->setNodeTranslation($nodeTranslation);

            $this->eventDispatcher->dispatch($securityEvent, Events::SLUG_SECURITY);

            // Set the right controller
            $request->attributes->set('_controller', $entity->getControllerAction());
            $controller = $this->resolver->getController($request);
            if (false !== $controller) {
                $event->setController($controller);
            }
        }
    }
}
