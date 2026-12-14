<?php

namespace Hgabka\NodeBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Hgabka\NodeBundle\Controller\FolderPageController;
use Hgabka\NodeBundle\Controller\SlugActionInterface;

abstract class AbstractFolderPage extends AbstractPage implements SlugActionInterface, TreeIconInterface
{
    #[ORM\Column(name: 'remote_url', type: 'string', length: 255, nullable: true)]
    protected ?string $remoteUrl = null;

    #[ORM\Column(name: 'only_structure', type: 'boolean', nullable: true)]
    protected ?bool $onlyStructure = true;

    public function getRemoteUrl(): ?string
    {
        return $this->remoteUrl;
    }

    public function setRemoteUrl(?string $remoteUrl): self
    {
        $this->remoteUrl = $remoteUrl;

        return $this;
    }

    public function isOnlyStructure(): ?bool
    {
        return $this->onlyStructure;
    }

    public function setOnlyStructure(?bool $onlyStructure): self
    {
        $this->onlyStructure = $onlyStructure;

        return $this;
    }

    public function isStructureNode(): bool
    {
        return (bool) $this->isOnlyStructure();
    }

    public function getIcon(): string
    {
        return 'fa fa-folder-o';
    }

    public function getControllerAction(): string
    {
        return FolderPageController::class . '::service';
    }
}
