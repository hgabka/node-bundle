<?php

namespace Hgabka\NodeBundle\Helper\Menu;

use Doctrine\ORM\EntityManager;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Entity\QueuedNodeTranslationAction;
use Hgabka\NodeBundle\Event\ConfigureActionMenuEvent;
use Hgabka\NodeBundle\Event\Events;
use Hgabka\NodeBundle\Helper\PagesConfiguration;
use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use Knp\Menu\FactoryInterface;
use Knp\Menu\ItemInterface;
use Sonata\AdminBundle\Admin\AdminInterface;
use Sonata\AdminBundle\Admin\Pool;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

use function count;

class ActionsMenuBuilder
{
    /** @var null|AdminInterface<Node> */
    protected ?AdminInterface $nodeAdmin = null;

    private ?NodeVersion $activeNodeVersion = null;

    private ?bool $isEditableNode = true;

    /**
     * @param EntityManager                 $em                   The entity manager
     * @param EventDispatcherInterface      $dispatcher           The event dispatcher
     * @param AuthorizationCheckerInterface $authorizationChecker The security authorization checker
     */
    public function __construct(
        private FactoryInterface $factory,
        private EntityManager $em,
        private RouterInterface $router,
        private EventDispatcherInterface $dispatcher,
        private AuthorizationCheckerInterface $authorizationChecker,
        private PagesConfiguration $pagesConfiguration,
        protected Pool $adminPool,
        protected HgabkaUtils $utils,
        protected RequestStack $requestStack,
        private bool $showDuplicateWithChildren = false,
    ) {
        /** @var AdminInterface<Node> $nodeAdmin */
        $nodeAdmin = $adminPool->getAdminByAdminCode('hgabka_node.admin.node');
        $this->nodeAdmin = $nodeAdmin;
    }

    public function createSubActionsMenu(): ItemInterface
    {
        $activeNodeVersion = $this->getActiveNodeVersion();
        $menu = $this->factory->createItem('root');
        $menu->setChildrenAttribute('class', 'page-sub-actions');

        $utils = $this->utils;
        if (count($utils->getAvailableLocales()) > 1) {
            $menu->addChild(
                'subaction.langversions',
                [
                ],
            );
        }
        if (null !== $activeNodeVersion && $this->isEditableNode) {
            $menu->addChild(
                'subaction.versions',
                [
                    'linkAttributes' => [
                        'data-toggle' => 'modal',
                        'data-keyboard' => 'true',
                        'data-target' => '#versions',
                    ],
                ],
            );
        }

        $this->dispatcher->dispatch(
            new ConfigureActionMenuEvent(
                $this->factory,
                $menu,
                $activeNodeVersion,
            ),
            Events::CONFIGURE_SUB_ACTION_MENU,
        );

        return $menu;
    }

