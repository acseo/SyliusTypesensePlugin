<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace ACSEO\SyliusTypesense\Manager;

use ACSEO\TypesenseBundle\Finder\CollectionFinderInterface;
use ACSEO\TypesenseBundle\Finder\TypesenseQuery;
use ACSEO\TypesenseBundle\Finder\TypesenseResponse;
use UnexpectedValueException;

class ProductSearchManager
{
    /**
     * @param array<string, int|string> $searchParameters Typesense search parameters built from the
     *                                                    plugin configuration: query_by (required) and
     *                                                    the relevance guards (drop_tokens_threshold,
     *                                                    vector_query)
     */
    public function __construct(
        private readonly CollectionFinderInterface $productFinder,
        private readonly array $searchParameters,
    ) {
    }

    /**
     * Runs a full-text search on the Typesense products collection.
     *
     * The returned response is hydrated: getResults() yields the matching
     * Doctrine product entities, getFound() the total number of hits.
     *
     * @param string|null $filterBy Typesense filter_by expression (see ShopProductFilterBuilder)
     *
     * @throws UnexpectedValueException when Typesense gives no response (see assertResponse())
     */
    public function search(string $queryValue, int $page, int $limit, ?string $filterBy = null): TypesenseResponse
    {
        return $this->assertResponse($this->productFinder->query($this->createQuery($queryValue, $page, $limit, $filterBy)));
    }

    /**
     * Returns the total number of products matching the search, without
     * hydrating any Doctrine entity (single lightweight Typesense call).
     *
     * @param string|null $filterBy Typesense filter_by expression (see ShopProductFilterBuilder)
     *
     * @throws UnexpectedValueException when Typesense gives no response (see assertResponse())
     */
    public function countResults(string $queryValue, ?string $filterBy = null): int
    {
        $response = $this->assertResponse($this->productFinder->rawQuery($this->createQuery($queryValue, 1, 1, $filterBy)));

        return (int) $response->getFound();
    }

    private function createQuery(string $queryValue, int $page, int $limit, ?string $filterBy): TypesenseQuery
    {
        $query = new TypesenseQuery($queryValue, (string) ($this->searchParameters['query_by'] ?? ''));
        foreach ($this->searchParameters as $name => $value) {
            if ('query_by' !== $name) {
                $query->addParameter($name, $value);
            }
        }
        if (null !== $filterBy && '' !== $filterBy) {
            $query->addParameter('filter_by', $filterBy);
        }
        $query->addParameter('prefix', true);
        $query->addParameter('page', $page);
        $query->addParameter('per_page', $limit);

        return $query;
    }

    /**
     * The bundle returns a response without "found" when its client is not
     * operational (no Typesense URL configured): treat it as a failure, so that
     * callers fall back instead of showing an empty result.
     */
    private function assertResponse(mixed $response): TypesenseResponse
    {
        if (!$response instanceof TypesenseResponse) {
            throw new UnexpectedValueException(\sprintf('Expected %s from the product finder, got %s.', TypesenseResponse::class, get_debug_type($response)));
        }

        if (null === $response->getFound()) {
            throw new UnexpectedValueException('Typesense returned no search result: is the Typesense client configured?');
        }

        return $response;
    }
}
