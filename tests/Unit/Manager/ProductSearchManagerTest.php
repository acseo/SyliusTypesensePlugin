<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\ACSEO\SyliusTypesense\Unit\Manager;

use ACSEO\SyliusTypesense\Manager\ProductSearchManager;
use ACSEO\TypesenseBundle\Finder\CollectionFinderInterface;
use ACSEO\TypesenseBundle\Finder\TypesenseQuery;
use ACSEO\TypesenseBundle\Finder\TypesenseResponse;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class ProductSearchManagerTest extends TestCase
{
    public function testItSearchesWithTheConfiguredParametersPageAndLimit(): void
    {
        $response = new TypesenseResponse(['found' => 3]);
        $finder = $this->createMock(CollectionFinderInterface::class);
        $finder->expects(self::once())
            ->method('query')
            ->with(self::callback(static fn (TypesenseQuery $query): bool => [
                'q' => 'shirt',
                'query_by' => 'code,embedding',
                'drop_tokens_threshold' => 0,
                'vector_query' => 'embedding:([], distance_threshold:0.3)',
                'prefix' => true,
                'page' => 2,
                'per_page' => 9,
            ] === $query->getParameters()))
            ->willReturn($response)
        ;

        $manager = new ProductSearchManager($finder, [
            'query_by' => 'code,embedding',
            'drop_tokens_threshold' => 0,
            'vector_query' => 'embedding:([], distance_threshold:0.3)',
        ]);

        self::assertSame($response, $manager->search('shirt', 2, 9));
    }

    public function testItAddsTheFilter(): void
    {
        $finder = $this->createMock(CollectionFinderInterface::class);
        $finder->expects(self::once())
            ->method('rawQuery')
            ->with(self::callback(static fn (TypesenseQuery $query): bool => 'enabled:=true' === ($query->getParameters()['filter_by'] ?? null)))
            ->willReturn(new TypesenseResponse(['found' => 1]))
        ;

        $manager = new ProductSearchManager($finder, ['query_by' => 'code']);

        self::assertSame(1, $manager->countResults('shirt', 'enabled:=true'));
    }

    public function testItCountsWithARawQuery(): void
    {
        $finder = $this->createMock(CollectionFinderInterface::class);
        $finder->expects(self::never())->method('query');
        $finder->expects(self::once())->method('rawQuery')->willReturn(new TypesenseResponse(['found' => 42]));

        $manager = new ProductSearchManager($finder, ['query_by' => 'code']);

        self::assertSame(42, $manager->countResults('shirt'));
    }

    public function testItRejectsAnUnexpectedFinderResponse(): void
    {
        $finder = $this->createMock(CollectionFinderInterface::class);
        $finder->method('query')->willReturn(null);

        $manager = new ProductSearchManager($finder, ['query_by' => 'code']);

        $this->expectException(UnexpectedValueException::class);
        $manager->search('shirt', 1, 9);
    }

    public function testItRejectsAResponseWithoutResultFromAnUnconfiguredClient(): void
    {
        $finder = $this->createStub(CollectionFinderInterface::class);
        $finder->method('rawQuery')->willReturn(new TypesenseResponse(null));

        $manager = new ProductSearchManager($finder, ['query_by' => 'code']);

        $this->expectException(UnexpectedValueException::class);
        $manager->countResults('shirt');
    }
}
