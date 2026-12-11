<?php

namespace Hgabka\NodeBundle\Event;

use Hgabka\NodeBundle\Entity\Node;
use Hgabka\NodeBundle\Entity\NodeTranslation;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Class SlugSecurityEvent.
 */
final class SlugSecurityEvent extends Event
{
    private Node $node;

    private NodeTranslation $nodeTranslation;

    private object $entity;

    private Request $request;

    public function getNode(): Node
    {
        return $this->node;
    }

    public function setNode(Node $node): self
    {
        $this->node = $node;

        return $this;
    }

    public function getNodeTranslation(): NodeTranslation
    {
        return $this->nodeTranslation;
    }

    public function setNodeTranslation(NodeTranslation $nodeTranslation): self
    {
        $this->nodeTranslation = $nodeTranslation;

        return $this;
    }

    public function getEntity(): object
    {
        return $this->entity;
    }

    public function setEntity(object $entity): self
    {
        $this->entity = $entity;

        return $this;
    }

    public function getRequest(): Request
    {
        return $this->request;
    }

    public function setRequest(Request $request): self
    {
        $this->request = $request;

        return $this;
    }
}
