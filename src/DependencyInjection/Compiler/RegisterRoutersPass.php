<?php

namespace Hgabka\NodeBundle\DependencyInjection\Compiler;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Adds the services tagged "router" to the chain router with their priority. The default Symfony router (priority
 * 100) and the i18n routing bundle's router (200, when it is installed) are added here too, so the applications do
 * not need to list them.
 */
final readonly class RegisterRoutersPass implements CompilerPassInterface
{
    public const string CHAIN_ROUTER = 'hgabka_node.chain_router';

    public const string TAG = 'router';

    /** priorities of the routers that are not tagged, by service id */
    public const array KNOWN_ROUTERS = [
        'jms_i18n_routing.router' => 200,
        'router.default' => 100,
    ];

    /**
     * @throws InvalidArgumentException
     * @throws ServiceNotFoundException
     */
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(self::CHAIN_ROUTER)) {
            return;
        }

        $chain = $container->getDefinition(self::CHAIN_ROUTER);
        $added = [];

        // the known routers first: on equal priority "router.default" must be tried before the catch-all slug router
        foreach (self::KNOWN_ROUTERS as $id => $priority) {
            if ($container->hasDefinition($id) || $container->hasAlias($id)) {
                $chain->addMethodCall('add', [new Reference($id), $priority]);
                $added[$id] = true;
            }
        }

        foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags) {
            if (!isset($added[$id])) {
                $chain->addMethodCall('add', [new Reference($id), (int) ($tags[0]['priority'] ?? 0)]);
            }
        }
    }
}
