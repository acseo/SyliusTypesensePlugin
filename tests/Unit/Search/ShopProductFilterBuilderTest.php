<?php

/*
 * This file is part of ACSEO's SyliusTypesense for Sylius.
 * (c) ACSEO <contact@acseo.fr>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Tests\ACSEO\SyliusTypesense\Unit\Search;

use ACSEO\SyliusTypesense\Search\ShopProductFilterBuilder;
use Doctrine\Common\Collections\ArrayCollection;
use PHPUnit\Framework\TestCase;
use Sylius\Bundle\AdminBundle\SectionResolver\AdminSection;
use Sylius\Bundle\CoreBundle\SectionResolver\SectionInterface;
use Sylius\Bundle\CoreBundle\SectionResolver\SectionProviderInterface;
use Sylius\Bundle\ShopBundle\SectionResolver\ShopSection;
use Sylius\Component\Channel\Context\ChannelContextInterface;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Component\Core\Model\TaxonInterface;
use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ShopProductFilterBuilderTest extends TestCase
{
    private const FIELDS = ['enabled_field' => 'enabled', 'channel_field' => 'channel_codes', 'locale_field' => 'translation_locales', 'taxon_field' => 'taxon_codes'];

    public function testItDoesNotFilterAdminSearches(): void
    {
        self::assertNull($this->builder(new AdminSection())->build(new Request()));
    }

    public function testItRestrictsShopSearchesToEnabledProductsOfTheChannelAndLocale(): void
    {
        self::assertSame(
            'enabled:=true && channel_codes:=[`FASHION_WEB`] && translation_locales:=[`en_US`]',
            $this->builder(new ShopSection())->build(new Request()),
        );
    }

    public function testItRestrictsATaxonPageSearchToTheTaxon(): void
    {
        $taxon = $this->taxon('t_shirts', [$this->taxon('men_t_shirts')]);

        self::assertSame(
            'enabled:=true && channel_codes:=[`FASHION_WEB`] && translation_locales:=[`en_US`] && taxon_codes:=[`t_shirts`]',
            $this->builder(new ShopSection(), $taxon)->build(new Request(attributes: ['slug' => 't-shirts'])),
        );
    }

    public function testItIncludesTheTaxonDescendantsWhenSyliusDoes(): void
    {
        $taxon = $this->taxon('t_shirts', [$this->taxon('men_t_shirts', [$this->taxon('men_polos')]), $this->taxon('women_t_shirts')]);

        self::assertSame(
            'enabled:=true && channel_codes:=[`FASHION_WEB`] && translation_locales:=[`en_US`] && taxon_codes:=[`t_shirts`,`men_t_shirts`,`men_polos`,`women_t_shirts`]',
            $this->builder(new ShopSection(), $taxon, includeAllDescendants: true)->build(new Request(attributes: ['slug' => 't-shirts'])),
        );
    }

    public function testItThrowsANotFoundForAnUnknownTaxonLikeSylius(): void
    {
        $this->expectException(NotFoundHttpException::class);

        $this->builder(new ShopSection())->build(new Request(attributes: ['slug' => 'unknown']));
    }

    public function testItSkipsFiltersWhoseFieldIsDisabled(): void
    {
        $fields = ['enabled_field' => null, 'channel_field' => 'channel_codes', 'locale_field' => null, 'taxon_field' => null];

        self::assertSame(
            'channel_codes:=[`FASHION_WEB`]',
            $this->builder(new ShopSection(), $this->taxon('t_shirts'), $fields)->build(new Request(attributes: ['slug' => 't-shirts'])),
        );
    }

    public function testItReturnsNullWhenEveryFilterIsDisabled(): void
    {
        $fields = ['enabled_field' => null, 'channel_field' => null, 'locale_field' => null, 'taxon_field' => null];

        self::assertNull($this->builder(new ShopSection(), null, $fields)->build(new Request()));
    }

    /**
     * @param array{enabled_field: ?string, channel_field: ?string, locale_field: ?string, taxon_field: ?string} $fields
     */
    private function builder(
        SectionInterface $section,
        ?TaxonInterface $taxon = null,
        array $fields = self::FIELDS,
        bool $includeAllDescendants = false,
    ): ShopProductFilterBuilder {
        $sectionProvider = $this->createStub(SectionProviderInterface::class);
        $sectionProvider->method('getSection')->willReturn($section);

        $channel = $this->createStub(ChannelInterface::class);
        $channel->method('getCode')->willReturn('FASHION_WEB');
        $channelContext = $this->createStub(ChannelContextInterface::class);
        $channelContext->method('getChannel')->willReturn($channel);

        $localeContext = $this->createStub(LocaleContextInterface::class);
        $localeContext->method('getLocaleCode')->willReturn('en_US');

        $taxonRepository = $this->createMock(TaxonRepositoryInterface::class);
        $taxonRepository->method('findOneBySlug')->willReturnCallback(
            static fn (string $slug, string $locale): ?TaxonInterface => 't-shirts' === $slug && 'en_US' === $locale ? $taxon : null,
        );

        return new ShopProductFilterBuilder($sectionProvider, $channelContext, $localeContext, $taxonRepository, $fields, $includeAllDescendants);
    }

    /**
     * @param list<TaxonInterface> $children
     */
    private function taxon(string $code, array $children = []): TaxonInterface
    {
        $taxon = $this->createStub(TaxonInterface::class);
        $taxon->method('getCode')->willReturn($code);
        $taxon->method('getChildren')->willReturn(new ArrayCollection($children));

        return $taxon;
    }
}
