<?php

namespace Hgabka\NodeBundle\EventListener;

use DateTime;
use RuntimeException;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Fixes bug with date vs Date headers.
 */
readonly class FixDateListener
{
    /**
     * Make sure response has a timestamp.
     *
     * @throws RuntimeException
     */
    public function onKernelResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();
        if (empty($response->getDate())) {
            $response->setDate(new DateTime());
        }
    }
}
