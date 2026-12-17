<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace ACSEO\SyliusTypesense\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Loads the plugin services and its "acseo_sylius_typesense" configuration.
 *
 * Exposes the "acseo_sylius_typesense.search_limit" container parameter and
 * "acseo_sylius_typesense.search_parameters", the Typesense search parameters
 * (query_by, relevance guards) built from the configuration.
 */
final class ACSEOSyliusTypesenseExtension extends Extension
{
    /**
     * @param array<array<string, mixed>> $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        $container->setParameter('acseo_sylius_typesense.search_limit', $config['search_limit']);
        $container->setParameter('acseo_sylius_typesense.search_parameters', $this->buildSearchParameters($config));

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yaml');
    }

    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, int|string>
     */
    private function buildSearchParameters(array $config): array
    {
        /** @var list<string> $queryBy */
        $queryBy = $config['query_by'];
        $parameters = ['drop_tokens_threshold' => (int) $config['drop_tokens_threshold']];

        /** @var array{enabled: bool, field: string, distance_threshold: float} $semantic */
        $semantic = $config['semantic_search'];
        if ($semantic['enabled']) {
            $queryBy[] = $semantic['field'];
            $parameters['vector_query'] = \sprintf(
                '%s:([], distance_threshold:%s)',
                $semantic['field'],
                rtrim(rtrim(number_format($semantic['distance_threshold'], 4, '.', ''), '0'), '.'),
            );
        }

        return ['query_by' => implode(',', array_unique($queryBy))] + $parameters;
    }
}
