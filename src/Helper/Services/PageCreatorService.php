<?php

namespace Hgabka\NodeBundle\Helper\Services;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Exception\ORMException;
use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Hgabka\NodeBundle\Repository\NodeTranslationRepository;
use Hgabka\SeoBundle\Entity\Seo;
use InvalidArgumentException;
use LogicException;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceCircularReferenceException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\Security\Acl\Exception\AclAlreadyExistsException;
use Symfony\Component\Security\Core\User\UserInterface;

use function array_key_exists;
use function count;

/**
 * Service to create new pages.
 */
class PageCreatorService
{
    protected ?EntityManager $entityManager = null;

    protected ?ACLPermissionCreatorService $aclPermissionCreatorService = null;

    protected ?string $userEntityClass = null;

    public function setEntityManager(?EntityManager $entityManager): void
    {
        $this->entityManager = $entityManager;
    }

    public function setACLPermissionCreatorService(?ACLPermissionCreatorService $aclPermissionCreatorService): void
    {
        $this->aclPermissionCreatorService = $aclPermissionCreatorService;
    }

    public function setUserEntityClass(?string $userEntityClass): void
    {
        $this->userEntityClass = $userEntityClass;
    }

    /**
     * Sets the Container. This is still here for backwards compatibility.
     *
     * The ContainerAwareInterface has been removed so the container won't be injected automatically.
     * This function is just there for code that calls it manually.
     *
     * @param ContainerInterface $container a ContainerInterface instance
     *
     * @api
     *
     * @throws ParameterNotFoundException
     * @throws ServiceCircularReferenceException
     * @throws ServiceNotFoundException
     */
    public function setContainer(?ContainerInterface $container = null): void
    {
        $em = $container?->get('doctrine.orm.entity_manager');
        if ($em instanceof EntityManager) {
            $this->setEntityManager($em);
        }
        $aclPermissionCreator = $container?->get('hgabka_node.acl_permission_creator_service');
        if ($aclPermissionCreator instanceof ACLPermissionCreatorService) {
            $this->setACLPermissionCreatorService($aclPermissionCreator);
        }
        $userEntityClass = $container?->getParameter('hgabka_utils.backend_user_class');
        if (is_string($userEntityClass)) {
            $this->setUserEntityClass($userEntityClass);
        }
    }

    /**
     * @param list<array{language: string, callback: callable}> $translations Containing arrays. Sample:
     *                                                                        [
     *                                                                        [   "language" => "nl",
     *                                                                        "callback" => function($page, $translation) {
     *                                                                        $translation->setTitle('NL titel');
     *                                                                        }
     *                                                                        ],
     *                                                                        [   "language" => "fr",
     *                                                                        "callback" => function($page, $translation) {
     *                                                                        $translation->setTitle('FR titel');
     *                                                                        }
     *                                                                        ]
     *                                                                        ]
     *                                                                        Perhaps it's cleaner when you create one array and append another array for each language.
     * @param array<string, mixed>                              $options      Possible options:
     *                                                                        parent: type node, nodetransation or page.
     *                                                                        page_internal_name: string. name the page will have in the database.
     *                                                                        set_online: bool. if true the page will be set as online after creation.
     *                                                                        hidden_from_nav: bool. if true the page will not be show in the navigation
     *                                                                        creator: username
     *
     * Automatically calls the ACL + sets the slugs to empty when the page is an Abstract node.
     *
     * @throws InvalidArgumentException
     * @throws LogicException                     when the entity manager or the user entity class was not set
     * @throws ORMException
     * @throws UniqueConstraintViolationException
     * @throws AclAlreadyExistsException
     *
     * @return Node the new node for the page
     */
    public function createPage(HasNodeInterface $pageTypeInstance, array $translations, array $options = []): Node
    {
        if (0 === count($translations)) {
            throw new InvalidArgumentException('There has to be at least 1 translation in the translations array');
        }

        $em = $this->entityManager;
        if (null === $em || null === $this->userEntityClass || !class_exists($this->userEntityClass)) {
            throw new LogicException('The entity manager and the user entity class are needed to create pages');
        }

        $nodeRepo = $em->getRepository(Node::class);
        $userRepo = $em->getRepository($this->userEntityClass);

        try {
            $seoRepo = $em->getRepository(Seo::class);
        } catch (ORMException) {
            $seoRepo = null;
        }

        $pagecreator = array_key_exists('creator', $options) ? $options['creator'] : 'pagecreator';
        $creator = $userRepo->findOneBy(['username' => $pagecreator]);
        if (!$creator instanceof UserInterface) {
            throw new InvalidArgumentException(sprintf('The page creator user "%s" does not exist (use the "creator" option)', $pagecreator));
        }

        $parent = $options['parent'] ?? null;

        $pageInternalName = $options['page_internal_name'] ?? null;

        $setOnline = $options['set_online'] ?? false;

        // We need to get the language of the first translation so we can create the rootnode.
        // This will also create a translationnode for that language attached to the rootnode.
        $first = true;
        $rootNode = null;

        /** @var NodeTranslationRepository $nodeTranslationRepo */
        $nodeTranslationRepo = $em->getRepository(NodeTranslation::class);

        foreach ($translations as $translation) {
            $language = $translation['language'];
            $callback = $translation['callback'];

            if ($first) {
                $first = false;

                $em->persist($pageTypeInstance);
                $em->flush();

                // Fetch the translation instead of creating it.
                // This returns the rootnode.
                $rootNode = $nodeRepo->createNodeFor($pageTypeInstance, $language, $creator, $pageInternalName);

                if (array_key_exists('hidden_from_nav', $options)) {
                    $rootNode->setHiddenFromNav($options['hidden_from_nav']);
                }

                if (null !== $parent) {
                    if ($parent instanceof NodeTranslation) {
                        $parent = $parent->getNode();
                    } elseif ($parent instanceof HasNodeInterface) {
                        $parent = $nodeRepo->getNodeFor($parent);
                    }
                    $rootNode->setParent($parent);
                }

                $em->persist($rootNode);
                $em->flush();

                $translationNode = $rootNode->getNodeTranslation($language, true);
            } else {
                // Clone the $pageTypeInstance.
                $pageTypeInstance = clone $pageTypeInstance;

                $em->persist($pageTypeInstance);
                $em->flush();

                // Create the translationnode.
                $translationNode = $nodeTranslationRepo->createNodeTranslationFor($pageTypeInstance, $language, $rootNode, $creator);
            }

            // Make SEO.
            $seo = null;

            if (null !== $seoRepo) {
                $seo = $seoRepo->findOrCreateFor($pageTypeInstance);
            }

            $callback($pageTypeInstance, $translationNode, $seo);

            // Overwrite the page title with the translated title
            $pageTypeInstance->setTitle($translationNode->getTitle());
            $em->persist($pageTypeInstance);
            $em->persist($translationNode);
            $em->flush();
            $em->flush();

            $translationNode->setOnline($setOnline);

            if (null !== $seo) {
                $em->persist($seo);
                $em->flush();
            }

            $em->persist($translationNode);
            $em->flush();
        }

        // ACL
        $this->aclPermissionCreatorService->createPermission($rootNode);

        return $rootNode;
    }
}
