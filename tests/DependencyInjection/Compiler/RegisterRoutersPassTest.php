<?php

namespace Hgabka\NodeBundle\Tests\DependencyInjection\Compiler;

use Hgabka\NodeBundle\DependencyInjection\Compiler\RegisterRoutersPass;
use Hgabka\NodeBundle\Router\ChainRouter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * @coversNothing
 */
class RegisterRoutersPassTest extends TestCase
{
    public function testItAddsTheKnownAndTheTaggedRoutersWithTheirPriorities(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition(RegisterRoutersPass::CHAIN_ROUTER, new Definition(ChainRouter::class));
        $container->setDefinition('router.default', new Definition('stdClass'));
        $container->setDefinition('jms_i18n_routing.router', new Definition('stdClass'));
        $container->setDefinition('hgabka_node.slugrouter', new Definition('stdClass')->addTag('router', ['priority' => 100]));
        $container->setDefinition('app.sub_unit_router', new Definition('stdClass')->addTag('router', ['priority' => 50]));
        $container->setDefinition('app.default_priority_router', new Definition('stdClass')->addTag('router'));

        new RegisterRoutersPass()->process($container);

        $calls = array_map(
            static fn (array $call): array => [(string) $call[1][0], $call[1][1]],
            $container->getDefinition(RegisterRoutersPass::CHAIN_ROUTER)->getMethodCalls()
        );
        // known routers first: "router.default" must come before the catch-all slug router at the same priority
        $this->assertSame([
            ['jms_i18n_routing.router', 200],
            ['router.default', 100],
            ['hgabka_node.slugrouter', 100],
            ['app.sub_unit_router', 50],
            ['app.default_priority_router', 0],
        ], $calls);
    }

    public function testATaggedKnownRouterIsAddedOnlyOnce(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition(RegisterRoutersPass::CHAIN_ROUTER, new Definition(ChainRouter::class));
        $container->setDefinition('jms_i18n_routing.router', new Definition('stdClass')->addTag('router', ['priority' => 300]));

        new RegisterRoutersPass()->process($container);

        $this->assertCount(1, $container->getDefinition(RegisterRoutersPass::CHAIN_ROUTER)->getMethodCalls());
    }

    public function testItDoesNothingWithoutTheChainRouter(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition('router.default', new Definition('stdClass'));

        new RegisterRoutersPass()->process($container);

        $this->assertFalse($container->hasDefinition(RegisterRoutersPass::CHAIN_ROUTER));
    }
}
