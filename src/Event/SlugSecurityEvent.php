<?php

namespace Hgabka\NodeBundle\Event;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Class SlugSecurityEvent.
 */
final class SlugSecurityEvent extends Event
{
    private $node;

    private $nodeTranslation;

    private $entity;

    private $request;

    public function getNode()
    {
        return $this->node;
    }

    public function setNode($node): self
    {
        $this->node = $node;

        return $this;
    }

    public function getNodeTranslation()
    {
        return $this->nodeTranslation;
    }

    public function setNodeTranslation($nodeTranslation): self
    {
        $this->nodeTranslation = $nodeTranslation;

        return $this;
    }

    public function getEntity()
    {
        return $this->entity;
    }

    public function setEntity($entity): self
    {
        $this->entity = $entity;

        return $this;
    }

    public function getRequest()
    {
        return $this->request;
    }

    public function setRequest(Request $request): self
    {
        $this->request = $request;

        return $this;
    }
}
