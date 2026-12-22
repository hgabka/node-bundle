<?php

namespace Hgabka\NodeBundle\EventListener;

use Hgabka\UtilsBundle\Helper\HgabkaUtils;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Exception\UnexpectedValueException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Throwable;

use function in_array;

readonly class NodeLocaleListener implements EventSubscriberInterface
{
    public function __construct(private HgabkaUtils $utils)
    {
    }

    /**
     * @throws BadRequestException
     * @throws UnexpectedValueException
     * @throws ParameterNotFoundException
     */
    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if ($request->attributes->getBoolean('_stateless')) {
            return;
        }

        $availableLocales = $this->utils->getAvailableLocales();
        $nodeLocale = $request->getLocale();
        if (count($availableLocales) > 1) {
            $session = $this->getSession($request);

            if ($request->query->has('nodeLocale')) {
                $nodeLocale = $request->query->get('nodeLocale');
            } elseif ($session?->has('nodeLocale')) {
                $nodeLocale = $session->get('nodeLocale');
            }

            if (empty($nodeLocale) || !in_array($nodeLocale, $availableLocales, true)) {
                $nodeLocale = $request->getLocale();
            }

            $session?->set('nodeLocale', $nodeLocale);
        }

        $request->attributes->set('nodeLocale', $nodeLocale);
    }

    public static function getSubscribedEvents(): array
    {
        // after the router (32) and the locale listener (16): the matched page and its locale are known
        return [
            KernelEvents::REQUEST => [['onKernelRequest', 15]],
        ];
    }

    /**
     * The chosen content locale is an editor setting. A public page must not touch the session,
     * otherwise its response becomes private and cannot be cached.
     *
     * @throws UnexpectedValueException
     */
    private function getSession(Request $request): ?SessionInterface
    {
        if ($request->attributes->has('_nodeTranslation') && !$request->attributes->getBoolean('preview')) {
            return null;
        }

        try {
            return $request->getSession();
        } catch (Throwable) {
            return null;
        }
    }
}
