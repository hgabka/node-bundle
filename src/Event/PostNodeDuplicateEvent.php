<?php

namespace Hgabka\NodeBundle\Event;

use Hgabka\NodeBundle\Entity\HasNodeInterface;
use Hgabka\NodeBundle\Entity\Node;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\EventDispatcher\Event;

final class PostNodeDuplicateEvent extends Event
{
    private ?Response $response = null;

    public function __construct(
        private Node $node,
        private Node $newNode,
        private HasNodeInterface $newPage,
    ) {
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

    public function getNewNode(): Node
    {
        return $this->newNode;
    }

    public function setNewNode(Node $newNode): self
    {
        $this->newNode = $newNode;

        return $this;
    }

    public function getNewPage(): HasNodeInterface
    {
        return $this->newPage;
    }

    public function setNewPage(HasNodeInterface $newPage): self
    {
        $this->newPage = $newPage;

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
