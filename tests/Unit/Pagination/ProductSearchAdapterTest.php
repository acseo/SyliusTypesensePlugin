<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\ACSEO\SyliusTypesense\Unit\Pagination;

use ACSEO\SyliusTypesense\Manager\ProductSearchManager;
use ACSEO\SyliusTypesense\Pagination\ProductSearchAdapter;
use ACSEO\TypesenseBundle\Finder\TypesenseResponse;
use InvalidArgumentException;
use Pagerfanta\Pagerfanta;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ProductSearchAdapterTest extends TestCase
{
    private ProductSearchManager&MockObject $searchManager;

    protected function setUp(): void
    {
        $this->searchManager = $this->createMock(ProductSearchManager::class);
    }

    public function testItCountsResultsWithoutHydratingAndOnlyOnce(): void
    {
        $this->searchManager->expects(self::once())->method('countResults')->with('shirt')->willReturn(87);
        $this->searchManager->expects(self::never())->method('search');

        $adapter = new ProductSearchAdapter($this->searchManager, 'shirt');

        self::assertSame(87, $adapter->getNbResults());
        self::assertSame(87, $adapter->getNbResults());
    }

    public function testItConvertsTheOffsetIntoATypesensePage(): void
    {
        $products = [new stdClass(), new stdClass()];
        $this->searchManager->expects(self::once())
            ->method('search')
            ->with('shirt', 3, 9)
            ->willReturn($this->hydratedResponse($products, 20))
        ;

        $adapter = new ProductSearchAdapter($this->searchManager, 'shirt');

        self::assertSame($products, $adapter->getSlice(18, 9));
    }

    public function testItPassesTheFilterToEveryQuery(): void
    {
        $this->searchManager->expects(self::once())->method('countResults')->with('shirt', 'enabled:=true')->willReturn(1);
        $this->searchManager->expects(self::once())
            ->method('search')
            ->with('shirt', 1, 9, 'enabled:=true')
            ->willReturn($this->hydratedResponse([], 1))
        ;

        $adapter = new ProductSearchAdapter($this->searchManager, 'shirt', 'enabled:=true');
        $adapter->getNbResults();
        $adapter->getSlice(0, 9);
    }

    public function testItServesTheLastFetchedPageWithoutQueryingAgain(): void
    {
        $products = [new stdClass()];
        $this->searchManager->expects(self::once())->method('search')->willReturn($this->hydratedResponse($products, 1));

        $adapter = new ProductSearchAdapter($this->searchManager, 'shirt');

        self::assertSame($products, $adapter->getSlice(9, 9));
        self::assertSame($products, $adapter->getSlice(9, 9));
    }

    public function testItReusesTheTotalOfTheLastPageQuery(): void
    {
        $this->searchManager->method('search')->willReturn($this->hydratedResponse([], 42));
        $this->searchManager->expects(self::never())->method('countResults');

        $adapter = new ProductSearchAdapter($this->searchManager, 'shirt');
        $adapter->getSlice(0, 9);

        self::assertSame(42, $adapter->getNbResults());
    }

    public function testItReturnsNoResultsWhenTypesenseHasNoHits(): void
    {
        $this->searchManager->method('search')->willReturn(new TypesenseResponse(['found' => 0]));

        $adapter = new ProductSearchAdapter($this->searchManager, 'shirt');

        self::assertSame([], $adapter->getSlice(0, 9));
        self::assertSame(0, $adapter->getNbResults());
    }

    public function testItDoesNotQueryForAnEmptySlice(): void
    {
        $this->searchManager->expects(self::never())->method('search');

        $adapter = new ProductSearchAdapter($this->searchManager, 'shirt');

        self::assertSame([], $adapter->getSlice(0, 0));
    }

    public function testItRejectsAnOffsetThatIsNotAPageBoundary(): void
    {
        $adapter = new ProductSearchAdapter($this->searchManager, 'shirt');

        $this->expectException(InvalidArgumentException::class);
        $adapter->getSlice(5, 9);
    }

    public function testItWorksWithPagerfantaLikeASyliusGrid(): void
    {
        $products = [new stdClass()];
        $this->searchManager->method('countResults')->willReturn(19);
        $this->searchManager->expects(self::once())
            ->method('search')
            ->with('shirt', 3, 9)
            ->willReturn($this->hydratedResponse($products, 19))
        ;

        $paginator = new Pagerfanta(new ProductSearchAdapter($this->searchManager, 'shirt'));
        $paginator->setMaxPerPage(9);
        $paginator->setCurrentPage(3);

        self::assertSame(3, $paginator->getNbPages());
        self::assertSame($products, iterator_to_array($paginator->getCurrentPageResults()));
    }

    /**
     * @param list<object> $products
     */
    private function hydratedResponse(array $products, int $found): TypesenseResponse
    {
        return (new TypesenseResponse(['found' => $found, 'hits' => []]))
            ->setHydratedHits($products)
            ->setHydrated(true)
        ;
    }
}
