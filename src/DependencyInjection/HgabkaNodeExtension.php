<?php

namespace Hgabka\NodeBundle\DependencyInjection;

use Exception;
use Hgabka\LoggerBundle\Event\LogActionEvent;
use Hgabka\NodeBundle\Api\PageNormalizerInterface;
use Hgabka\NodeBundle\DependencyInjection\Compiler\RegisterRoutersPass;
use Hgabka\NodeBundle\EventListener\AuditLogSubscriber;
use Hgabka\NodeBundle\Helper\CopyTranslation\CopyTranslationProviderInterface;
use Hgabka\NodeBundle\Helper\PagesConfiguration;
use Hgabka\NodeBundle\Router\ChainRouter;
use Symfony\Bundle\MakerBundle\Maker\AbstractMaker;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\BadMethodCallException;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Exception\LogicException;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader;
use Symfony\Component\DependencyInjection\Reference;

/**
 * This is the class that loads and manages your bundle configuration.
 *
 * To learn more see {@link http://symfony.com/doc/current/cookbook/bundles/extension.html}
 */
class HgabkaNodeExtension extends Extension implements PrependExtensionInterface, CompilerPassInterface
{
    /**
     * {@inheritdoc}
     *
     * @throws Exception
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $loader = new Loader\YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));

        $formResources = $container->getParameter('twig.form.resources');
        $container->setParameter('twig.form.resources', array_merge(
            is_array($formResources) ? $formResources : [],
            ['@HgabkaNode/Form/formWidgets.html.twig']
        ));

        $container->setDefinition('hgabka_node.pages_configuration', new Definition(
            PagesConfiguration::class,
            [$config['pages']]
        ));

        $container->setParameter('hgabka_node.trash_purge_role', $config['trash_purge_role']);
        $container->setParameter('hgabka_node.audit_log', $config['audit_log']);
        $container->setParameter('hgabka_node.show_add_homepage', $config['show_add_homepage']);
        $container->setParameter('hgabka_node.show_duplicate_with_children', $config['show_duplicate_with_children']);
        $container->setParameter('hgabka_node.improved_url_chooser', $config['improved_url_chooser']);
        $container->setParameter('hgabka_node.lock_check_interval', $config['lock']['check_interval']);
        $container->setParameter('hgabka_node.lock_threshold', $config['lock']['threshold']);
        $container->setParameter('hgabka_node.lock_enabled', $config['lock']['enabled']);
        $container->setParameter('hgabka_node.auto_redirect', $config['auto_redirect']);
        $container->setParameter('hgabka_node.user_entity_class', $config['user_entity_class']);
        $container->setParameter('hgabka_node.route_config', $config['route']);
        $container->setParameter('hgabka_node.route_strategy', $config['route']['strategy']);
        $container->setParameter('hgabka_node.api.cache_max_age', $config['api']['cache_max_age']);
        $container->setParameter('hgabka_node.api.frontend_url', $config['api']['frontend_url']);
        $container->setParameter('hgabka_node.api.preview_url', $config['api']['preview_url']);
        $container->setParameter('hgabka_node.version_compare.content_selector', $config['version_compare']['content_selector']);
        $container->registerForAutoconfiguration(PageNormalizerInterface::class)->addTag('hgabka_node.page_normalizer');
        $container->registerForAutoconfiguration(CopyTranslationProviderInterface::class)->addTag('hgabka_node.copy_translation_provider');

        $container->setParameter('hgabka_node.link_check_ignored_entities', $config['link_check_ignored_entities']);

        $loader->load('services.yaml');

        if ($config['audit_log']) {
            if (!class_exists(LogActionEvent::class)) {
                throw new LogicException('hgabka_node.audit_log needs hgabka/logger-bundle ^8.12.');
            }

            $container->register(AuditLogSubscriber::class, AuditLogSubscriber::class)
                ->setArguments([new Reference('event_dispatcher'), new Reference('request_stack')])
                ->addTag('kernel.event_subscriber');
        }

        // the maker needs the MakerBundle, a development dependency of the project
        if (class_exists(AbstractMaker::class)) {
            $loader->load('maker.yaml');
        }
    }

    /**
     * @throws BadMethodCallException
     */
    public function prepend(ContainerBuilder $container): void
    {
        $configs = $container->getExtensionConfig($this->getAlias());
        $config = $this->processConfiguration(new Configuration(), $configs);

        // set twig global params
        $twigConfig['globals']['nodebundleisactive'] = true;
        $twigConfig['globals']['publish_later_stepping'] = $config['publish_later_stepping'];
        $twigConfig['globals']['unpublish_later_stepping'] = $config['unpublish_later_stepping'];
        $container->prependExtensionConfig('twig', $twigConfig);
    }

    /**
     * @throws BadMethodCallException
     * @throws InvalidArgumentException
     */
    public function process(ContainerBuilder $container): void
    {
        // the chain router replaces the Symfony router: it tries "router.default", the node slug router and every
        // other service tagged "router" by priority (see RegisterRoutersPass)
        $container->setDefinition(RegisterRoutersPass::CHAIN_ROUTER, new Definition(ChainRouter::class)
            ->setArguments([new Reference('logger', ContainerInterface::IGNORE_ON_INVALID_REFERENCE)])
            ->addMethodCall('setContext', [new Reference('router.request_context')])
            ->setPublic(true));
        new RegisterRoutersPass()->process($container);
        $container->setAlias('router', RegisterRoutersPass::CHAIN_ROUTER)->setPublic(true);
    }
}
