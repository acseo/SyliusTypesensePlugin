<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace ACSEO\SyliusTypesense\Resolver;

use ACSEO\SyliusTypesense\Manager\ProductSearchManager;
use ACSEO\SyliusTypesense\Pagination\ProductSearchAdapter;
use ACSEO\SyliusTypesense\Search\ShopProductFilterBuilder;
use ACSEO\TypesenseBundle\Manager\CollectionManager;
use Pagerfanta\Pagerfanta;
use Psr\Log\LoggerInterface;
use Sylius\Bundle\ResourceBundle\Controller\RequestConfiguration;
use Sylius\Bundle\ResourceBundle\Controller\ResourcesResolverInterface;
use Sylius\Bundle\ResourceBundle\Grid\View\ResourceGridView;
use Sylius\Component\Grid\Parameters;
use Sylius\Component\Grid\Provider\GridProviderInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\Request;
use Throwable;

#[AsDecorator('sylius.resource_controller.resources_resolver')]
#[AutoconfigureTag('container.decorator')]
class TypesenseResourcesResolver implements ResourcesResolverInterface
{
    private ResourcesResolverInterface $decoratedResolver;

    private GridProviderInterface $gridProvider;

    private CollectionManager $collectionManager;

    private ProductSearchManager $productSearchManager;

    public function __construct(
        #[AutowireDecorated]
        ResourcesResolverInterface $decoratedResolver,
        GridProviderInterface $gridProvider,
        CollectionManager $collectionManager,
        ProductSearchManager $productSearchManager,
        private readonly ShopProductFilterBuilder $shopProductFilterBuilder,
        private readonly LoggerInterface $logger,
    ) {
        $this->decoratedResolver = $decoratedResolver;
        $this->gridProvider = $gridProvider;
        $this->collectionManager = $collectionManager;
        $this->productSearchManager = $productSearchManager;
    }

    /**
     * Uses Typesense only for a full-text search (criteria[search][value]) on a
     * model managed by the Typesense bundle. Any other listing (taxon pages,
     * admin grids without search…) is delegated to the decorated resolver, so
     * that grid filters and pagination keep working.
     *
     * Shop searches are restricted by ShopProductFilterBuilder (channel, enabled, taxon).
     *
     * @phpstan-ignore-next-line
     */
    public function getResources(RequestConfiguration $requestConfiguration, RepositoryInterface $repository)
    {
        $queryValue = $this->getSearchQueryValue($requestConfiguration->getRequest());
        if (null === $queryValue || !$this->hasTypesenseResources($requestConfiguration)) {
            return $this->getDecoratedResources($requestConfiguration, $repository);
        }

        // Outside the try: an unknown taxon must end in a 404, not in the Doctrine fallback.
        $filterBy = $this->shopProductFilterBuilder->build($requestConfiguration->getRequest());

        try {
            $paginator = new Pagerfanta(new ProductSearchAdapter($this->productSearchManager, $queryValue, $filterBy));
            $paginator->setNormalizeOutOfRangePages(true);
            // Page and limit are applied afterwards by Sylius (ResourcesCollectionProvider),
            // which then fetches the current page: count now so that a Typesense failure
            // is caught here and falls back to the decorated resolver.
            $paginator->getNbResults();

            if ($requestConfiguration->hasGrid()) {
                return $this->buildGridView($requestConfiguration, $paginator);
            }

            return $paginator;
        } catch (Throwable $e) {
            $this->logger->warning('Typesense search failed, falling back to the decorated resources resolver.', [
                'exception' => $e,
            ]);

            return $this->getDecoratedResources($requestConfiguration, $repository);
        }
    }

    /** @phpstan-ignore-next-line */
    private function getDecoratedResources(RequestConfiguration $requestConfiguration, RepositoryInterface $repository)
    {
        return $this->decoratedResolver->getResources($requestConfiguration, $repository);
    }

    private function hasTypesenseResources(RequestConfiguration $requestConfiguration): bool
    {
        /** @phpstan-ignore-next-line */
        $currentModel = $requestConfiguration->getMetadata()?->getClass('model');

        return \in_array($currentModel, $this->collectionManager->getManagedClassNames(), true);
    }

    /**
     * Returns the trimmed full-text search value of the grid, or null when there is none.
     */
    private function getSearchQueryValue(Request $request): ?string
    {
        $value = $request->query->all()['criteria']['search']['value'] ?? null;
        if (!\is_string($value) || '' === trim($value)) {
            return null;
        }

        return trim($value);
    }

    /**
     * @param Pagerfanta<object> $paginator
     *
     * @phpstan-ignore-next-line
     */
    private function buildGridView(RequestConfiguration $requestConfiguration, Pagerfanta $paginator)
    {
        $gridDefinition = $this->gridProvider->get($requestConfiguration->getGrid());
        $parameters = new Parameters($requestConfiguration->getRequest()->query->all());

        $newGridView = new ResourceGridView(
            $paginator,
            $gridDefinition,
            $parameters,
            $requestConfiguration->getMetadata(),
            $requestConfiguration
        );

        return $requestConfiguration->isHtmlRequest() ? $newGridView : $newGridView->getData();
    }
}
