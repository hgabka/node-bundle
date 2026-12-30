<?php

namespace Hgabka\NodeBundle\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Hgabka\UtilsBundle\Entity\EntityInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity]
#[ORM\Table(name: 'hg_node_queued_node_translation_actions')]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
class QueuedNodeTranslationAction implements EntityInterface
{
    public const string ACTION_PUBLISH = 'publish';
    public const string ACTION_UNPUBLISH = 'unpublish';

    #[ORM\Id]
    #[ORM\Column]
    #[ORM\GeneratedValue]
    public ?int $id = null;

    #[ORM\ManyToOne(targetEntity: NodeTranslation::class)]
    #[ORM\JoinColumn(name: 'node_translation_id', referencedColumnName: 'id')]
    protected ?NodeTranslation $nodeTranslation = null;

    #[ORM\Column(name: 'action', type: 'string')]
    protected ?string $action = null;

    /**
     * Mapped to the configured user class by the MappingListener, a class the bundle does not know: the type
     * is only given by the accessors.
     */
    protected mixed $user = null;

    #[ORM\Column(name: '`date`', type: 'datetime_immutable')]
    protected ?DateTimeImmutable $date = null;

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

    public function getAction(): ?string
    {
        return $this->action;
    }

    public function setAction(?string $action): self
    {
        $this->action = $action;

        return $this;
    }

    public function setUser(?UserInterface $user): self
    {
        $this->user = $user;

        return $this;
    }

    public function getUser(): ?UserInterface
    {
        return $this->user;
    }

    public function setDate(?DateTimeImmutable $date): self
    {
        $this->date = $date;

        return $this;
    }

    public function getDate(): ?DateTimeImmutable
    {
        return $this->date;
    }
}
