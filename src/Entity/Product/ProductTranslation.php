<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace ACSEO\SyliusTypesense\Entity\Product;

use Sylius\Component\Core\Model\ProductTranslation as BaseProductTranslation;

/**
 * Product translation castable to string, so that the Typesense bundle can
 * index the product "translations" collection field (it calls __toString()
 * on each item of a collection field).
 *
 * Extends the Core model to keep the Core mapping (short_description, etc.).
 */
class ProductTranslation extends BaseProductTranslation
{
    public function __toString(): string
    {
        return $this->getName() ?? '';
    }
}
