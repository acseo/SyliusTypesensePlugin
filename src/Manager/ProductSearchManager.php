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
     * @throws UnexpectedValueException when the finder does not return a TypesenseResponse
     */
    public function search(string $queryValue, int $page, int $limit): TypesenseResponse
    {
        return $this->assertResponse($this->productFinder->query($this->createQuery($queryValue, $page, $limit)));
    }

    /**
     * Returns the total number of products matching the search, without
     * hydrating any Doctrine entity (single lightweight Typesense call).
     *
     * @throws UnexpectedValueException when the finder does not return a TypesenseResponse
     */
    public function countResults(string $queryValue): int
    {
        $response = $this->assertResponse($this->productFinder->rawQuery($this->createQuery($queryValue, 1, 1)));

        return (int) $response->getFound();
    }

    private function createQuery(string $queryValue, int $page, int $limit): TypesenseQuery
    {
        $query = new TypesenseQuery($queryValue, (string) ($this->searchParameters['query_by'] ?? ''));
        foreach ($this->searchParameters as $name => $value) {
            if ('query_by' !== $name) {
                $query->addParameter($name, $value);
            }
        }
        $query->addParameter('prefix', true);
        $query->addParameter('page', $page);
        $query->addParameter('per_page', $limit);

        return $query;
    }

    private function assertResponse(mixed $response): TypesenseResponse
    {
        if (!$response instanceof TypesenseResponse) {
            throw new UnexpectedValueException(\sprintf('Expected %s from the product finder, got %s.', TypesenseResponse::class, get_debug_type($response)));
        }

        return $response;
    }
}
