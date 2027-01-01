<?php

namespace Hgabka\NodeBundle\Controller;

use DateMalformedStringException;
use DateTimeImmutable;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Exception\ORMException;
use Doctrine\ORM\ORMInvalidArgumentException;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\NodeBundle\Admin\NodeAdmin;
use Hgabka\NodeBundle\AdminList\NodeAdminListConfigurator;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\HideSidebarInNodeEditInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Entity\NodeVersion;
use Hgabka\NodeBundle\Entity\QueuedNodeTranslationAction;
use Hgabka\NodeBundle\Event\AdaptFormEvent;
use Hgabka\NodeBundle\Event\CopyPageTranslationNodeEvent;
use Hgabka\NodeBundle\Event\Events;
use Hgabka\NodeBundle\Event\NodeEvent;
use Hgabka\NodeBundle\Event\RecopyPageTranslationNodeEvent;
use Hgabka\NodeBundle\Event\RevertNodeAction;
use Hgabka\NodeBundle\Form\NodeMenuTabAdminType;
use Hgabka\NodeBundle\Form\NodeMenuTabTranslationAdminType;
use Hgabka\NodeBundle\Helper\Menu\ActionsMenuBuilder;
use Hgabka\NodeBundle\Helper\NodeAdmin\NodeAdminPublisher;
use Hgabka\NodeBundle\Helper\NodeAdmin\NodeVersionLockHelper;
use Hgabka\NodeBundle\Helper\PageCloningHelper;
use Hgabka\NodeBundle\Helper\Services\ACLPermissionCreatorService;
use Hgabka\NodeBundle\Repository\NodeVersionRepository;
use Hgabka\UtilsBundle\AdminList\AdminListFactory;
use Hgabka\UtilsBundle\FlashMessages\FlashTypes;
use Hgabka\UtilsBundle\Helper\ClassLookup;
use Hgabka\UtilsBundle\Helper\CloneHelper;
use Hgabka\UtilsBundle\Helper\DateFormats;
use Hgabka\UtilsBundle\Helper\FormWidgets\FormWidget;
use Hgabka\UtilsBundle\Helper\FormWidgets\Tabs\Tab;
use Hgabka\UtilsBundle\Helper\FormWidgets\Tabs\TabPane;
use Hgabka\UtilsBundle\Helper\RequestHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\AclHelper;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\PermissionMap;
use InvalidArgumentException;
use LogicException;
use Psr\Container\ContainerExceptionInterface;
use Sonata\AdminBundle\Controller\CRUDController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Acl\Exception\AclAlreadyExistsException;
use Symfony\Component\Security\Acl\Exception\AclNotFoundException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

use function is_string;

/**
 * NodeAdminController.
 */
/**
 * @extends CRUDController<Node>
 */
class NodeAdminController extends CRUDController
{
    protected ?EntityManager $em = null;

    /**
     * @var string
     */
    protected $locale;

    protected ?UserInterface $user = null;

    public function __construct(
        protected AclHelper $aclHelper,
        protected Security $security,
        protected AdminListFactory $adminListFactory,
        protected EventDispatcherInterface $eventDispatcher,
        protected ActionsMenuBuilder $actionsMenuBuilder,
        protected NodeVersionLockHelper $nodeVersionLockHelper,
        protected NodeAdminPublisher $nodeAdminPublisher,
        protected CloneHelper $cloneHelper,
        protected ManagerRegistry $doctrine,
        protected TranslatorInterface $translator,
        protected RequestStack $requestStack,
        protected UrlGeneratorInterface $router,
        protected PageCloningHelper $pageCloningHelper,
    ) {
    }

    /**
     * @throws LogicException
     */
    public function listAction(Request $request): Response
    {
        $this->admin->checkAccess('list');
        $preResponse = $this->preList($request);
        if (null !== $preResponse) {
            return $preResponse;
        }

        $this->init($request);

        if (!$this->admin instanceof NodeAdmin) {
            throw new LogicException('The node admin controller belongs to the node admin');
        }

        $nodeAdminListConfigurator = new NodeAdminListConfigurator(
            $this->em,
            $this->aclHelper,
            $this->locale,
            PermissionMap::PERMISSION_VIEW,
            $this->security,
            $this->admin,
        );

        $acl = $this->security;
        $itemRoute = static function (NodeTranslation $item) use ($acl) {
            if ($acl->isGranted(PermissionMap::PERMISSION_VIEW, $item->getNode())) {
                return [
                    'path' => 'HgabkaNodeBundle_preview',
                    'params' => ['id' => $item->getId()],
                ];
            }
        };
        $nodeAdminListConfigurator->addSimpleItemAction('Preview', $itemRoute, 'eye');

        $nodeAdminListConfigurator->setShowAddHomepage($this->getParameter('hgabka_node.show_add_homepage') && $this->isGranted('ROLE_SUPER_ADMIN'));

        $adminlist = $this->adminListFactory->createList($nodeAdminListConfigurator);
        $adminlist->bindRequest($request);

        return $this->render('@HgabkaNode/Admin/list.html.twig', [
            'adminlist' => $adminlist,
        ]);
    }

