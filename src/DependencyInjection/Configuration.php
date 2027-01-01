<?php

namespace Hgabka\NodeBundle\DependencyInjection;

use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * This is the class that validates and merges configuration from your app/config files.
 *
 * To learn more see {@link http://symfony.com/doc/current/cookbook/bundles/extension.html#cookbook-bundles-extension-config-class}
 */
readonly class Configuration implements ConfigurationInterface
{
    /**
     * {@inheritdoc}
     *
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('hgabka_node');
        $root = $treeBuilder->getRootNode();

        // @var ArrayNodeDefinition $pages
        $root
            ->children()
                ->arrayNode('pages')
                    ->prototype('array')
                        ->children()
                            ->scalarNode('name')->isRequired()->end()
                            ->scalarNode('search_type')->end()
                            ->booleanNode('structure_node')->end()
                            ->booleanNode('indexable')->end()
                            ->scalarNode('icon')->defaultNull()->end()
                            ->scalarNode('hidden_from_tree')->end()
                            ->booleanNode('is_homepage')->end()
                            ->arrayNode('allowed_children')
                                ->prototype('array')
                                    ->beforeNormalization()
                                        ->ifString()->then(static function ($v) { return ['class' => $v]; })
                                    ->end()
                                    ->children()
                                        ->scalarNode('class')->isRequired()->end()
                                        ->scalarNode('name')->end()
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('route')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('pattern')
                            ->cannotBeEmpty()
                            ->defaultValue(['default' => '/{url}'])
                            ->beforeNormalization()
                                ->ifString()->then(static function ($v) { return ['default' => $v]; })
                            ->end()
                            ->useAttributeAsKey('name')
                                   ->prototype('scalar')->end()
                        ->end()
                        ->scalarNode('strategy')->cannotBeEmpty()->defaultValue('prefix_except_default')->end()
                    ->end()
                ->end()
                ->arrayNode('api')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('cache_max_age')->min(0)->defaultValue(300)->end()
                        ->scalarNode('frontend_url')
                            ->info('Address of the frontend, for the canonical and JSON-LD addresses of the API (e.g. https://example.com). Empty: this site')
                            ->defaultNull()
                        ->end()
                        ->scalarNode('preview_url')
                            ->info('Address of the frontend that shows the preview of a page from the API: {token}, {locale} and {slug} are replaced. Empty: the preview opens on the Symfony site')
                            ->defaultNull()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('version_compare')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('content_selector')
                            ->info('CSS selector of the content of a page: only this part is compared (the body if nothing matches)')
                            ->cannotBeEmpty()
                            ->defaultValue('main')
                        ->end()
                    ->end()
                ->end()
                ->scalarNode('publish_later_stepping')->defaultValue('15')->end()
                ->scalarNode('unpublish_later_stepping')->defaultValue('15')->end()
                ->scalarNode('user_entity_class')->defaultValue('App\Entity\User')->end()
                ->booleanNode('auto_redirect')
                    ->info('A changed URL of a public page leaves a permanent redirect behind (needs hgabka/settings-bundle ^8.13)')
                    ->defaultTrue()
                ->end()
                ->arrayNode('link_check_ignored_entities')
                    ->info('class names or namespace prefixes (with a closing backslash) not searched for broken links')
                    ->scalarPrototype()->end()
                ->end()
                ->booleanNode('audit_log')
                    ->info('What is done with the pages is written into the action log (needs hgabka/logger-bundle ^8.12)')
                    ->defaultFalse()
                ->end()
                ->scalarNode('trash_purge_role')
                    ->info('Who may delete the pages of the trash for good')
                    ->defaultValue('ROLE_SUPER_ADMIN')
                ->end()
                ->booleanNode('show_add_homepage')->defaultTrue()->end()
                ->booleanNode('show_duplicate_with_children')->defaultFalse()->end()
                ->booleanNode('improved_url_chooser')->defaultFalse()->end()
                ->arrayNode('lock')
                    ->addDefaultsIfNotSet()
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('check_interval')->defaultValue(15)->end()
                        ->scalarNode('threshold')->defaultValue(35)->end()
                        ->booleanNode('enabled')->defaultFalse()->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
