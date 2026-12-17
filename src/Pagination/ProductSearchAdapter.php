<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace ACSEO\SyliusTypesense\Pagination;

use ACSEO\SyliusTypesense\Manager\ProductSearchManager;
use InvalidArgumentException;
use Pagerfanta\Adapter\AdapterInterface;

/**
 * Pagerfanta adapter backed by a Typesense product search, so that Sylius
 * grids (page, limit, pagination templates) work on Typesense results.
 *
 * Typesense paginates by page: the requested offset must be a multiple of
 * the length, which is always the case with Pagerfanta.
 *
 * @implements AdapterInterface<object>
 */
final class ProductSearchAdapter implements AdapterInterface
{
    /** @var int<0, max>|null */
    private ?int $nbResults = null;

    public function __construct(
        private readonly ProductSearchManager $productSearchManager,
        private readonly string $queryValue,
        private readonly ?string $filterBy = null,
    ) {
    }

    public function getNbResults(): int
    {
        return $this->nbResults ??= max(0, $this->productSearchManager->countResults($this->queryValue, $this->filterBy));
    }

    /**
     * @throws InvalidArgumentException when the offset is not a multiple of the length
     */
    public function getSlice(int $offset, int $length): iterable
    {
        if (0 === $length) {
            return [];
        }

        if (0 !== $offset % $length) {
            throw new InvalidArgumentException(\sprintf('The offset (%d) must be a multiple of the length (%d): Typesense paginates by page.', $offset, $length));
        }

        $response = $this->productSearchManager->search($this->queryValue, intdiv($offset, $length) + 1, $length, $this->filterBy);
        $this->nbResults = max(0, (int) $response->getFound());

        $results = $response->getResults();

        return \is_array($results) ? $results : [];
    }
}
