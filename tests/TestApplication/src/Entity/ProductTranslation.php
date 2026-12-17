<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\ACSEO\SyliusTypesense\TestApplication\Entity;

use ACSEO\SyliusTypesense\Entity\Product\ProductTranslation as BaseProductTranslation;
use Doctrine\ORM\Mapping as ORM;

/**
 * Same integration as documented in the README (step "Modify the ProductTranslation Entity").
 */
#[ORM\Entity]
#[ORM\Table(name: 'sylius_product_translation')]
class ProductTranslation extends BaseProductTranslation
{
}