    public function createActionsMenu(): ItemInterface
    {
        $activeNodeVersion = $this->getActiveNodeVersion();

        $translations = $activeNodeVersion->getNodeTranslation()->getNode()->getNodeTranslations(true);
        $canRecopy = false;
        if ($this->nodeAdmin->hasAccess('copy')) {
            foreach ($translations as $translation) {
                if ($translation->getLang() !== $activeNodeVersion->getNodeTranslation()->getLang()) {
                    $canRecopy = true;
                }
            }
        }

        $menu = $this->factory->createItem('root');
        $menu->setChildrenAttribute(
            'class',
            'page-main-actions js-auto-collapse-buttons',
        );
        $menu->setChildrenAttribute(
            'data-visible-buttons',
            '3',
        );

        if (null === $activeNodeVersion) {
            $this->dispatcher->dispatch(
                new ConfigureActionMenuEvent(
                    $this->factory,
                    $menu,
                    $activeNodeVersion,
                ),
                Events::CONFIGURE_ACTION_MENU,
            );

            return $menu;
        }

        $activeNodeTranslation = $activeNodeVersion->getNodeTranslation();
        $node = $activeNodeTranslation->getNode();
        $queuedNodeTranslationAction = $this->em->getRepository(
            QueuedNodeTranslationAction::class,
        )->findOneBy(['nodeTranslation' => $activeNodeTranslation]);

        $isFirst = true;
        $canEdit = $this->authorizationChecker->isGranted(PermissionMap::PERMISSION_EDIT, $node) && $this->nodeAdmin->hasAccess('edit');
        $canPublish = $this->authorizationChecker->isGranted(PermissionMap::PERMISSION_PUBLISH, $node) && $this->nodeAdmin->hasAccess('publish');

        if ($activeNodeVersion->isDraft() && $this->isEditableNode) {
            if ($canEdit) {
                $menu->addChild(
                    'action.saveasdraft',
                    [
                        'linkAttributes' => [
                            'type' => 'submit',
                            'class' => 'js-save-btn btn btn--raise-on-hover btn-primary',
                            'value' => 'save',
                            'name' => 'save',
                        ],
                        'extras' => ['renderType' => 'button'],
                    ],
                );
                if ($canRecopy) {
                    $menu->addChild(
                        'action.recopyfromlanguage',
                        [
                            'linkAttributes' => [
                                'class' => 'btn btn-default btn--raise-on-hover',
                                'data-toggle' => 'modal',
                                'data-keyboard' => 'true',
                                'data-target' => '#recopy',
                            ],
                        ],
                    );
                }
                $isFirst = false;
            }

            $previewParams = [
                'url' => $activeNodeTranslation->getUrl(),
                'version' => $activeNodeVersion->getId(),
            ];

            if (count($this->utils->getAvailableLocales()) > 1) {
                $previewParams['_locale'] = $activeNodeTranslation->getLang();
            }

            $menu->addChild(
                'action.preview',
                [
                    'uri' => $this->router->generate(
                        '_slug_preview',
                        $previewParams,
                    ),
                    'linkAttributes' => [
                        'target' => '_blank',
                        'class' => 'btn btn-default btn--raise-on-hover',
                    ],
                ],
            );

            if (empty($queuedNodeTranslationAction) && $canPublish) {
                $menu->addChild(
                    'action.publish',
                    [
                        'linkAttributes' => [
                            'data-toggle' => 'modal',
                            'data-target' => '#pub',
                            'class' => 'btn btn--raise-on-hover' . ($isFirst ? ' btn-primary btn-save' : ' btn-default'),
                        ],
                    ],
                );
            }
        } else {
            if ($canEdit && $canPublish) {
                $menu->addChild(
                    'action.save',
                    [
                        'linkAttributes' => [
                            'type' => 'submit',
                            'class' => 'js-save-btn btn btn--raise-on-hover btn-primary',
                            'value' => 'save',
                            'name' => 'save',
                        ],
                        'extras' => ['renderType' => 'button'],
                    ],
                );
                $isFirst = false;
            }

            if ($this->isEditableNode) {
                $previewParams = [
                    'url' => $activeNodeTranslation->getUrl(),
                ];

                if (count($this->utils->getAvailableLocales()) > 1) {
                    $previewParams['_locale'] = $activeNodeTranslation->getLang();
                }

                $menu->addChild(
                    'action.preview',
                    [
                        'uri' => $this->router->generate(
                            '_slug_preview',
                            $previewParams,
                        ),
                        'linkAttributes' => [
                            'target' => '_blank',
                            'class' => 'btn btn-default btn--raise-on-hover',
                        ],
                    ],
                );

                if (empty($queuedNodeTranslationAction)
                    && $activeNodeTranslation->isOnline()
                    && $this->authorizationChecker->isGranted(
                        PermissionMap::PERMISSION_UNPUBLISH,
                        $node,
                    )
                    && $this->nodeAdmin->hasAccess('unpublish')
                ) {
                    $menu->addChild(
                        'action.unpublish',
                        [
                            'linkAttributes' => [
                                'class' => 'btn btn-default btn--raise-on-hover',
                                'data-toggle' => 'modal',
                                'data-keyboard' => 'true',
                                'data-target' => '#unpub',
                            ],
                        ],
                    );
                } elseif (empty($queuedNodeTranslationAction)
                    && !$activeNodeTranslation->isOnline()
                    && $canPublish
                ) {
                    $menu->addChild(
                        'action.publish',
                        [
                            'linkAttributes' => [
                                'class' => 'btn btn-default btn--raise-on-hover',
                                'data-toggle' => 'modal',
                                'data-keyboard' => 'true',
                                'data-target' => '#pub',
                            ],
                        ],
                    );
                }

                if ($canEdit) {
                    $menu->addChild(
                        'action.saveasdraft',
                        [
                            'linkAttributes' => [
                                'type' => 'submit',
                                'class' => 'btn btn--raise-on-hover' . ($isFirst ? ' btn-primary btn-save' : ' btn-default'),
                                'value' => 'saveasdraft',
                                'name' => 'saveasdraft',
                            ],
                            'extras' => ['renderType' => 'button'],
                        ],
                    );
                    if ($canRecopy) {
                        $menu->addChild(
                            'action.recopyfromlanguage',
                            [
                                'linkAttributes' => [
                                    'class' => 'btn btn-default btn--raise-on-hover',
                                    'data-toggle' => 'modal',
                                    'data-keyboard' => 'true',
                                    'data-target' => '#recopy',
                                ],
                            ],
                        );
                    }
                }
            }
        }

        if ($this->pagesConfiguration->getPossibleChildTypes(
            $node->getRefEntityName(),
        )
            && $this->nodeAdmin->hasAccess('create')
        ) {
            $menu->addChild(
                'action.addsubpage',
                [
                    'linkAttributes' => [
                        'type' => 'button',
                        'class' => 'btn btn-default btn--raise-on-hover',
                        'data-toggle' => 'modal',
                        'data-keyboard' => 'true',
                        'data-target' => '#add-subpage-modal',
                    ],
                    'extras' => ['renderType' => 'button'],
                ],
            );
        }

        if (null !== $node->getParent() && $canEdit && $this->nodeAdmin->hasAccess('duplicate')) {
            $menu->addChild(
                'action.duplicate',
                [
                    'linkAttributes' => [
                        'type' => 'button',
                        'class' => 'btn btn-default btn--raise-on-hover',
                        'data-toggle' => 'modal',
                        'data-keyboard' => 'true',
                        'data-target' => '#duplicate-page-modal',
                    ],
                    'extras' => ['renderType' => 'button'],
                ],
            );

            if ($this->showDuplicateWithChildren && !$node->getChildren()->isEmpty()) {
                $menu->addChild(
                    'action.duplicate_with_children',
                    [
                        'linkAttributes' => [
                            'type' => 'button',
                            'class' => 'btn btn-default btn--raise-on-hover',
                            'data-toggle' => 'modal',
                            'data-keyboard' => 'true',
                            'data-target' => '#duplicate-with-children-page-modal',
                        ],
                        'extras' => ['renderType' => 'button'],
                    ],
                );
            }
        }

        if ((null !== $node->getParent() || $node->getChildren()->isEmpty())
            && $this->authorizationChecker->isGranted(
                PermissionMap::PERMISSION_DELETE,
                $node,
            )
            && $this->nodeAdmin->hasAccess('delete')
            && (empty($node->getInternalName()) || $this->authorizationChecker->isGranted('ROLE_SUPER_ADMIN'))
        ) {
            $menu->addChild(
                'action.delete',
                [
                    'linkAttributes' => [
                        'type' => 'button',
                        'class' => 'btn btn-default btn--raise-on-hover',
                        'onClick' => 'oldEdited = isEdited; isEdited=false',
                        'data-toggle' => 'modal',
                        'data-keyboard' => 'true',
                        'data-target' => '#delete-page-modal',
                    ],
                    'extras' => ['renderType' => 'button'],
                ],
            );
        }

        $this->dispatcher->dispatch(
            new ConfigureActionMenuEvent(
                $this->factory,
                $menu,
                $activeNodeVersion,
            ),
            Events::CONFIGURE_ACTION_MENU,
        );

        return $menu;
    }

