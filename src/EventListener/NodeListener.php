<?php

namespace Hgabka\NodeBundle\EventListener;

use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Event\AdaptFormEvent;
use Hgabka\NodeBundle\Helper\FormWidgets\PermissionsFormWidget;
use Hgabka\UtilsBundle\Helper\FormWidgets\Tabs\Tab;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionAdmin;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMapInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

readonly class NodeListener
{
    /**
     * @param AuthorizationCheckerInterface $authorizationChecker The security context
     */
    public function __construct(
        private AuthorizationCheckerInterface $authorizationChecker,
        private PermissionAdmin $permissionAdmin,
        private PermissionMapInterface $permissionMap,
    ) {
    }

    public function adaptForm(AdaptFormEvent $event): void
    {
        if ($event->getPage() instanceof HasNodeInterface && !$event->getPage()->isStructureNode()) {
            if ($this->authorizationChecker->isGranted('ROLE_PERMISSIONMANAGER')) {
                $tabPane = $event->getTabPane();
                $tabPane->addTab(new Tab('hg_node.tab.permissions.title', new PermissionsFormWidget($event->getPage(), $event->getNode(), $this->permissionAdmin, $this->permissionMap)));
            }
        }
    }
}
