<?php

namespace Hgabka\NodeBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Hgabka\NodeBundle\Entity\Node;
use Hgabka\UtilsBundle\Helper\Security\Acl\Permission\MaskBuilder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Security\Acl\Domain\ObjectIdentityRetrievalStrategy;
use Symfony\Component\Security\Acl\Domain\RoleSecurityIdentity;
use Symfony\Component\Security\Acl\Exception\AclAlreadyExistsException;
use Symfony\Component\Security\Acl\Exception\AclNotFoundException;
use Symfony\Component\Security\Acl\Model\MutableAclProviderInterface;
use Symfony\Component\Security\Acl\Model\ObjectIdentityRetrievalStrategyInterface;

#[AsCommand(name: 'hgabka:init:acl', description: 'Basic initialization of ACL for projects', hidden: false)]
class InitAclCommand extends Command
{
    protected ?ObjectIdentityRetrievalStrategy $oiaStrategy = null;

    private ?MutableAclProviderInterface $aclProvider = null;

    private ?string $publicAccessRole = null;

    public function __construct(protected readonly EntityManagerInterface $entityManager)
    {
        parent::__construct();
    }

    public function setAclProvider(MutableAclProviderInterface $provider): void
    {
        $this->aclProvider = $provider;
    }

    public function setOiaStrategy(?ObjectIdentityRetrievalStrategy $oiaStrategy): static
    {
        $this->oiaStrategy = $oiaStrategy;

        return $this;
    }

    public function setPublicAccessRole(string $publicAccessRole): self
    {
        $this->publicAccessRole = $publicAccessRole;

        return $this;
    }

    /**
     * {@inheritdoc}
     */
    protected function configure(): void
    {
        $this
            ->setHelp('The <info>hgabka:init:acl</info> will create basic ACL entries for the nodes of the current project');
    }

    /**
     * {@inheritdoc}
     *
     * @throws AclAlreadyExistsException
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // @var EntityManager $em
        $em = $this->entityManager;
        // @var MutableAclProviderInterface $aclProvider
        $aclProvider = $this->aclProvider;
        // @var ObjectIdentityRetrievalStrategyInterface $oidStrategy
        $oidStrategy = $this->oiaStrategy;

        // Fetch all nodes & grant access
        $nodes = $em->getRepository(Node::class)->findAll();
        $count = 0;
        foreach ($nodes as $node) {
            ++$count;
            $objectIdentity = $oidStrategy->getObjectIdentity($node);

            try {
                $aclProvider->deleteAcl($objectIdentity);
            } catch (AclNotFoundException) {
                // Do nothing
            }
            $acl = $aclProvider->createAcl($objectIdentity);

            $securityIdentity = new RoleSecurityIdentity($this->publicAccessRole);
            $acl->insertObjectAce($securityIdentity, MaskBuilder::MASK_VIEW);

            $securityIdentity = new RoleSecurityIdentity('ROLE_ADMIN');
            $acl->insertObjectAce(
                $securityIdentity,
                MaskBuilder::MASK_VIEW | MaskBuilder::MASK_EDIT | MaskBuilder::MASK_PUBLISH | MaskBuilder::MASK_UNPUBLISH
            );

            $securityIdentity = new RoleSecurityIdentity('ROLE_SUPER_ADMIN');
            $acl->insertObjectAce($securityIdentity, MaskBuilder::MASK_IDDQD);
            $aclProvider->updateAcl($acl);
        }
        $output->writeln("{$count} nodes processed.");

        return Command::SUCCESS;
    }
}
