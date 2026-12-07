<?php

namespace Hgabka\NodeBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\NodeBundle\Form\ControllerActionAdminType;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * AbstractControllerAction.
 */
abstract class AbstractControllerAction implements HasNodeInterface
{
    /**
     * @ORM\Id
     *
     * @ORM\Column(type="integer", name="id")
     *
     * @ORM\GeneratedValue(strategy="AUTO")
     */
    #[ORM\Id]
    #[ORM\Column(type: 'integer')]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    public ?int $id = null;

    /**
     * @ORM\Column(type="string")
     *
     * @Assert\NotBlank()
     */
    #[ORM\Column(name: 'title', type: 'string')]
    #[Assert\NotBlank]
    protected ?string $title = null;

    /**
     * @ORM\Column(type="string", nullable=true, name="page_title")
     */
    #[ORM\Column(name: 'page_title', type: 'string', nullable: true)]
    protected ?string $pageTitle = null;

    protected ?HasNodeInterface $parent = null;

    /**
     * @return mixed
     */
    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * @param mixed $id
     */
    public function setId(?int $id): self
    {
        $this->id = $id;

        return $this;
    }

    /**
     * Set title.
     */
    public function setTitle(?string $title): self
    {
        $this->title = $title;

        return $this;
    }

    /**
     * Get title.
     */
    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getParent(): ?HasNodeInterface
    {
        return $this->parent;
    }

    public function setParent(?HasNodeInterface $parent): self
    {
        $this->parent = $parent;

        return $this;
    }

    public function getDefaultAdminType(): string
    {
        return ControllerActionAdminType::class;
    }
}
