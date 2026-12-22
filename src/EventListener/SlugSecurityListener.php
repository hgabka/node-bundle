<?php

namespace Hgabka\NodeBundle\EventListener;

use Doctrine\ORM\EntityManager;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Event\SlugSecurityEvent;
use Hgabka\NodeBundle\Helper\NodeMenu;
use Hgabka\NodeBundle\Helper\PreviewLink;
use Hgabka\UtilsBundle\Helper\RequestHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

class SlugSecurityListener
{
    protected ?EntityManager $em = null;

    public function __construct(
        EntityManager $entityManager,
        protected AuthorizationCheckerInterface $authorizationChecker,
        protected NodeMenu $nodeMenu,
        private readonly PreviewLink $previewLink,
    ) {
        $this->em = $entityManager;
    }

    /**
     * Perform basic security checks.
     *
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     * @throws BadRequestException
     */
    public function onSlugSecurityEvent(SlugSecurityEvent $event): void
    {
        $node = $event->getNode();
        $nodeTranslation = $event->getNodeTranslation();
        $request = $event->getRequest();

        if (false === $this->authorizationChecker->isGranted(PermissionMap::PERMISSION_VIEW, $node)) {
            throw new AccessDeniedException('You do not have sufficient rights to access this page.');
        }

        $isPreview = $request->attributes->get('preview');

        if ($isPreview) {
            $this->checkPreview($request, $nodeTranslation);
        }

        if (!$isPreview && !$nodeTranslation->isOnline()) {
            throw new NotFoundHttpException('The requested page is not online');
        }

        $nodeMenu = $this->nodeMenu;
        $nodeMenu->setLocale($nodeTranslation->getLang());
        $nodeMenu->setCurrentNode($node);
        $nodeMenu->setIncludeOffline($isPreview);

        $request->attributes->set('_nodeMenu', $nodeMenu);
    }

    /**
     * A preview shows drafts and offline pages: only with a signed link, and only versions of this page.
     *
     * @throws NotFoundHttpException
     * @throws BadRequestException
     */
    private function checkPreview(Request $request, NodeTranslation $nodeTranslation): void
    {
        if (!$this->previewLink->isValid($request)) {
            throw new NotFoundHttpException('The preview link is missing, wrong or expired');
        }

        $version = RequestHelper::get($request, 'version');
        if (empty($version) || !is_numeric($version)) {
            return;
        }

        $nodeVersion = $this->em?->getRepository(NodeVersion::class)->find($version);
        if (null === $nodeVersion || $nodeVersion->getNodeTranslation()?->getId() !== $nodeTranslation->getId()) {
            throw new NotFoundHttpException('The page has no such version');
        }
    }
}
