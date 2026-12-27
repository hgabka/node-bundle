<?php

namespace Hgabka\NodeBundle\EventListener;

use InvalidArgumentException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Headless API responses are the same for everybody and must stay cacheable: strips every Set-Cookie header
 * (e.g. the session cookie, which the node bundle starts on every request). Runs after the session listener.
 */
#[AsEventListener(event: 'kernel.response', priority: -2000)]
readonly class ApiResponseListener
{
    /**
     * @throws InvalidArgumentException
     */
    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || 1 !== preg_match('/^hgabka_[a-z_]+?_api_/', (string) $event->getRequest()->attributes->get('_route'))) {
            return;
        }

        $headers = $event->getResponse()->headers;
        foreach ($headers->getCookies() as $cookie) {
            $headers->removeCookie($cookie->getName(), $cookie->getPath(), $cookie->getDomain());
        }
    }
}
