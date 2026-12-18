<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\ACSEO\SyliusTypesense\Unit\Resolver;

use ACSEO\SyliusTypesense\Manager\ProductSearchManager;
use ACSEO\SyliusTypesense\Resolver\TypesenseResourcesResolver;
use ACSEO\SyliusTypesense\Search\ShopProductFilterBuilder;
use ACSEO\TypesenseBundle\Finder\TypesenseResponse;
use ACSEO\TypesenseBundle\Manager\CollectionManager;
use Pagerfanta\Pagerfanta;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;
use Sylius\Bundle\CoreBundle\SectionResolver\SectionProviderInterface;
use Sylius\Bundle\ResourceBundle\Controller\RequestConfiguration;
use Sylius\Bundle\ResourceBundle\Controller\ResourcesResolverInterface;
use Sylius\Bundle\ShopBundle\SectionResolver\ShopSection;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Grid\Provider\GridProviderInterface;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Sylius\Resource\Metadata\MetadataInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class TypesenseResourcesResolverTest extends TestCase
{
    private ResourcesResolverInterface&MockObject $decoratedResolver;

    private ProductSearchManager&MockObject $searchManager;

    private LoggerInterface&MockObject $logger;

    protected function setUp(): void
    {
        $this->decoratedResolver = $this->createMock(ResourcesResolverInterface::class);
        $this->searchManager = $this->createMock(ProductSearchManager::class);
        $this->logger = $this->createMock(LoggerInterface::class);
    }

    public function testItDelegatesListingsWithoutSearchValue(): void
    {
        $this->decoratedResolver->method('getResources')->willReturn(['doctrine']);
        $this->searchManager->expects(self::never())->method('countResults');

        self::assertSame(['doctrine'], $this->getResources(new Request()));
    }

    public function testItFetchesTheRequestedPageOnceFromTypesense(): void
    {
        $products = [new stdClass()];
        $this->searchManager->method('countResults')->willReturn(10);
        $this->searchManager->expects(self::once())
            ->method('search')
            ->with('shirt', 2, 9, 'enabled:=true')
            ->willReturn((new TypesenseResponse(['found' => 10, 'hits' => []]))->setHydratedHits($products)->setHydrated(true))
        ;

        $paginator = $this->getResources($this->searchRequest(['page' => '2']));

        self::assertInstanceOf(Pagerfanta::class, $paginator);
        // What Sylius' ResourcesCollectionProvider does afterwards: served from the adapter.
        $paginator->setMaxPerPage(9);
        $paginator->setCurrentPage(2);
        self::assertSame($products, iterator_to_array($paginator->getCurrentPageResults()));
    }

    public function testItFallsBackWhenTheTypesensePageQueryFails(): void
    {
        $this->searchManager->method('countResults')->willReturn(10);
        $this->searchManager->method('search')->willThrowException(new RuntimeException('Typesense timeout'));
        $this->decoratedResolver->method('getResources')->willReturn(['doctrine']);
        $this->logger->expects(self::once())->method('warning');

        self::assertSame(['doctrine'], $this->getResources($this->searchRequest()));
    }

    public function testItKeepsTheNotFoundOfAnUnknownTaxon(): void
    {
        $this->decoratedResolver->expects(self::never())->method('getResources');

        $this->expectException(NotFoundHttpException::class);
        $this->getResources($this->searchRequest(attributes: ['slug' => 'unknown']));
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $attributes
     */
    private function searchRequest(array $query = [], array $attributes = []): Request
    {
        return new Request(['criteria' => ['search' => ['value' => ' shirt ']]] + $query, attributes: $attributes);
    }

    private function getResources(Request $request): mixed
    {
        $metadata = $this->createStub(MetadataInterface::class);
        $metadata->method('getClass')->willReturn('App\Product');

        $configuration = $this->createStub(RequestConfiguration::class);
        $configuration->method('getRequest')->willReturn($request);
        $configuration->method('getMetadata')->willReturn($metadata);
        $configuration->method('hasGrid')->willReturn(false);
        $configuration->method('getPaginationMaxPerPage')->willReturn(9);

        $collectionManager = $this->createStub(CollectionManager::class);
        $collectionManager->method('getManagedClassNames')->willReturn(['products' => 'App\Product']);

        $resolver = new TypesenseResourcesResolver(
            $this->decoratedResolver,
            $this->createStub(GridProviderInterface::class),
            $collectionManager,
            $this->searchManager,
            $this->shopFilterBuilder(),
            $this->logger,
        );

        return $resolver->getResources($configuration, $this->createStub(RepositoryInterface::class));
    }

    private function shopFilterBuilder(): ShopProductFilterBuilder
    {
        $sectionProvider = $this->createStub(SectionProviderInterface::class);
        $sectionProvider->method('getSection')->willReturn(new ShopSection());
        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn('WEB');
        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willReturn($channel);
        $localeContext = $this->createStub(LocaleContextInterface::class);
        $localeContext->method('getLocaleCode')->willReturn('en_US');

        return new ShopProductFilterBuilder(
            $sectionProvider,
            $channelContext,
            $localeContext,
            $this->createStub(TaxonRepositoryInterface::class),
            ['enabled_field' => 'enabled', 'channel_field' => null, 'locale_field' => null, 'taxon_field' => null],
            false,
        );
    }
}
