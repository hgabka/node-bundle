<?php

namespace Hgabka\NodeBundle\Event;

use Hgabka\NodeBundle\Helper\RenderContext;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Class SlugEvent.
 */
class SlugEvent extends Event
{
    public function __construct(public ?Response $response = null, public ?RenderContext $renderContext = null)
    {
    }
}
