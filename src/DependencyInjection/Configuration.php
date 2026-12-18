<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace ACSEO\SyliusTypesense\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Configuration of the plugin:
 *
 *     acseo_sylius_typesense:
 *         query_by: [code, translations, taxons] # keyword fields of the Typesense products collection
 *         drop_tokens_threshold: 0 # keyword guard: never drop words of the query to find more results
 *         semantic_search:
 *             enabled: false
 *             field: embedding # auto-embedding field of the Typesense products collection
 *             distance_threshold: 0.22 # semantic guard: maximum vector distance of a result (depends on the model, calibrate it)
 *         shop_filters: # fields of the products collection restricting shop searches (null disables a filter)
 *             enabled_field: enabled # bool
 *             channel_field: channel_codes # collection of channel codes
 *             locale_field: translation_locales # collection of the locales the product is translated in
 *             taxon_field: taxon_codes # collection of taxon codes
 */
final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('acseo_sylius_typesense');

        $treeBuilder->getRootNode()
            ->children()
                ->arrayNode('query_by')
                    ->info('Keyword fields of the Typesense products collection to search in.')
                    ->requiresAtLeastOneElement()
                    ->scalarPrototype()->cannotBeEmpty()->end()
                    ->defaultValue(['code', 'translations', 'taxons'])
                ->end()
                ->integerNode('drop_tokens_threshold')
                    ->info('Keyword relevance guard: Typesense drops words of the query when there are fewer results than this. 0 keeps only products matching every word.')
                    ->min(0)
                    ->defaultValue(0)
                ->end()
                ->arrayNode('shop_filters')
                    ->info('Fields of the Typesense products collection restricting shop searches to what the shop lists (null disables a filter). Admin searches are not filtered.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('enabled_field')
                            ->info('Bool field: product enabled.')
                            ->defaultValue('enabled')
                        ->end()
                        ->scalarNode('channel_field')
                            ->info('Collection field of the product channel codes.')
                            ->defaultValue('channel_codes')
                        ->end()
                        ->scalarNode('locale_field')
                            ->info('Collection field of the locales the product is translated in.')
                            ->defaultValue('translation_locales')
                        ->end()
                        ->scalarNode('taxon_field')
                            ->info('Collection field of the product taxon codes, used on taxon pages.')
                            ->defaultValue('taxon_codes')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('semantic_search')
                    ->info('Hybrid (keyword + vector) search on an auto-embedding field of the products collection.')
                    ->canBeEnabled()
                    ->children()
                        ->scalarNode('field')
                            ->info('Name of the auto-embedding field of the Typesense products collection.')
                            ->cannotBeEmpty()
                            ->defaultValue('embedding')
                        ->end()
                        ->floatNode('distance_threshold')
                            ->info('Semantic relevance guard: maximum vector distance (0 to 2, lower is stricter) of a product found by meaning only. Depends on the embedding model: 0.22 suits ts/e5-small.')
                            ->min(0.0)
                            ->max(2.0)
                            ->defaultValue(0.22)
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
