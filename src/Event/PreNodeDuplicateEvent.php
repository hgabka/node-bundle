<?php

namespace Hgabka\NodeBundle\Event;

use Hgabka\NodeBundle\Entity\Node;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\EventDispatcher\Event;

final class PreNodeDuplicateEvent extends Event
{
    private ?Response $response = null;

    public function __construct(private Node $node)
    {
    }

    public function getNode(): Node
    {
        return $this->node;
    }

    public function setNode(Node $node): self
    {
        $this->node = $node;

        return $this;
    }

    public function getResponse(): ?Response
    {
        return $this->response;
    }

    public function setResponse(?Response $response): self
    {
        $this->response = $response;

        return $this;
    }
}
