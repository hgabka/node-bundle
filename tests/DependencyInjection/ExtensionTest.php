<?php

namespace Hgabka\NodeBundle\Tests\DependencyInjection;

use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Hgabka\NodeBundle\DependencyInjection\Configuration;
use Hgabka\NodeBundle\DependencyInjection\HgabkaNodeExtension;
use Hgabka\NodeBundle\EventListener\AuditLogSubscriber;
use Hgabka\NodeBundle\Api\PageNormalizerInterface;
use Hgabka\NodeBundle\Helper\CopyTranslation\CopyTranslationProviderInterface;
use Hgabka\NodeBundle\Helper\PagesConfiguration;
use Hgabka\NodeBundle\Maker\MakePage;
use Hgabka\NodeBundle\Router\ChainRouter;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\MakerBundle\Maker\AbstractMaker;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

class ExtensionTest extends TestCase
{
    private function process(array $config = []): array
    {
        return new Processor()->processConfiguration(new Configuration(), [$config]);
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('twig.form.resources', ['form_div_layout.html.twig']);

        return $container;
    }

    public function testDefaults(): void
    {
        $config = $this->process();

        $this->assertSame(['default' => '/{url}'], $config['route']['pattern']);
        $this->assertSame('prefix_except_default', $config['route']['strategy']);
        $this->assertSame('15', $config['publish_later_stepping']);
        $this->assertSame('15', $config['unpublish_later_stepping']);
        $this->assertSame('App\Entity\User', $config['user_entity_class']);
        $this->assertTrue($config['show_add_homepage']);
        $this->assertFalse($config['show_duplicate_with_children']);
        $this->assertFalse($config['improved_url_chooser']);
        $this->assertFalse($config['lock']['enabled']);
        $this->assertSame([15, 35], [$config['lock']['check_interval'], $config['lock']['threshold']]);
    }

    public function testAuditLogIsOffUnlessAskedFor(): void
    {
        $off = $this->container();
        new HgabkaNodeExtension()->load([], $off);
        $this->assertFalse($off->hasDefinition(AuditLogSubscriber::class));

        $on = $this->container();
        new HgabkaNodeExtension()->load([['audit_log' => true]], $on);
        $this->assertArrayHasKey('kernel.event_subscriber', $on->getDefinition(AuditLogSubscriber::class)->getTags());
    }

    public function testApiCacheLifetimeDefaultsToFiveMinutesAndCannotBeNegative(): void
    {
        $this->assertSame(300, $this->process()['api']['cache_max_age']);
        $this->assertSame(0, $this->process(['api' => ['cache_max_age' => 0]])['api']['cache_max_age']);

        $this->expectException(InvalidConfigurationException::class);
        $this->process(['api' => ['cache_max_age' => -1]]);
    }

    public function testStringRoutePatternBecomesTheDefaultPattern(): void
    {
        $config = $this->process(['route' => ['pattern' => '/{_locale}/{url}']]);

        $this->assertSame(['default' => '/{_locale}/{url}'], $config['route']['pattern']);
    }

    public function testAllowedChildrenCanBeGivenAsClassNames(): void
    {
        $config = $this->process(['pages' => ['App\Home' => ['name' => 'Home', 'allowed_children' => ['App\Page', ['class' => 'App\Other', 'name' => 'Other']]]]]);

        $this->assertSame([['class' => 'App\Page'], ['class' => 'App\Other', 'name' => 'Other']], $config['pages']['App\Home']['allowed_children']);
    }

    public function testPageNameIsRequired(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->process(['pages' => ['App\Home' => ['icon' => 'x']]]);
    }

