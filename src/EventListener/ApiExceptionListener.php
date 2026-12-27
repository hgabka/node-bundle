<?php

namespace Hgabka\NodeBundle\EventListener;

use InvalidArgumentException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Headless API errors are JSON ({"error": "...", "status": 404}), never the HTML error page.
 */
#[AsEventListener(event: 'kernel.exception', priority: 10)]
readonly class ApiExceptionListener
{
    /**
     * @throws InvalidArgumentException
     */
    public function __invoke(ExceptionEvent $event): void
    {
        // the APIs of every hgabka bundle: "hgabka_<bundle>_api_..."
        if (1 !== preg_match('/^hgabka_[a-z_]+?_api_/', (string) $event->getRequest()->attributes->get('_route'))) {
            return;
        }

        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;

        $event->setResponse(new JsonResponse(
            ['error' => $status < 500 ? $exception->getMessage() : 'Internal server error', 'status' => $status],
            $status,
            $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : []
        ));
    }
}