    /**
     * @throws AccessDeniedException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws BadRequestException
     */
    #[Route(
        '/{id}/copyfromotherlanguage',
        name: 'HgabkaNodeBundle_nodes_copyfromotherlanguage',
        requirements: ['id' => '\d+'],
        methods: ['GET'],
    )]
    public function copyFromOtherLanguageAction(Request $request, int $id): Response
    {
        $this->init($request);
        // @var Node $node
        $this->admin->checkAccess('copy');
        $node = $this->em->getRepository(Node::class)->find($id);

        $this->denyAccessUnlessGranted(PermissionMap::PERMISSION_EDIT, $node);

        $originalLanguage = RequestHelper::get($request, 'originallanguage');
        $otherLanguageNodeTranslation = $node->getNodeTranslation($originalLanguage, true);
        $otherLanguageNodeNodeVersion = $otherLanguageNodeTranslation->getPublicNodeVersion();
        $otherLanguagePage = $otherLanguageNodeNodeVersion->getRef($this->em);
        $myLanguagePage = $this->cloneAndSave($otherLanguagePage);

        // @var NodeTranslation $nodeTranslation
        $nodeTranslation = $this->em->getRepository(NodeTranslation::class)
                                    ->createNodeTranslationFor($myLanguagePage, $this->locale, $node, $this->user);
        $nodeVersion = $nodeTranslation->getPublicNodeVersion();

        $this->eventDispatcher->dispatch(
            new CopyPageTranslationNodeEvent(
                $node,
                $nodeTranslation,
                $nodeVersion,
                $myLanguagePage,
                $otherLanguageNodeTranslation,
                $otherLanguageNodeNodeVersion,
                $otherLanguagePage,
                $originalLanguage,
            ),
            Events::COPY_PAGE_TRANSLATION,
        );

        return $this->redirect($this->generateUrl('HgabkaNodeBundle_nodes_edit', ['id' => $id]));
    }

    /**
     * @throws AccessDeniedException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws BadRequestException
     */
    #[Route(
        '/{id}/recopyfromotherlanguage',
        name: 'HgabkaNodeBundle_nodes_recopyfromotherlanguage',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    public function recopyFromOtherLanguageAction(Request $request, int $id): Response
    {
        $this->init($request);

        $this->admin->checkAccess('copy');
        // @var Node $node
        $node = $this->em->getRepository(Node::class)->find($id);

        $this->denyAccessUnlessGranted(PermissionMap::PERMISSION_EDIT, $node);

        $otherLanguageNodeTranslation = $this->em->getRepository(NodeTranslation::class)->find(RequestHelper::get($request, 'source'));
        // the "translate again" window sends "latest": the newest version, an unpublished draft too, not only the public one
        $otherLanguageNodeNodeVersion = $otherLanguageNodeTranslation->getPublicNodeVersion();
        if (RequestHelper::get($request, 'latest')) {
            // the versions are ordered by creation: the last one is the newest, whatever its type
            $newest = $otherLanguageNodeTranslation->getNodeVersions()->last();
            $otherLanguageNodeNodeVersion = $newest instanceof NodeVersion ? $newest : $otherLanguageNodeNodeVersion;
        }
        $otherLanguagePage = $otherLanguageNodeNodeVersion->getRef($this->em);
        $myLanguagePage = $this->cloneAndSave($otherLanguagePage);

        // @var NodeTranslation $nodeTranslation
        $nodeTranslation = $this->em->getRepository(NodeTranslation::class)
                                    ->addDraftNodeVersionFor($myLanguagePage, $this->locale, $node, $this->user);
        $nodeVersion = $nodeTranslation->getPublicNodeVersion();

        $this->eventDispatcher->dispatch(
            new RecopyPageTranslationNodeEvent(
                $node,
                $nodeTranslation,
                $nodeVersion,
                $myLanguagePage,
                $otherLanguageNodeTranslation,
                $otherLanguageNodeNodeVersion,
                $otherLanguagePage,
                $otherLanguageNodeTranslation->getLang(),
            ),
            Events::RECOPY_PAGE_TRANSLATION,
        );

        return $this->redirect($this->generateUrl('HgabkaNodeBundle_nodes_edit', ['id' => $id, 'subaction' => NodeVersion::DRAFT_VERSION]));
    }

    /**
     * @throws AccessDeniedException
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws UniqueConstraintViolationException
     * @throws LogicException
     */
    #[Route(
        '/{id}/createemptypage',
        name: 'HgabkaNodeBundle_nodes_createemptypage',
        requirements: ['id' => '\d+'],
        methods: ['GET'],
    )]
    public function createEmptyPageAction(Request $request, int $id): Response
    {
        $this->init($request);
        // @var Node $node
        $this->admin->checkAccess('create');
        $node = $this->em->getRepository(Node::class)->find($id);

        $this->denyAccessUnlessGranted(PermissionMap::PERMISSION_EDIT, $node);

        $entityName = $node->getRefEntityName();
        // @var HasNodeInterface $myLanguagePage
        $myLanguagePage = new $entityName();
        $myLanguagePage->setTitle('New page');

        $this->em->persist($myLanguagePage);
        $this->em->flush();
        // @var NodeTranslation $nodeTranslation
        $nodeTranslation = $this->em->getRepository(NodeTranslation::class)
                                    ->createNodeTranslationFor($myLanguagePage, $this->locale, $node, $this->user);
        $nodeVersion = $nodeTranslation->getPublicNodeVersion();

        $this->eventDispatcher->dispatch(
            new NodeEvent($node, $nodeTranslation, $nodeVersion, $myLanguagePage),
            Events::ADD_EMPTY_PAGE_TRANSLATION,
        );

        return $this->redirect($this->generateUrl('HgabkaNodeBundle_nodes_edit', ['id' => $id]));
    }

    /**
     * @throws AccessDeniedException
     * @throws DateMalformedStringException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws BadRequestException
     */
    #[Route(
        '/{id}/publish',
        name: 'HgabkaNodeBundle_nodes_publish',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST'],
    )]
    public function publishAction(Request $request, int $id): Response
    {
        $this->init($request);
        $this->admin->checkAccess('publish');
        // @var Node $node
        $node = $this->em->getRepository(Node::class)->find($id);

        $nodeTranslation = $node->getNodeTranslation($this->locale, true);
        $request = $this->requestStack->getCurrentRequest();

        if (RequestHelper::get($request, 'pub_date')) {
            $date = $this->readScheduleDate($request, 'pub_date', 'pub_time');
            $this->nodeAdminPublisher->publishLater(
                $nodeTranslation,
                $date,
            );
            $this->addFlash(
                FlashTypes::SUCCESS,
                $this->translator->trans('hg_node.admin.publish.flash.success_scheduled'),
            );
        } else {
            $this->nodeAdminPublisher->publish(
                $nodeTranslation,
            );
            $this->addFlash(
                FlashTypes::SUCCESS,
                $this->translator->trans('hg_node.admin.publish.flash.success_published'),
            );
        }

        return $this->redirect($this->generateUrl('HgabkaNodeBundle_nodes_edit', ['id' => $node->getId()]));
    }

    /**
     * @throws AccessDeniedException
     * @throws DateMalformedStringException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws BadRequestException
     */
    #[Route(
        '/{id}/unpublish',
        name: 'HgabkaNodeBundle_nodes_unpublish',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST'],
    )]
    public function unPublishAction(Request $request, int $id): Response
    {
        $this->init($request);
        $this->admin->checkAccess('unpublish');
        // @var Node $node
        $node = $this->em->getRepository(Node::class)->find($id);

        $nodeTranslation = $node->getNodeTranslation($this->locale, true);
        $request = $this->requestStack->getCurrentRequest();

        if (RequestHelper::get($request, 'unpub_date')) {
            $date = $this->readScheduleDate($request, 'unpub_date', 'unpub_time');
            $this->nodeAdminPublisher->unPublishLater($nodeTranslation, $date);
            $this->addFlash(
                FlashTypes::SUCCESS,
                $this->translator->trans('hg_node.admin.unpublish.flash.success_scheduled'),
            );
        } else {
            $this->nodeAdminPublisher->unPublish($nodeTranslation);
            $this->addFlash(
                FlashTypes::SUCCESS,
                $this->translator->trans('hg_node.admin.unpublish.flash.success_unpublished'),
            );
        }

        return $this->redirect($this->generateUrl('HgabkaNodeBundle_nodes_edit', ['id' => $node->getId()]));
    }

    /**
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    #[Route(
        '/{id}/unschedulepublish',
        name: 'HgabkaNodeBundle_nodes_unschedule_publish',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST'],
    )]
    public function unSchedulePublishAction(Request $request, int $id): Response
    {
        $this->init($request);
        $this->admin->checkAccess('publish');

        // @var Node $node
        $node = $this->em->getRepository(Node::class)->find($id);

        $nodeTranslation = $node->getNodeTranslation($this->locale, true);
        $this->nodeAdminPublisher->unSchedulePublish($nodeTranslation);

        $this->addFlash(
            FlashTypes::SUCCESS,
            $this->translator->trans('hg_node.admin.unschedule.flash.success'),
        );

        return $this->redirect($this->generateUrl('HgabkaNodeBundle_nodes_edit', ['id' => $id]));
    }

    /**
     * @throws InvalidArgumentException
     * @throws InvalidParameterException
     * @throws LogicException
     * @throws MissingMandatoryParametersException
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws RouteNotFoundException
     * @throws UniqueConstraintViolationException
     * @throws AccessDeniedException
     * @throws BadRequestException
     */
    #[Route(
        '/{id}/delete',
        name: 'HgabkaNodeBundle_nodes_delete',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    public function deleteAction(Request $request): Response
    {
        $this->assertObjectExists($request, true);

        $id = RequestHelper::get($request, $this->admin->getIdParameter());
        $this->admin->checkAccess('delete');

        $this->init($request);
        // @var Node $node
        $node = $this->em->getRepository(Node::class)->find($id);

        $this->denyAccessUnlessGranted(PermissionMap::PERMISSION_DELETE, $node);

        if (!empty($node->getInternalName()) && !$this->security->isGranted('ROLE_SUPER_ADMIN')) {
            $this->addFlash(
                FlashTypes::ERROR,
                $this->translator->trans('hg_node.admin.delete.flash.not_possible'),
            );

            return $this->redirectToRoute('HgabkaNodeBundle_nodes_edit', ['id' => $node->getId()]);
        }

        $nodeTranslation = $node->getNodeTranslation($this->locale, true);
        $nodeVersion = $nodeTranslation->getPublicNodeVersion();
        $page = $nodeVersion->getRef($this->em);

        $this->eventDispatcher->dispatch(
            new NodeEvent($node, $nodeTranslation, $nodeVersion, $page),
            Events::PRE_DELETE,
        );

        // one time for the whole branch: that is what is restored together
        $deletedAt = new DateTimeImmutable();
        $deletedBy = (method_exists($this->user, 'getName') ? $this->user->getName() : null) ?: $this->user->getUserIdentifier();
        $node->markDeleted($deletedAt, $deletedBy);
        $this->em->persist($node);

        $children = $node->getChildren();
        $this->deleteNodeChildren($this->em, $this->user, $this->locale, $children, $deletedAt, $deletedBy);
        $this->em->flush();

        $event = new NodeEvent($node, $nodeTranslation, $nodeVersion, $page);
        $this->eventDispatcher->dispatch($event, Events::POST_DELETE);
        if (null === $response = $event->getResponse()) {
            $nodeParent = $node->getParent();
            // Check if we have a parent. Otherwise redirect to pages overview.
            if ($nodeParent) {
                $url = $this->router->generate(
                    'HgabkaNodeBundle_nodes_edit',
                    ['id' => $nodeParent->getId()],
                );
            } else {
                $url = $this->admin->generateUrl('list');
            }
            $response = new RedirectResponse($url);
        }

        $this->addFlash(
            FlashTypes::SUCCESS,
            $this->translator->trans('hg_node.admin.delete.flash.success'),
        );

        return $response;
    }

    /**
     * @throws AccessDeniedException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws UniqueConstraintViolationException
     * @throws BadRequestException
     * @throws AclAlreadyExistsException
     * @throws AclNotFoundException
     */
    #[Route(
        '/{id}/duplicate',
        name: 'HgabkaNodeBundle_nodes_duplicate',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    public function duplicateAction(Request $request, int $id): Response
    {
        $this->init($request);
        $this->admin->checkAccess('duplicate');

        // @var Node $parentNode
        $originalNode = $this->em->getRepository(Node::class)
                                 ->find($id);

        // Check with Acl
        $this->denyAccessUnlessGranted(PermissionMap::PERMISSION_EDIT, $originalNode);

        $request = $this->requestStack->getCurrentRequest();

        $originalNodeTranslations = $originalNode->getNodeTranslation($this->locale, true);
        $originalRef = $originalNodeTranslations->getPublicNodeVersion()->getRef($this->em);
        $newPage = $this->cloneAndSave($originalRef);

        // set the title
        $title = RequestHelper::get($request, 'title');
        if (is_string($title) && !empty($title)) {
            $newPage->setTitle($title);
        } else {
            $newPage->setTitle('New page');
        }

        // set the parent
        $parentNodeTranslation = $originalNode->getParent()->getNodeTranslation($this->locale, true);
        $parent = $parentNodeTranslation->getPublicNodeVersion()->getRef($this->em);
        $newPage->setParent($parent);
        $this->em->persist($newPage);
        $this->em->flush();

        // @var Node $nodeNewPage
        $nodeNewPage = $this->em->getRepository(Node::class)->createNodeFor(
            $newPage,
            $this->locale,
            $this->user,
        );

        $nodeTranslation = $nodeNewPage->getNodeTranslation($this->locale, true);
        if ($newPage->isStructureNode()) {
            $nodeTranslation->setSlug('');
            $this->em->persist($nodeTranslation);
        }
        $this->em->flush();

        $this->updateAcl($originalNode, $nodeNewPage);

        $this->addFlash(
            FlashTypes::SUCCESS,
            $this->translator->trans('hg_node.admin.duplicate.flash.success'),
        );

        return $this->redirect(
            $this->generateUrl('HgabkaNodeBundle_nodes_edit', ['id' => $nodeNewPage->getId()]),
        );
    }

    /**
     * @throws AccessDeniedException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws BadRequestException
     * @throws AclAlreadyExistsException
     * @throws AclNotFoundException
     */
    #[Route(
        '/{id}/duplicate-with-children',
        name: 'HgabkaNodeBundle_nodes_duplicate_with_children',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    public function duplicateWithChildrenAction(Request $request, int $id): Response
    {
        $this->init($request);
        $this->admin->checkAccess('duplicate');

        if (!$this->getParameter('hgabka_node.show_duplicate_with_children')) {
            return $this->redirect($this->generateUrl('HgabkaNodeBundle_nodes_edit', ['id' => $id]));
        }

        $title = RequestHelper::get($request, 'title');
        $nodeNewPage = $this->pageCloningHelper->duplicateWithChildren(
            $id,
            $this->locale,
            $this->user,
            is_string($title) ? $title : null,
        );

        $this->addFlash(
            FlashTypes::SUCCESS,
            $this->translator->trans('hg_node.admin.duplicate.flash.success'),
        );

        return $this->redirect(
            $this->generateUrl('HgabkaNodeBundle_nodes_edit', ['id' => $nodeNewPage->getId()]),
        );
    }

    /**
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws UniqueConstraintViolationException
     */
    #[Route(
        '/{id}/discarddraft',
        name: 'HgabkaNodeBundle_nodes_discarddraft',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    public function discardDraftAction(Request $request, int $id): Response
    {
        $this->init($request);
        $this->admin->checkAccess('edit');
        $node = $this->em->getRepository(Node::class)->find($id);
        $this->denyAccessUnlessGranted(PermissionMap::PERMISSION_EDIT, $node);

        if (!$this->isCsrfTokenValid('discard_draft_' . $id, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $nodeTranslation = $node->getNodeTranslation($this->locale, true);
        if (null === $nodeTranslation->getPublicNodeVersion()) {
            // without a public version the draft is the only content of the page
            $this->addFlash(FlashTypes::ERROR, $this->translator->trans('hg_node.admin.discard_draft.flash.no_public'));

            return $this->redirectToRoute('HgabkaNodeBundle_nodes_edit', ['id' => $id, 'subaction' => NodeVersion::DRAFT_VERSION]);
        }

        // every draft of the translation: the editor shows the newest one, so a single one would only bring the older one back
        $drafts = [];
        foreach ($nodeTranslation->getNodeVersions() as $version) {
            if (NodeVersion::DRAFT_VERSION === $version->getType()) {
                $drafts[] = $version;
            }
        }

        foreach ($drafts as $draft) {
            $page = $draft->getRef($this->em);
            $this->eventDispatcher->dispatch(new NodeEvent($node, $nodeTranslation, $draft, $page), Events::DISCARD_DRAFT);

            // other versions may point at the draft as their origin (the public one made from it does)
            foreach ($nodeTranslation->getNodeVersions() as $other) {
                if ($other->getOrigin() === $draft) {
                    $other->setOrigin(null);
                    $this->em->persist($other);
                }
            }
            $this->em->flush();

            $nodeTranslation->getNodeVersions()->removeElement($draft);
            $this->em->remove($draft);
            if (null !== $page) {
                $this->em->remove($page);
            }
            $this->em->flush();
        }

        $this->addFlash(FlashTypes::SUCCESS, $this->translator->trans('hg_node.admin.discard_draft.flash.success'));

        return $this->redirectToRoute('HgabkaNodeBundle_nodes_edit', ['id' => $id]);
    }

    /**
     * @throws AccessDeniedException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws UniqueConstraintViolationException
     * @throws BadRequestException
     */
    #[Route(
        '/{id}/revert',
        name: 'HgabkaNodeBundle_nodes_revert',
        requirements: ['id' => '\d+'],
        methods: ['GET'],
    )]
    public function revertAction(Request $request, int $id): Response
    {
        $this->init($request);
        $this->admin->checkAccess('revert');

        // @var Node $node
        $node = $this->em->getRepository(Node::class)->find($id);

        $this->denyAccessUnlessGranted(PermissionMap::PERMISSION_EDIT, $node);

        $version = RequestHelper::get($request, 'version');

        if (empty($version) || !is_numeric($version)) {
            throw new InvalidArgumentException('No version was specified');
        }

        // @var NodeVersionRepository $nodeVersionRepo
        $nodeVersionRepo = $this->em->getRepository(NodeVersion::class);
        // @var NodeVersion $nodeVersion
        $nodeVersion = $nodeVersionRepo->find($version);

        if (null === $nodeVersion) {
            throw new InvalidArgumentException('Version does not exist');
        }

        // @var NodeTranslation $nodeTranslation
        $nodeTranslation = $node->getNodeTranslation($this->locale, true);
        $page = $nodeVersion->getRef($this->em);
        // @var HasNodeInterface $clonedPage
        $clonedPage = $this->cloneAndSave($page);
        $newNodeVersion = $nodeVersionRepo->createNodeVersionFor(
            $clonedPage,
            $nodeTranslation,
            $this->user,
            $nodeVersion,
            'draft',
        );

        $nodeTranslation->setTitle($clonedPage->getTitle());
        $this->em->persist($nodeTranslation);
        $this->em->flush();

        $this->eventDispatcher->dispatch(
            new RevertNodeAction(
                $node,
                $nodeTranslation,
                $newNodeVersion,
                $clonedPage,
                $nodeVersion,
                $page,
            ),
            Events::REVERT,
        );

        $this->addFlash(
            FlashTypes::SUCCESS,
            $this->translator->trans('hg_node.admin.revert.flash.success'),
        );

        return $this->redirect(
            $this->generateUrl(
                'HgabkaNodeBundle_nodes_edit',
                [
                    'id' => $id,
                    'subaction' => 'draft',
                ],
            ),
        );
    }

    /**
     * @throws AccessDeniedException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws UniqueConstraintViolationException
     * @throws AclAlreadyExistsException
     * @throws AclNotFoundException
     * @throws BadRequestException
     */
    #[Route(
        '/{id}/add',
        name: 'HgabkaNodeBundle_nodes_add',
        requirements: ['id' => '\d+'],
        methods: ['POST'],
    )]
    public function addAction(Request $request, int $id): Response
    {
        $this->init($request);
        $this->admin->checkAccess('create');

        // @var Node $parentNode
        $parentNode = $this->em->getRepository(Node::class)->find($id);

        // Check with Acl
        $this->denyAccessUnlessGranted(PermissionMap::PERMISSION_EDIT, $parentNode);

        $parentNodeTranslation = $parentNode->getNodeTranslation($this->locale, true);
        $parentNodeVersion = $parentNodeTranslation->getPublicNodeVersion();
        $parentPage = $parentNodeVersion->getRef($this->em);

        $type = $this->validatePageType($request);
        $newPage = $this->createNewPage($request, $type);
        $newPage->setParent($parentPage);

        // @var Node $nodeNewPage
        $nodeNewPage = $this->em->getRepository(Node::class)
                                ->createNodeFor($newPage, $this->locale, $this->user);
        $nodeTranslation = $nodeNewPage->getNodeTranslation(
            $this->locale,
            true,
        );
        $weight = $this->em->getRepository(NodeTranslation::class)
                           ->getMaxChildrenWeight($parentNode, $this->locale) + 1;
        $nodeTranslation->setWeight($weight);

        if ($newPage->isStructureNode()) {
            $nodeTranslation->setSlug('');
        }

        $this->em->persist($nodeTranslation);
        $this->em->flush();

        $this->updateAcl($parentNode, $nodeNewPage);

        $nodeVersion = $nodeTranslation->getPublicNodeVersion();

        $this->eventDispatcher->dispatch(
            new NodeEvent(
                $nodeNewPage,
                $nodeTranslation,
                $nodeVersion,
                $newPage,
            ),
            Events::ADD_NODE,
        );

        return $this->redirect(
            $this->generateUrl(
                'HgabkaNodeBundle_nodes_edit',
                ['id' => $nodeNewPage->getId()],
            ),
        );
    }

    /**
     * @throws AccessDeniedException
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws AclAlreadyExistsException
     * @throws BadRequestException
     */
    #[Route(
        'add-homepage',
        name: 'HgabkaNodeBundle_nodes_add_homepage',
        methods: ['POST'],
    )]
    public function addHomepageAction(Request $request, ACLPermissionCreatorService $ACLPermissionCreator): Response
    {
        $this->init($request);

        // Check with Acl
        $this->denyAccessUnlessGranted('ROLE_SUPER_ADMIN');

        $type = $this->validatePageType($request);

        $newPage = $this->createNewPage($request, $type);

        // @var Node $nodeNewPage
        $nodeNewPage = $this->em->getRepository(Node::class)
                                ->createNodeFor($newPage, $this->locale, $this->user);
        $nodeTranslation = $nodeNewPage->getNodeTranslation(
            $this->locale,
            true,
        );
        $this->em->flush();

        // Set default permissions
        $ACLPermissionCreator
            ->createPermission($nodeNewPage);

        $nodeVersion = $nodeTranslation->getPublicNodeVersion();

        $this->eventDispatcher->dispatch(
            new NodeEvent(
                $nodeNewPage,
                $nodeTranslation,
                $nodeVersion,
                $newPage,
            ),
            Events::ADD_NODE,
        );

        return $this->redirect(
            $this->generateUrl(
                'HgabkaNodeBundle_nodes_edit',
                ['id' => $nodeNewPage->getId()],
            ),
        );
    }

    /**
     * @throws AccessDeniedException
     * @throws InvalidArgumentException
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws UniqueConstraintViolationException
     * @throws LogicException
     * @throws BadRequestException
     */
    #[Route(
        '/reorder',
        name: 'HgabkaNodeBundle_nodes_reorder',
        methods: ['POST'],
    )]
    public function reorderAction(Request $request): Response
    {
        $this->init($request);
        $this->admin->checkAccess('reorder');
        $nodes = [];
        $nodeIds = RequestHelper::get($request, 'nodes');
        $changeParents = RequestHelper::get($request, 'parent');

        foreach ($nodeIds as $id) {
            // @var Node $node
            $node = $this->em->getRepository(Node::class)->find($id);
            $this->denyAccessUnlessGranted(PermissionMap::PERMISSION_EDIT, $node);
            $nodes[] = $node;
        }

        $weight = 0;
        foreach ($nodes as $node) {
            $newParentId = isset($changeParents[$node->getId()]) ? $changeParents[$node->getId()] : null;
            if ($newParentId) {
                $parent = $this->em->getRepository(Node::class)->find($newParentId);
                $this->denyAccessUnlessGranted(PermissionMap::PERMISSION_EDIT, $parent);
                $node->setParent($parent);
                $this->em->persist($node);
                $this->em->flush();
            }

            // @var NodeTranslation $nodeTranslation
            $nodeTranslation = $node->getNodeTranslation($this->locale, true);

            if ($nodeTranslation) {
                $nodeVersion = $nodeTranslation->getPublicNodeVersion();
                $page = $nodeVersion->getRef($this->em);

                $this->eventDispatcher->dispatch(
                    new NodeEvent($node, $nodeTranslation, $nodeVersion, $page),
                    Events::PRE_PERSIST,
                );

                $nodeTranslation->setWeight($weight);
                $this->em->persist($nodeTranslation);
                $this->em->flush();

                $this->eventDispatcher->dispatch(
                    new NodeEvent($node, $nodeTranslation, $nodeVersion, $page),
                    Events::POST_PERSIST,
                );

                ++$weight;
            }
        }

        return new JsonResponse(
            [
                'Success' => 'The node-translations for [' . $this->locale . '] have got new weight values',
            ],
        );
    }

    /**
     * @throws BadRequestException
     */
    public function editAction(Request $request): Response
    {
        $id = RequestHelper::get($request, $this->admin->getIdParameter());

        return $this->redirectToRoute('HgabkaNodeBundle_nodes_edit', ['id' => $id]);
    }

    /**
     * @throws AccessDeniedException
     * @throws ContainerExceptionInterface
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws UniqueConstraintViolationException
     * @throws DateMalformedStringException
     * @throws BadRequestException
     */
    #[Route(
        '/{id}/{subaction}',
        name: 'HgabkaNodeBundle_nodes_edit',
        requirements: ['id' => '\d+'],
        methods: ['GET', 'POST'],
    )]
    public function editCustomAction(Request $request, int $id, string $subaction = 'public'): Response
    {
        $this->init($request);

        // @var Node $node
        $node = $this->em->getRepository(Node::class)->find($id);
        $this->admin->checkAccess('edit', $node);
        $preResponse = $this->preEdit($request, $node);

        if (null !== $preResponse) {
            return $preResponse;
        }

        $this->admin->setSubject($node);
        $this->denyAccessUnlessGranted(PermissionMap::PERMISSION_EDIT, $node);

        $tabPane = new TabPane(
            'todo',
            $request,
            $this->container->get('form.factory'),
        );

        $nodeTranslation = $node->getNodeTranslation($this->locale, true);
        if (!$nodeTranslation) {
            return $this->renderNodeNotTranslatedPage($node);
        }

        $nodeVersion = $nodeTranslation->getPublicNodeVersion();
        $draftNodeVersion = $nodeTranslation->getDraftNodeVersion();
        $nodeVersionIsLocked = false;

        // @var HasNodeInterface $page
        $page = null;
        $draft = ('draft' === $subaction);
        $saveAsDraft = RequestHelper::get($request, 'saveasdraft');
        if ((!$draft && !empty($saveAsDraft)) || ($draft && null === $draftNodeVersion)) {
            // Create a new draft version
            $draft = true;
            $subaction = 'draft';
            $page = $nodeVersion->getRef($this->em);
            $nodeVersion = $this->createDraftVersion(
                $page,
                $nodeTranslation,
                $nodeVersion,
            );
            $draftNodeVersion = $nodeVersion;
        } elseif ($draft) {
            $nodeVersion = $draftNodeVersion;
            $page = $nodeVersion->getRef($this->em);
        } else {
            if ('POST' === $request->getMethod()) {
                $nodeVersionIsLocked = $this->isNodeVersionLocked($nodeTranslation, true);

                // Check the version timeout and make a new nodeversion if the timeout is passed
                $versionTimeout = $this->getParameter('hgabka_node.version_timeout');
                $thresholdDate = date(
                    'Y-m-d H:i:s',
                    time() - (is_numeric($versionTimeout) ? (int) $versionTimeout : 0),
                );
                $updatedDate = $nodeVersion->getUpdated()->format('Y-m-d H:i:s');
                if ($thresholdDate >= $updatedDate || $nodeVersionIsLocked) {
                    $page = $nodeVersion->getRef($this->em);
                    if ($nodeVersion === $nodeTranslation->getPublicNodeVersion()) {
                        $this->nodeAdminPublisher
                            ->createPublicVersion(
                                $page,
                                $nodeTranslation,
                                $nodeVersion,
                                $this->user,
                            );
                    } else {
                        $this->createDraftVersion(
                            $page,
                            $nodeTranslation,
                            $nodeVersion,
                        );
                    }
                }
            }
            $page = $nodeVersion->getRef($this->em);
        }
        $isStructureNode = $page->isStructureNode();

        $menubuilder = $this->actionsMenuBuilder;
        $menubuilder->setActiveNodeVersion($nodeVersion);
        $menubuilder->setEditableNode(!$isStructureNode);

        // Building the form
        $propertiesWidget = new FormWidget();

        $propertiesWidget->addType('main', $page->getDefaultAdminType(), $page);
        $propertiesWidget->addType('node', $node->getDefaultAdminType(), $node);

        $tabPane->addTab(new Tab('hg_node.tab.properties.title', $propertiesWidget));

        // Menu tab
        $menuWidget = new FormWidget();
        $menuWidget->addType(
            'menunodetranslation',
            NodeMenuTabTranslationAdminType::class,
            $nodeTranslation,
            ['slugable' => !$isStructureNode],
        );
        $menuWidget->addType('menunode', NodeMenuTabAdminType::class, $node, ['available_in_nav' => !$isStructureNode]);
        $tabPane->addTab(new Tab('hg_node.tab.menu.title', $menuWidget));

        $this->eventDispatcher->dispatch(
            new AdaptFormEvent(
                $request,
                $tabPane,
                $page,
                $node,
                $nodeTranslation,
                $nodeVersion,
            ),
            Events::ADAPT_FORM,
        );

        $tabPane->buildForm();

        if ('POST' === $request->getMethod()) {
            $tabPane->bindRequest($request);

            // Don't redirect to listing when coming from ajax request, needed for url chooser.
            if ($tabPane->isValid() && !$request->isXmlHttpRequest()) {
                $this->eventDispatcher->dispatch(
                    new NodeEvent($node, $nodeTranslation, $nodeVersion, $page),
                    Events::PRE_PERSIST,
                );

                $nodeTranslation->setTitle($page->getTitle());
                if ($isStructureNode) {
                    $nodeTranslation->setSlug('');
                }
                $nodeVersion->setUpdated(new DateTimeImmutable());
                if ('public' === $nodeVersion->getType()) {
                    $nodeTranslation->setUpdated($nodeVersion->getUpdated());
                }
                $this->em->persist($nodeTranslation);
                $this->em->persist($nodeVersion);
                $tabPane->persist($this->em);
                $this->em->flush();

                $this->eventDispatcher->dispatch(
                    new NodeEvent($node, $nodeTranslation, $nodeVersion, $page),
                    Events::POST_PERSIST,
                );

                if ($nodeVersionIsLocked) {
                    $this->addFlash(
                        FlashTypes::SUCCESS,
                        $this->translator->trans('hg_node.admin.edit.flash.locked_success'),
                    );
                } else {
                    $this->addFlash(
                        FlashTypes::SUCCESS,
                        $this->translator->trans('hg_node.admin.edit.flash.success'),
                    );
                }

                $params = [
                    'id' => $node->getId(),
                    'subaction' => $subaction,
                    'currenttab' => $tabPane->getActiveTab(),
                ];
                $params = array_merge(
                    $params,
                    $tabPane->getExtraParams($request),
                );

                return $this->redirect(
                    $this->generateUrl(
                        'HgabkaNodeBundle_nodes_edit',
                        $params,
                    ),
                );
            }
        }

        $nodeVersions = $this->em->getRepository(
            NodeVersion::class,
        )->findBy(
            ['nodeTranslation' => $nodeTranslation],
            ['updated' => 'ASC'],
        );
        $queuedNodeTranslationAction = $this->em->getRepository(
            QueuedNodeTranslationAction::class,
        )->findOneBy(['nodeTranslation' => $nodeTranslation]);

        $params = [
            'page' => $page,
            'entityname' => ClassLookup::getClass($page),
            'nodeVersions' => $nodeVersions,
            'versionCompare' => true,
            'node' => $node,
            'nodeTranslation' => $nodeTranslation,
            'draft' => $draft,
            'draftNodeVersion' => $draftNodeVersion,
            'nodeVersion' => $nodeVersion,
            'subaction' => $subaction,
            'tabPane' => $tabPane,
            'editmode' => true,
            'queuedNodeTranslationAction' => $queuedNodeTranslationAction,
            'nodeVersionLockCheck' => $this->getParameter('hgabka_node.lock_enabled'),
            'nodeVersionLockInterval' => $this->getParameter('hgabka_node.lock_check_interval'),
            'hideSidebar' => $page instanceof HideSidebarInNodeEditInterface,
        ];

        return $this->render('@HgabkaNode/NodeAdmin/edit' . ($request->isXmlHttpRequest() ? 'Ajax' : '') . '.html.twig', $params);
    }

    /**
     * @throws InvalidArgumentException
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws DateMalformedStringException
     */
    #[Route(
        'checkNodeVersionLock/{id}/{public}',
        name: 'HgabkaNodeBundle_nodes_versionlock_check',
        requirements: ['id' => '\d+', 'public' => '(0|1)'],
    )]
    public function checkNodeVersionLockAction(Request $request, NodeVersionLockHelper $nodeVersionLockHelper, int $id, int $public): Response
    {
        $nodeVersionIsLocked = false;
        $message = '';
        $this->init($request);
        $this->admin->checkAccess('edit');
        // @var Node $node
        $node = $this->em->getRepository(Node::class)->find($id);

        try {
            $this->checkPermission($node, PermissionMap::PERMISSION_EDIT);

            /** @var NodeVersionLockHelper $nodeVersionLockHelper */
            $nodeTranslation = $node->getNodeTranslation($this->locale, true);

            if ($nodeTranslation) {
                $nodeVersionIsLocked = $nodeVersionLockHelper->isNodeVersionLocked($this->getUser(), $nodeTranslation, (bool) $public);

                if ($nodeVersionIsLocked) {
                    $users = $nodeVersionLockHelper->getUsersWithNodeVersionLock($nodeTranslation, (bool) $public, $this->getUser());
                    $message = $this->translator->trans('hg_node.admin.edit.flash.locked', ['%users%' => implode(', ', $users)]);
                }
            }
        } catch (AccessDeniedException $ade) {
        }

        return new JsonResponse(['lock' => $nodeVersionIsLocked, 'message' => $message]);
    }

    /**
     * init.
     *
     * @throws LogicException
     */
    protected function init(Request $request): void
    {
        $em = $this->doctrine->getManager();
        if (!$em instanceof EntityManager) {
            throw new LogicException('The node admin needs the ORM entity manager');
        }
        $this->em = $em;
        $nodeLocale = $request->attributes->get('nodeLocale');
        $this->locale = $nodeLocale;

        $this->user = $this->getUser();
    }

    /**
     * @throws LogicException
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws DateMalformedStringException
     */
    private function isNodeVersionLocked(NodeTranslation $nodeTranslation, bool $isPublic): bool
    {
        if ($this->getParameter('hgabka_node.lock_enabled')) {
            /** @var NodeVersionLockHelper $nodeVersionLockHelper */
            $nodeVersionLockHelper = $this->nodeVersionLockHelper;
            $nodeVersionIsLocked = $nodeVersionLockHelper->isNodeVersionLocked($this->getUser(), $nodeTranslation, $isPublic);

            return $nodeVersionIsLocked;
        }

        return false;
    }

    /**
     * @throws LogicException
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     * @throws UniqueConstraintViolationException
     */
    private function createDraftVersion(
        HasNodeInterface $page,
        NodeTranslation $nodeTranslation,
        NodeVersion $nodeVersion,
    ): NodeVersion {
        $publicPage = $this->cloneAndSave($page);
        // @var NodeVersion $publicNodeVersion

        $publicNodeVersion = $this->em->getRepository(
            NodeVersion::class,
        )->createNodeVersionFor(
            $publicPage,
            $nodeTranslation,
            $this->user,
            $nodeVersion->getOrigin(),
            'public',
            $nodeVersion->getCreated(),
        );

        $nodeTranslation->setPublicNodeVersion($publicNodeVersion);
        $nodeVersion->setType('draft');
        $nodeVersion->setOrigin($publicNodeVersion);
        $nodeVersion->setCreated(new DateTimeImmutable());

        $this->em->persist($nodeTranslation);
        $this->em->persist($nodeVersion);
        $this->em->flush();

        $this->eventDispatcher->dispatch(
            new NodeEvent(
                $nodeTranslation->getNode(),
                $nodeTranslation,
                $nodeVersion,
                $page,
            ),
            Events::CREATE_DRAFT_VERSION,
        );

        return $nodeVersion;
    }

    /**
     * @param string $permission The permission to check for
     *
     * @throws AccessDeniedException
     */
    private function checkPermission(Node $node, string $permission): void
    {
        if (false === $this->security->isGranted($permission, $node)) {
            throw new AccessDeniedException();
        }
    }

    /**
     * @param EntityManager         $em       The Entity Manager
     * @param UserInterface         $user     The user who deletes the children
     * @param string                $locale   The locale that was used
     * @param Collection<int, Node> $children The children array
     *
     * @throws ORMException
     * @throws ORMInvalidArgumentException
     */
    private function deleteNodeChildren(
        EntityManager $em,
        UserInterface $user,
        string $locale,
        Collection $children,
        DateTimeImmutable $deletedAt,
        string $deletedBy,
    ): void {
        // @var Node $childNode
        foreach ($children as $childNode) {
            $childNodeTranslation = $childNode->getNodeTranslation(
                $this->locale,
                true,
            );

            $childNodeVersion = $childNodeTranslation->getPublicNodeVersion();
            $childNodePage = $childNodeVersion->getRef($this->em);

            $this->eventDispatcher->dispatch(
                new NodeEvent(
                    $childNode,
                    $childNodeTranslation,
                    $childNodeVersion,
                    $childNodePage,
                ),
                Events::PRE_DELETE,
            );

            $childNode->markDeleted($deletedAt, $deletedBy);
            $this->em->persist($childNode);

            $children2 = $childNode->getChildren();
            $this->deleteNodeChildren($em, $user, $locale, $children2, $deletedAt, $deletedBy);

            $this->eventDispatcher->dispatch(
                new NodeEvent(
                    $childNode,
                    $childNodeTranslation,
                    $childNodeVersion,
                    $childNodePage,
                ),
                Events::POST_DELETE,
            );
        }
    }

    /**
     * @throws AclAlreadyExistsException
     * @throws AclNotFoundException
     */
    private function updateAcl(?object $originalNode, Node $nodeNewPage): void
    {
        $this->aclHelper->updateAcl($originalNode, $nodeNewPage);
    }

    /**
     * @throws LogicException                     when the type is not a page class
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws BadRequestException
     */
    private function createNewPage(Request $request, string $type): HasNodeInterface
    {
        if (!is_a($type, HasNodeInterface::class, true)) {
            throw new LogicException(sprintf('The type "%s" is not a page class', $type));
        }
        $newPage = new $type();

        $title = RequestHelper::get($request, 'title');
        if (is_string($title) && !empty($title)) {
            $newPage->setTitle($title);
        } else {
            $newPage->setTitle($this->translator->trans('hg_node.admin.new_page.title.default'));
        }
        $this->em->persist($newPage);
        $this->em->flush();

        return $newPage;
    }

    /**
     * @throw InvalidArgumentException
     *
     * @throws InvalidArgumentException
     * @throws BadRequestException
     *
     * @return string
     */
    private function validatePageType(Request $request)
    {
        $type = RequestHelper::get($request, 'type');

        if (empty($type)) {
            throw new InvalidArgumentException('Please specify a type of page you want to create');
        }

        return $type;
    }

    private function renderNodeNotTranslatedPage(Node $node): Response
    {
        // try to find a parent node with the correct translation, if there is none allow copy.
        // if there is a parent but it doesn't have the language to copy to don't allow it
        $parentNode = $node->getParent();
        if ($parentNode) {
            $parentNodeTranslation = $parentNode->getNodeTranslation(
                $this->locale,
                true,
            );
            $parentsAreOk = false;

            if ($parentNodeTranslation) {
                $parentsAreOk = $this->em->getRepository(
                    NodeTranslation::class,
                )->hasParentNodeTranslationsForLanguage(
                    $node->getParent()->getNodeTranslation(
                        $this->locale,
                        true,
                    ),
                    $this->locale,
                );
            }
        } else {
            $parentsAreOk = true;
        }

        return $this->render(
            '@HgabkaNode/NodeAdmin/pagenottranslated.html.twig',
            [
                'node' => $node,
                'nodeTranslations' => $node->getNodeTranslations(
                    true,
                ),
                'copyfromotherlanguages' => $parentsAreOk,
            ],
        );
    }

    /**
     * Deep clones and saves a page; the clone is of the same type as the original.
     *
     * @throws LogicException                     when the clone is not a page
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     */
    private function cloneAndSave(HasNodeInterface $page): HasNodeInterface
    {
        $clone = $this->cloneHelper->deepCloneAndSave($page);
        if (!$clone instanceof HasNodeInterface) {
            throw new LogicException('The clone of a page must be a page');
        }

        return $clone;
    }

    /**
     * The date and the time of the schedule modals: the date is in the form of the language.
     *
     * @throws BadRequestHttpException
     */
    private function readScheduleDate(?Request $request, string $dateField, string $timeField): DateTimeImmutable
    {
        $date = DateFormats::parse((string) RequestHelper::get($request, $dateField));
        $time = (string) RequestHelper::get($request, $timeField);
        if (null === $date || ('' !== $time && 1 !== preg_match('/^([01]?\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time))) {
            throw new BadRequestHttpException('Invalid date of the schedule');
        }

        return '' === $time ? $date : $date->modify($time);
    }
}
