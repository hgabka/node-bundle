<?php

namespace Hgabka\NodeBundle\EventListener;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Helper\PagesConfiguration;
use Hgabka\NodeBundle\Router\SlugRouter;
use Hgabka\SettingsBundle\Entity\Redirect;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Keeps the old address of a public page working: when its URL changes (a new slug or a new parent, its
 * subpages too) a permanent redirect is created in the settings bundle.
 *
 * The redirects come before the pages, so an automatic one is removed as soon as a page lives at its origin.
 * Redirects made or edited by an editor are never touched.
 */
class RedirectListener implements ResetInterface
{
    /** @var array<int, array{NodeTranslation, ?string}> the translation and its URL before the change */
    private array $changes = [];

    public function __construct(
        private readonly SlugRouter $slugRouter,
        private readonly PagesConfiguration $pagesConfiguration,
        private readonly bool $enabled = true,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $uow = $args->getObjectManager()->getUnitOfWork();

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof NodeTranslation) {
                $this->changes[spl_object_id($entity)] ??= [$entity, null];
            }
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if (!$entity instanceof NodeTranslation) {
                continue;
            }

            $changeSet = $uow->getEntityChangeSet($entity);
            if (isset($changeSet['url']) || isset($changeSet['online'])) {
                $this->changes[spl_object_id($entity)] ??= [$entity, isset($changeSet['url']) ? $changeSet['url'][0] : $entity->getUrl()];
            }
        }
    }

    /**
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function postFlush(PostFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        // emptied first: saving the redirects flushes again
        [$changes, $this->changes] = [$this->changes, []];

        if (!$this->enabled || [] === $changes || !$this->isAvailable($em)) {
            return;
        }

        $changed = false;
        foreach ($changes as [$translation, $oldUrl]) {
            if ($this->isPublic($translation)) {
                $changed = $this->update($em, $translation, $oldUrl) || $changed;
            }
        }

        if ($changed) {
            $em->flush();
        }
    }

    public function reset(): void
    {
        $this->changes = [];
    }

    /**
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    private function update(EntityManagerInterface $em, NodeTranslation $translation, ?string $oldUrl): bool
    {
        $repository = $em->getRepository(Redirect::class);
        $new = $this->path($translation->getLang(), (string) $translation->getUrl());
        $changed = false;

        // a page lives here now
        foreach ($repository->findBy(['origin' => $new, 'automatic' => true]) as $redirect) {
            $em->remove($redirect);
            $changed = true;
        }

        // without an old URL there is nothing to keep, and the root is never redirected
        if (null === $oldUrl || '' === $oldUrl || $oldUrl === (string) $translation->getUrl()) {
            return $changed;
        }

        $old = $this->path($translation->getLang(), $oldUrl);

        // no chains: what led to the old address leads to the new one
        foreach ($repository->findBy(['target' => $old, 'automatic' => true]) as $redirect) {
            if ($redirect->getOrigin() !== $new) {
                $redirect->setTarget($new);
                $changed = true;
            }
        }

        $existing = $repository->findOneBy(['origin' => $old]);
        if (null === $existing) {
            $em->persist(
                new Redirect()
                    ->setOrigin($old)
                    ->setTarget($new)
                    ->setPermanent(true)
                    ->setAutomatic(true),
            );

            return true;
        }

        if ($existing->isAutomatic()) {
            $existing->setTarget($new);

            return true;
        }

        return $changed;
    }

    private function isPublic(NodeTranslation $translation): bool
    {
        $node = $translation->getNode();

        return $translation->isOnline()
            && null !== $node
            && !$node->isDeleted()
            && !$this->pagesConfiguration->isStructureNode($node->getRefEntityName());
    }

    /**
     * The path of the page as the slug router knows it, without a request (it works from the console too).
     *
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    private function path(string $locale, string $url): string
    {
        $routes = $this->slugRouter->getRouteCollection();
        $name = null === $routes->get(SlugRouter::$SLUG . '_' . $locale) ? SlugRouter::$SLUG : SlugRouter::$SLUG . '_' . $locale;

        return rawurldecode(new UrlGenerator($routes, new RequestContext())->generate($name, ['url' => $url]));
    }

    /**
     * The settings bundle is optional (older versions without the "automatic" field are a composer conflict).
     */
    private function isAvailable(EntityManagerInterface $em): bool
    {
        return class_exists(Redirect::class)
            && !$em->getMetadataFactory()->isTransient(Redirect::class);
    }
}
