<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace ACSEO\SyliusTypesense\Search;

use Sylius\Bundle\CoreBundle\SectionResolver\SectionProviderInterface;
use Sylius\Bundle\ShopBundle\SectionResolver\ShopSection;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\TaxonInterface;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Builds the Typesense filter_by restricting a shop search to what the shop
 * would list: enabled products of the current channel, translated in the
 * current locale and, on a taxon page,
 * of that taxon (and of its descendants when Sylius'
 * sylius_shop.product_grid.include_all_descendants is enabled).
 *
 * Admin searches are not filtered. Each filter targets a field of the Typesense
 * products collection and is skipped when its field name is configured as null.
 */
final class ShopProductFilterBuilder
{
    /**
     * @param TaxonRepositoryInterface<TaxonInterface> $taxonRepository
     * @param array{enabled_field: ?string, channel_field: ?string, locale_field: ?string, taxon_field: ?string} $shopFilterFields
     */
    public function __construct(
        private readonly SectionProviderInterface $sectionProvider,
        private readonly ChannelContextInterface $channelContext,
        private readonly LocaleContextInterface $localeContext,
        private readonly TaxonRepositoryInterface $taxonRepository,
        private readonly array $shopFilterFields,
        private readonly bool $includeAllDescendants,
    ) {
    }

    /**
     * Returns the filter_by expression, or null when the search must not be filtered.
     *
     * @throws NotFoundHttpException on a taxon page whose slug matches no taxon, as Sylius does
     */
    public function build(Request $request): ?string
    {
        if (!$this->sectionProvider->getSection() instanceof ShopSection) {
            return null;
        }

        $filters = [];

        if (null !== $this->shopFilterFields['enabled_field']) {
            $filters[] = \sprintf('%s:=true', $this->shopFilterFields['enabled_field']);
        }

        if (null !== $this->shopFilterFields['channel_field']) {
            $filters[] = $this->inFilter($this->shopFilterFields['channel_field'], [(string) $this->channelContext->getChannel()->getCode()]);
        }

        if (null !== $this->shopFilterFields['locale_field']) {
            $filters[] = $this->inFilter($this->shopFilterFields['locale_field'], [$this->localeContext->getLocaleCode()]);
        }

        $taxon = $this->getTaxon($request);
        if (null !== $taxon && null !== $this->shopFilterFields['taxon_field']) {
            $filters[] = $this->inFilter($this->shopFilterFields['taxon_field'], $this->getTaxonCodes($taxon));
        }

        return [] === $filters ? null : implode(' && ', $filters);
    }

    private function getTaxon(Request $request): ?TaxonInterface
    {
        $slug = $request->attributes->get('slug');
        if (!\is_string($slug) || '' === $slug) {
            return null;
        }

        $taxon = $this->taxonRepository->findOneBySlug($slug, $this->localeContext->getLocaleCode());
        if (!$taxon instanceof TaxonInterface) {
            throw new NotFoundHttpException(\sprintf('No taxon found for the slug "%s".', $slug));
        }

        return $taxon;
    }

    /**
     * @return list<string>
     */
    private function getTaxonCodes(TaxonInterface $taxon): array
    {
        $codes = [(string) $taxon->getCode()];
        if (!$this->includeAllDescendants) {
            return $codes;
        }

        foreach ($taxon->getChildren() as $child) {
            if ($child instanceof TaxonInterface) {
                $codes = [...$codes, ...$this->getTaxonCodes($child)];
            }
        }

        return $codes;
    }

    /**
     * Values are wrapped in backticks, Typesense's escaping for filter values.
     *
     * @param list<string> $values
     */
    private function inFilter(string $field, array $values): string
    {
        $escaped = array_map(static fn (string $value): string => '`' . str_replace('`', '', $value) . '`', $values);

        return \sprintf('%s:=[%s]', $field, implode(',', $escaped));
    }
}