    public function testParametersAndPagesConfigurationAreRegistered(): void
    {
        $container = $this->container();

        new HgabkaNodeExtension()->load([[
            'show_add_homepage' => false,
            'show_duplicate_with_children' => true,
            'improved_url_chooser' => true,
            'user_entity_class' => 'App\Entity\Admin',
            'lock' => ['enabled' => true, 'check_interval' => 5, 'threshold' => 20],
            'pages' => ['App\Home' => ['name' => 'Home']],
        ]], $container);

        $this->assertFalse($container->getParameter('hgabka_node.show_add_homepage'));
        $this->assertTrue($container->getParameter('hgabka_node.show_duplicate_with_children'));
        $this->assertTrue($container->getParameter('hgabka_node.improved_url_chooser'));
        $this->assertSame('App\Entity\Admin', $container->getParameter('hgabka_node.user_entity_class'));
        $this->assertTrue($container->getParameter('hgabka_node.lock_enabled'));
        $this->assertSame([5, 20], [$container->getParameter('hgabka_node.lock_check_interval'), $container->getParameter('hgabka_node.lock_threshold')]);
        $this->assertSame('/{url}', $container->getParameter('hgabka_node.route_config')['pattern']['default']);
        $this->assertSame(PagesConfiguration::class, $container->getDefinition('hgabka_node.pages_configuration')->getClass());
        $this->assertSame('Home', $container->getDefinition('hgabka_node.pages_configuration')->getArgument(0)['App\Home']['name']);
        $this->assertContains('@HgabkaNode/Form/formWidgets.html.twig', $container->getParameter('twig.form.resources'));
    }

    /**
     * The interfaces of the bundle are in a directory that no service resource loads, so an attribute on them is not
     * seen: the tags of the implementations come from the autoconfiguration registered here.
     */
    public function testImplementationsOfTheInterfacesOfTheBundleAreTaggedByAutoconfiguration(): void
    {
        $container = $this->container();

        new HgabkaNodeExtension()->load([['pages' => ['App\Home' => ['name' => 'Home']]]], $container);

        $instanceof = $container->getAutoconfiguredInstanceof();
        $this->assertArrayHasKey('hgabka_node.page_normalizer', $instanceof[PageNormalizerInterface::class]->getTags());
        $this->assertArrayHasKey('hgabka_node.copy_translation_provider', $instanceof[CopyTranslationProviderInterface::class]->getTags());
    }

    public function testPrependConfiguresTheTwigGlobalsOnly(): void
    {
        $container = new ContainerBuilder();
        $container->prependExtensionConfig('hgabka_node', ['publish_later_stepping' => '30']);

        new HgabkaNodeExtension()->prepend($container);

        $this->assertSame([], $container->getExtensionConfig('cmf_routing'));
        $globals = $container->getExtensionConfig('twig')[0]['globals'];
        $this->assertTrue($globals['nodebundleisactive']);
        $this->assertSame('30', $globals['publish_later_stepping']);
        $this->assertSame('15', $globals['unpublish_later_stepping']);
    }

    public function testCompilerPassPointsTheRouterAliasAtTheChainRouter(): void
    {
        $container = new ContainerBuilder();

        new HgabkaNodeExtension()->process($container);

        $this->assertSame(ChainRouter::class, $container->getDefinition('hgabka_node.chain_router')->getClass());
        $this->assertSame('hgabka_node.chain_router', (string) $container->getAlias('router'));
        $this->assertTrue($container->getAlias('router')->isPublic());
        $this->assertSame('setContext', $container->getDefinition('hgabka_node.chain_router')->getMethodCalls()[0][0]);
    }

    public function testTheMakerIsATaggedServiceWhenTheMakerBundleIsThere(): void
    {
        if (!class_exists(AbstractMaker::class)) {
            $this->markTestSkipped('symfony/maker-bundle is not installed.');
        }

        $container = $this->container();
        new HgabkaNodeExtension()->load([['pages' => ['App\Home' => ['name' => 'Home']]]], $container);

        $this->assertTrue($container->hasDefinition(MakePage::class));
        $this->assertArrayHasKey('maker.command', $container->getDefinition(MakePage::class)->getTags());
    }
}
