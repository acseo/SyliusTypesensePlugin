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
 *         search_limit: 9 # number of products per search page
 */
final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('acseo_sylius_typesense');

        $treeBuilder->getRootNode()
            ->children()
                ->integerNode('search_limit')
                    ->info('Number of products per page of search results.')
                    ->min(1)
                    ->defaultValue(9)
                ->end()
            ->end()
        ;

        return $treeBuilder;
    }
}
