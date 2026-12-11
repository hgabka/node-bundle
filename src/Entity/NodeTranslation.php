<?php

namespace Hgabka\NodeBundle\Entity;

use DateTimeImmutable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\Persistence\ObjectManager;
use Hgabka\NodeBundle\Form\NodeTranslationAdminType;
use Hgabka\NodeBundle\Repository\NodeTranslationRepository;
use Hgabka\UtilsBundle\Entity\EntityInterface;
use SortDirection;
use Symfony\Component\Validator\Constraints as Assert;

use function count;

#[ORM\Entity(repositoryClass: NodeTranslationRepository::class)]
#[ORM\Table(name: 'hg_node_node_translations')]
#[ORM\UniqueConstraint(name: 'ix_hg_node_translations_node_lang', columns: ['node_id', 'lang'])]
#[ORM\Index(name: 'idx__node_translation_lang_url', columns: ['lang', 'url'])]
#[ORM\ChangeTrackingPolicy('DEFERRED_EXPLICIT')]
class NodeTranslation implements EntityInterface
{
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    public ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Node::class, inversedBy: 'nodeTranslations')]
    #[ORM\JoinColumn(name: 'node_id', referencedColumnName: 'id')]
    protected ?Node $node = null;

    #[ORM\Column(name: 'lang', type: 'string')]
    protected ?string $lang = null;

    #[ORM\Column(name: 'online', type: 'boolean')]
    protected bool $online = false;

    #[ORM\Column(name: 'title', type: 'string')]
    protected ?string $title = null;

    #[ORM\Column(name: 'slug', type: 'string', nullable: true)]
    #[Assert\Regex('/^[a-zA-Z0-9\-_\/]+$/')]
    protected ?string $slug = null;

    #[ORM\Column(name: 'url', type: 'string', nullable: true)]
    protected ?string $url = null;

    #[ORM\ManyToOne(targetEntity: NodeVersion::class)]
    #[ORM\JoinColumn(name: 'public_node_version_id', referencedColumnName: 'id')]
    protected ?NodeVersion $publicNodeVersion = null;

    /** @var Collection<int, NodeVersion> */
    #[ORM\OneToMany(targetEntity: NodeVersion::class, mappedBy: 'nodeTranslation')]
    #[ORM\OrderBy(['created' => SortDirection::Ascending])]
    #[Assert\Valid]
    protected Collection $nodeVersions;

    #[ORM\Column(name: 'weight', type: 'smallint', nullable: true)]
    protected ?int $weight = null;

    #[ORM\Column(name: 'created', type: 'datetime_immutable', nullable: true)]
    protected ?DateTimeImmutable $created = null;

    #[ORM\Column(name: 'updated', type: 'datetime_immutable', nullable: true)]
    protected ?DateTimeImmutable $updated = null;

    /**
     * contructor.
     */
    public function __construct()
    {
        $this->nodeVersions = new ArrayCollection();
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

    public function setNode(?Node $node): self
    {
        $this->node = $node;

        return $this;
    }

    public function getNode(): ?Node
    {
        return $this->node;
    }

    public function setLang(?string $lang): self
    {
        $this->lang = $lang;

        return $this;
    }

    public function getLang(): ?string
    {
        return $this->lang;
    }

    public function isOnline(): bool
    {
        return $this->online;
    }

    public function setOnline(bool $online): self
    {
        $this->online = $online;

        return $this;
    }

    public function setTitle(?string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setSlug(?string $slug): self
    {
        $this->slug = $slug;

        return $this;
    }

    public function getFullSlug(): ?string
    {
        $slug = $this->getSlugPart();

        if (empty($slug)) {
            return null;
        }

        return $slug;
    }

    public function getSlugPart(): ?string
    {
        $slug = '';
        $parentNode = $this->getNode()->getParent();
        if (null !== $parentNode) {
            $nodeTranslation = $parentNode->getNodeTranslation($this->lang, true);

            if (null !== $nodeTranslation) {
                $parentSlug = $nodeTranslation->getSlugPart();
                if (!empty($parentSlug)) {
                    $slug = rtrim($parentSlug, '/') . '/';
                }
            }
        }
        $slug .= $this->getSlug();

        return $slug;
    }

    /**
     * Get slug.
     */
    public function getSlug(): ?string
    {
        return $this->slug;
    }

    public function setPublicNodeVersion(?NodeVersion $publicNodeVersion): self
    {
        $this->publicNodeVersion = $publicNodeVersion;

        return $this;
    }

    public function getPublicNodeVersion(): ?NodeVersion
    {
        return $this->publicNodeVersion;
    }

    public function getDraftNodeVersion(): ?NodeVersion
    {
        return $this->getNodeVersion('draft');
    }

    /**
     * @return Collection<int, NodeVersion>
     */
    public function getNodeVersions(): Collection
    {
        return $this->nodeVersions;
    }

    /**
     * @param null|Collection<int, NodeVersion>|list<NodeVersion> $nodeVersions
     */
    public function setNodeVersions(Collection|array|null $nodeVersions): self
    {
        $this->nodeVersions = $nodeVersions instanceof Collection ? $nodeVersions : new ArrayCollection($nodeVersions ?? []);

        return $this;
    }

    public function getNodeVersion(string $type): ?NodeVersion
    {
        if ('public' === $type) {
            return $this->publicNodeVersion;
        }

        $nodeVersions = $this->getNodeVersions();

        $max = count($nodeVersions);
        for ($i = $max - 1; $i >= 0; --$i) {
            // @var NodeVersion $nodeVersion
            $nodeVersion = $nodeVersions[$i];

            if ($type === $nodeVersion->getType()) {
                return $nodeVersion;
            }
        }

        return null;
    }

    public function addNodeVersion(NodeVersion $nodeVersion): self
    {
        $this->nodeVersions[] = $nodeVersion;
        $nodeVersion->setNodeTranslation($this);

        if ('public' === $nodeVersion->getType()) {
            $this->publicNodeVersion = $nodeVersion;
        }

        return $this;
    }

    public function getDefaultAdminType(): string
    {
        return NodeTranslationAdminType::class;
    }

    /**
     * @param ObjectManager $em The entity manager
     *
     * @return null|HasNodeInterface
     */
    public function getRef(ObjectManager $em, string $type = 'public'): ?HasNodeInterface
    {
        $nodeVersion = $this->getNodeVersion($type);
        $refEntityName = $nodeVersion?->getRefEntityName();
        if (null !== $refEntityName && class_exists($refEntityName)) {
            $page = $em->getRepository($refEntityName)->find($nodeVersion->getRefId());

            return $page instanceof HasNodeInterface ? $page : null;
        }

        return null;
    }

    public function setUrl(?string $url): self
    {
        $this->url = $url;

        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setWeight(?int $weight): self
    {
        $this->weight = $weight;

        return $this;
    }

    public function getWeight(): ?int
    {
        return $this->weight;
    }

    public function getCreated(): ?DateTimeImmutable
    {
        return $this->created;
    }

    public function setCreated(?DateTimeImmutable $created): self
    {
        $this->created = $created;

        return $this;
    }

    public function getUpdated(): ?DateTimeImmutable
    {
        return $this->updated;
    }

    public function setUpdated(?DateTimeImmutable $updated): self
    {
        $this->updated = $updated;

        return $this;
    }
}