    public function createTopActionsMenu(): ItemInterface
    {
        $menu = $this->createActionsMenu();
        $menu->setChildrenAttribute('id', 'page-main-actions-top');
        $menu->setChildrenAttribute(
            'class',
            'page-main-actions page-main-actions--top',
        );

        return $menu;
    }

    public function createHomeActionsMenu(): ItemInterface
    {
        $menu = $this->factory->createItem('root');
        $menu->setChildrenAttribute(
            'class',
            'page-main-actions js-auto-collapse-buttons',
        );
        $menu->addChild(
            'action.addhomepage',
            [
                'linkAttributes' => [
                    'type' => 'button',
                    'class' => 'btn btn-default btn--raise-on-hover',
                    'data-toggle' => 'modal',
                    'data-keyboard' => 'true',
                    'data-target' => '#add-homepage-modal',
                ],
                'extras' => ['renderType' => 'button'],
            ],
        );

        return $menu;
    }

    public function createTopHomeActionsMenu(): ItemInterface
    {
        $menu = $this->createHomeActionsMenu();
        $menu->setChildrenAttribute('id', 'page-main-actions-top');
        $menu->setChildrenAttribute(
            'class',
            'page-main-actions page-main-actions--top',
        );

        return $menu;
    }

    /**
     * Set activeNodeVersion.
     */
    public function setActiveNodeVersion(NodeVersion $activeNodeVersion): static
    {
        $this->activeNodeVersion = $activeNodeVersion;

        return $this;
    }

    /**
     * Get activeNodeVersion.
     */
    public function getActiveNodeVersion(): ?NodeVersion
    {
        return $this->activeNodeVersion;
    }

    public function setEditableNode(?bool $value): void
    {
        $this->isEditableNode = $value;
    }
}
