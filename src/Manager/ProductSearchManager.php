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
    public function __construct(
        private readonly CollectionFinderInterface $productFinder,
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
        $query = new TypesenseQuery($queryValue, 'code,translations,taxons,embedding');
        $query->addParameter('prefix', true);
        $query->addParameter('page', $page);
        $query->addParameter('per_page', $limit);

        $response = $this->productFinder->query($query);
        if (!$response instanceof TypesenseResponse) {
            throw new UnexpectedValueException(\sprintf('Expected %s from the product finder, got %s.', TypesenseResponse::class, get_debug_type($response)));
        }

        return $response;
    }
}
