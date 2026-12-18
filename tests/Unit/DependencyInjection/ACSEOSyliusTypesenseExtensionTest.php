<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\ACSEO\SyliusTypesense\Unit\DependencyInjection;

use ACSEO\SyliusTypesense\DependencyInjection\ACSEOSyliusTypesenseExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class ACSEOSyliusTypesenseExtensionTest extends TestCase
{
    public function testItSearchesKeywordsOnlyWithAStrictGuardByDefault(): void
    {
        $container = $this->load([]);

        self::assertSame([
            'query_by' => 'code,translations,taxons',
            'drop_tokens_threshold' => 0,
        ], $container->getParameter('acseo_sylius_typesense.search_parameters'));
        self::assertSame(
            ['enabled_field' => 'enabled', 'channel_field' => 'channel_codes', 'locale_field' => 'translation_locales', 'taxon_field' => 'taxon_codes'],
            $container->getParameter('acseo_sylius_typesense.shop_filter_fields'),
        );
    }

    public function testItAddsTheEmbeddingFieldAndADistanceThresholdForSemanticSearch(): void
    {
        $container = $this->load([
            'query_by' => ['code', 'translations'],
            'drop_tokens_threshold' => 1,
            'semantic_search' => ['field' => 'vector', 'distance_threshold' => 0.25],
        ]);

        self::assertSame([
            'query_by' => 'code,translations,vector',
            'drop_tokens_threshold' => 1,
            'vector_query' => 'vector:([], distance_threshold:0.25)',
        ], $container->getParameter('acseo_sylius_typesense.search_parameters'));
    }

    public function testItEnablesSemanticSearchWithDefaults(): void
    {
        $container = $this->load(['semantic_search' => true]);

        self::assertSame([
            'query_by' => 'code,translations,taxons,embedding',
            'drop_tokens_threshold' => 0,
            'vector_query' => 'embedding:([], distance_threshold:0.22)',
        ], $container->getParameter('acseo_sylius_typesense.search_parameters'));
    }

    public function testItRejectsADistanceThresholdOutOfRange(): void
    {
        $this->expectException(InvalidConfigurationException::class);

        $this->load(['semantic_search' => ['distance_threshold' => 3]]);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function load(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        (new ACSEOSyliusTypesenseExtension())->load([$config], $container);

        return $container;
    }
}
