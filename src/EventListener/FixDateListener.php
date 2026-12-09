<?php

namespace Hgabka\NodeBundle\EventListener;

use DateTime;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Fixes bug with date vs Date headers.
 */
class FixDateListener
{
    /**
     * Make sure response has a timestamp.
     */
    public function onKernelResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        if (empty($response->getDate())) {
            $response->setDate(new DateTime());
        }
    }
}
