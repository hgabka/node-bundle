<?php

namespace Hgabka\NodeBundle\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Persistence\ObjectManager;
use Hgabka\NodeBundle\Repository\NodeVersionRepository;
use Hgabka\UtilsBundle\Entity\EntityInterface;
use Hgabka\UtilsBundle\Helper\ClassLookup;
use Stringable;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: NodeVersionRepository::class)]
#[ORM\Table(name: 'hg_node_node_versions')]
#[ORM\Index(name: 'idx_node_version_lookup', columns: ['ref_id', 'ref_entity_name'])]
#[ORM\HasLifecycleCallbacks]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
class NodeVersion implements EntityInterface
{
    public const string DRAFT_VERSION = 'draft';
    public const string PUBLIC_VERSION = 'public';

    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    public ?int $id = null;

    #[ORM\ManyToOne(targetEntity: NodeTranslation::class, inversedBy: 'nodeVersions')]
    #[ORM\JoinColumn(name: 'node_translation_id', referencedColumnName: 'id')]
    protected ?NodeTranslation $nodeTranslation = null;

    #[ORM\Column(name: 'type', type: 'string')]
    protected ?string $type = null;

    #[ORM\Column(name: 'owner', type: 'string')]
    protected ?string $owner = null;

    #[ORM\Column(name: 'created', type: 'datetime_immutable')]
    protected ?DateTimeImmutable $created = null;

    #[ORM\Column(name: 'updated', type: 'datetime_immutable')]
    protected ?DateTimeImmutable $updated = null;

    #[ORM\Column(name: 'ref_id', type: 'integer')]
    protected ?int $refId = null;

    #[ORM\Column(name: 'ref_entity_name', type: 'string')]
    protected ?string $refEntityName = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'origin_id', referencedColumnName: 'id')]
    protected ?NodeVersion $origin = null;

    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->setCreated(new DateTimeImmutable());
        $this->setUpdated(new DateTimeImmutable());
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function setNodeTranslation(?NodeTranslation $nodeTranslation): self
    {
        $this->nodeTranslation = $nodeTranslation;

        return $this;
    }

    public function getNodeTranslation(): ?NodeTranslation
    {
        return $this->nodeTranslation;
    }

    public function getType(): ?string
    {
        return $this->type;
    }

    public function isDraft(): bool
    {
        return self::DRAFT_VERSION === $this->type;
    }

    public function isPublic(): bool
    {
        return self::PUBLIC_VERSION === $this->type;
    }

    public function setType(?string $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function setOwner(Stringable|string|UserInterface|null $owner): self
    {
        if ($owner instanceof UserInterface && !$owner instanceof Stringable) {
            $owner = $owner->getUserIdentifier();
        }
        $this->owner = null === $owner ? null : (string) $owner;

        return $this;
    }

    public function getOwner(): ?string
    {
        return $this->owner;
    }

    public function setCreated(?DateTimeImmutable $created): self
    {
        $this->created = $created;

        return $this;
    }

    public function getCreated(): ?DateTimeImmutable
    {
        return $this->created;
    }

    public function setUpdated(DateTimeImmutable $updated): self
    {
        $this->updated = $updated;

        return $this;
    }

    public function getUpdated(): ?DateTimeImmutable
    {
        return $this->updated;
    }

    public function getRefId(): ?int
    {
        return $this->refId;
    }

    public function getRefEntityName(): ?string
    {
        return $this->refEntityName;
    }

    public function getDefaultAdminType(): ?string
    {
        return null;
    }

    public function setRef(HasNodeInterface $entity): static
    {
        $this->setRefId($entity->getId());
        $this->setRefEntityName(ClassLookup::getClass($entity));

        return $this;
    }

    public function getRef(ObjectManager $em): ?HasNodeInterface
    {
        $refEntityName = $this->getRefEntityName();
        if (null === $refEntityName || !class_exists($refEntityName)) {
            return null;
        }
        $page = $em->getRepository($refEntityName)->find($this->getRefId());

        return $page instanceof HasNodeInterface ? $page : null;
    }

    public function setOrigin(?self $origin): static
    {
        $this->origin = $origin;

        return $this;
    }

    public function getOrigin(): ?self
    {
        return $this->origin;
    }

    /**
     * Set refId.
     */
    protected function setRefId(?int $refId): static
    {
        $this->refId = $refId;

        return $this;
    }

    /**
     * Set reference entity name.
     */
    protected function setRefEntityName(string $refEntityName): static
    {
        $this->refEntityName = $refEntityName;

        return $this;
    }
}
