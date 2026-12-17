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
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\Yaml\Yaml;

/**
 * Loads the plugin services and its "acseo_sylius_typesense" configuration.
 *
 * Exposes "acseo_sylius_typesense.search_parameters", the Typesense search
 * parameters (query_by, relevance guards) built from the configuration,
 * "acseo_sylius_typesense.shop_filter_fields" (see ShopProductFilterBuilder), and
 * prepends the plugin grid and Twig hooks (Resources/config/app/*.yaml), which
 * applications can still override with their own configuration.
 */
final class ACSEOSyliusTypesenseExtension extends Extension implements PrependExtensionInterface
{
    private const PREPENDED_CONFIG_FILES = ['grids.yaml', 'twig_hooks.yaml'];

    public function prepend(ContainerBuilder $container): void
    {
        foreach (self::PREPENDED_CONFIG_FILES as $file) {
            $path = __DIR__ . '/../Resources/config/app/' . $file;
            $container->fileExists($path);

            /** @var array<string, array<string, mixed>> $config */
            $config = Yaml::parseFile($path);
            foreach ($config as $extension => $extensionConfig) {
                $container->prependExtensionConfig($extension, $extensionConfig);
            }
        }
    }

    /**
     * @param array<array<string, mixed>> $configs
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        $container->setParameter('acseo_sylius_typesense.search_parameters', $this->buildSearchParameters($config));
        $container->setParameter('acseo_sylius_typesense.shop_filter_fields', $config['shop_filters']);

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
