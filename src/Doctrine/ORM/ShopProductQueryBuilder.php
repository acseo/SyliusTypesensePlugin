<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace ACSEO\SyliusTypesense\Doctrine\ORM;

use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Sylius\Component\Core\Model\ChannelInterface;

/**
 * Doctrine listing of the shop search grid: the products of the current channel,
 * enabled and translated in the current locale. It mirrors Sylius'
 * ProductRepository::createShopListQueryBuilder() without the taxon constraint.
 *
 * It is used when there is no search value, and as a fallback (filtered on the
 * product name by the grid) when Typesense is unavailable.
 */
final class ShopProductQueryBuilder
{
    /**
     * @param EntityRepository<object> $productRepository
     */
    public function __construct(
        private readonly EntityRepository $productRepository,
    ) {
    }

    public function create(ChannelInterface $channel, string $locale): QueryBuilder
    {
        return $this->productRepository->createQueryBuilder('o')
            ->addSelect('translation')
            ->innerJoin('o.translations', 'translation', 'WITH', 'translation.locale = :locale')
            ->andWhere(':channel MEMBER OF o.channels')
            ->andWhere('o.enabled = :enabled')
            ->setParameter('locale', $locale)
            ->setParameter('channel', $channel)
            ->setParameter('enabled', true)
        ;
    }
}
