<p align="center">
    <a href="https://www.acseo.fr" target="_blank">
        ACSEO
    </a>
</p>

<h1 align="center">
Sylius Typesense
<br />
    <a href="https://packagist.org/packages/acseo/sylius-typesense" title="License" target="_blank">
        <img src="https://img.shields.io/packagist/l/acseo/sylius-typesense.svg" />
    </a>
    <a href="https://packagist.org/packages/acseo/sylius-typesense" title="Version" target="_blank">
        <img src="https://img.shields.io/packagist/v/acseo/sylius-typesense.svg" />
    </a>
</h1>

<img src="capture.gif">
<p></p>

## Introduction

**Sylius Typesense** integrates [Typesense](https://typesense.org/), a fast typo-tolerant search engine, with [Sylius](https://sylius.com/) 2. It relies on [acseo/typesense-bundle](https://github.com/acseo/TypesenseBundle) for indexing and plugs Typesense into the Sylius listings instead of replacing them.

> Upgrading from 1.x? Read [UPGRADE-2.0.md](UPGRADE-2.0.md).

## Features

- **Shop search page** (`/{_locale}/search`) built on the Sylius product listing: Sylius layout, product cards, pagination and page size, through Twig hooks.
- **Search bar** in the shop header.
- **Search on taxon pages and admin product grids**: when a grid has a search value (`criteria[search][value]`), results come from Typesense, paginated like any Sylius grid.
- **Shop filters**: shop searches only return enabled products of the current channel and, on a taxon page, of that taxon. Admin searches are not filtered.
- **Relevance guards** for keyword search and for the optional semantic (embedding) search.
- **Doctrine fallback**: if Typesense is unavailable, the grids fall back to their Doctrine listing (and a warning is logged).
- **Automatic indexing** of products on Doctrine changes (provided by acseo/typesense-bundle).

## Requirements

| | Version |
|---|---|
| PHP | ^8.2 |
| Sylius | ^2.1 |
| acseo/typesense-bundle | ^0.13 |
| Typesense | tested with 27.1 |

## Installation

### 1. Install the package

```bash
composer require acseo/sylius-typesense
```

### 2. Register the bundles

If Symfony Flex did not do it, add both bundles to `config/bundles.php`:

```php
return [
    // ...
    ACSEO\TypesenseBundle\ACSEOTypesenseBundle::class => ['all' => true],
    ACSEO\SyliusTypesense\ACSEOSyliusTypesense::class => ['all' => true],
];
```

The plugin services, its grid and its Twig hooks are loaded by the bundle: there is no configuration file to import.

### 3. Import the routes

```yaml
# config/routes/acseo_sylius_typesense.yaml
acseo_sylius_typesense:
    resource: '@ACSEOSyliusTypesense/Resources/config/routes.yaml'
```

### 4. Run Typesense

For local development, for instance with Docker Compose:

```yaml
# compose.yaml
services:
    typesense:
        image: typesense/typesense:27.1
        ports:
            - "8108:8108"
        volumes:
            - typesense:/data
        command: '--data-dir /data --api-key=xyz --enable-cors'

volumes:
    typesense:
```

Then set the connection in your `.env.local`:

```bash
TYPESENSE_URL=http://localhost:8108
TYPESENSE_KEY=xyz
```

> **Symfony CLI users**: when Docker Compose exposes a `typesense` service, `symfony console`/`symfony php` inject `TYPESENSE_URL=tcp://…`, `TYPESENSE_HOST` and `TYPESENSE_PORT`, which override your `.env` value. Either build the URL yourself (`url: 'http://%env(TYPESENSE_HOST)%:%env(TYPESENSE_PORT)%'`) or rename the service.
>
> The Flex recipe of acseo/typesense-bundle may also add `TYPESENSE_*` variables and a `config/packages/acseo_typesense.yaml`: check that they match the configuration below.

### 5. Product entities

The Typesense bundle indexes collections (product translations, taxons) by casting each item to a string. Make your `ProductTranslation` extend the plugin one, which adds `__toString()` (the product name):

```php
<?php

declare(strict_types=1);

namespace App\Entity\Product;

use ACSEO\SyliusTypesense\Entity\Product\ProductTranslation as BaseProductTranslation;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'sylius_product_translation')]
class ProductTranslation extends BaseProductTranslation
{
}
```

Sylius' `Product::createTranslation()` instantiates the Core `ProductTranslation`, so override it in your `Product` entity:

```php
<?php

declare(strict_types=1);

namespace App\Entity\Product;

use Doctrine\ORM\Mapping as ORM;
use Sylius\Component\Core\Model\Product as BaseProduct;
use Sylius\Component\Product\Model\ProductTranslationInterface;

#[ORM\Entity]
#[ORM\Table(name: 'sylius_product')]
class Product extends BaseProduct
{
    protected function createTranslation(): ProductTranslationInterface
    {
        return new ProductTranslation();
    }
}
```

Both classes must be declared as the Sylius product models (Sylius-Standard does it in `config/packages/_sylius.yaml`):

```yaml
sylius_product:
    resources:
        product:
            classes:
                model: App\Entity\Product\Product
            translation:
                classes:
                    model: App\Entity\Product\ProductTranslation
```

### 6. Configure the products collection

```yaml
# config/packages/acseo_typesense.yaml
acseo_typesense:
    typesense:
        url: '%env(resolve:TYPESENSE_URL)%'
        key: '%env(resolve:TYPESENSE_KEY)%'
        collection_prefix: 'app_'
    collections:
        products:
            entity: 'App\Entity\Product\Product'
            fields:
                id:
                    name: id
                    type: primary
                sortable_id:
                    entity_attribute: id
                    name: sortable_id
                    type: int32
                # Searched fields (acseo_sylius_typesense.query_by)
                code:
                    name: code
                    type: string
                    infix: true
                translations:
                    name: translations
                    type: collection
                    infix: true
                taxons:
                    name: taxons
                    type: collection
                    infix: true
                # Shop filters (acseo_sylius_typesense.shop_filters)
                enabled:
                    name: enabled
                    type: bool
                channel_codes:
                    entity_attribute: channels
                    name: channel_codes
                    type: collection
                    collection_field: code
                taxon_codes:
                    entity_attribute: taxons
                    name: taxon_codes
                    type: collection
                    collection_field: code
            default_sorting_field: sortable_id
            symbols_to_index: ['+']
```

The collection name must be `products`: the plugin uses the `typesense.finder.products` finder.

### 7. Create and fill the collection

```bash
php bin/console typesense:create   # (re)creates the collection
php bin/console typesense:import   # indexes the products from Doctrine
```

Products are then reindexed automatically when the `Product` entity is persisted, updated or removed. Run `typesense:import` again after a change of the collection configuration, a bulk import, or changes made outside Doctrine.

## Configuration

Every option is optional; the defaults are shown below.

```yaml
# config/packages/acseo_sylius_typesense.yaml
acseo_sylius_typesense:
    # Keyword fields of the products collection to search in.
    query_by: [code, translations, taxons]

    # Keyword relevance guard: Typesense drops words of the query when there are
    # fewer results than this. 0 keeps only products matching every word.
    drop_tokens_threshold: 0

    # Fields of the products collection restricting shop searches to what the
    # shop lists. Set a field to null to disable that filter.
    shop_filters:
        enabled_field: enabled        # bool
        channel_field: channel_codes  # channel codes
        taxon_field: taxon_codes      # taxon codes, used on taxon pages

    # Optional hybrid (keyword + semantic) search, see below.
    semantic_search:
        enabled: false
        field: embedding
        distance_threshold: 0.22
```

On taxon pages, the taxon filter follows Sylius: descendants are included when `sylius_shop.product_grid.include_all_descendants` is enabled.

### Search page

The search page is the Sylius product index action on the `acseo_sylius_typesense_shop_product` grid, rendered with the hooks `['acseo_sylius_typesense.shop.search', 'sylius_shop.product.index']`. It inherits every hookable of the Sylius product index and only replaces the taxon-dependent ones (breadcrumbs, header, sidebar, sorting, filter form). You can override both like any Sylius grid or hook, for instance the page sizes:

```yaml
sylius_grid:
    grids:
        acseo_sylius_typesense_shop_product:
            limits: [12, 24, 48]
```

Translations use the `acseo_sylius_typesense.ui.*` keys.

## Semantic search (embeddings)

By default the plugin runs a **keyword search** only. Typesense can also compute embeddings and run a **hybrid search**, which finds products by meaning (e.g. "trousers" finds jeans).

### Enable it

1. Add an auto-embedding field to the products collection:

    ```yaml
    acseo_typesense:
        collections:
            products:
                fields:
                    # ...
                    embedding:
                        name: embedding
                        type: float[]
                        embed:
                            from: [translations, taxons, code]
                            model_config:
                                model_name: ts/e5-small
    ```

2. Enable semantic search in the plugin (the plugin adds the field to the searched fields itself, do not add it to `query_by`):

    ```yaml
    acseo_sylius_typesense:
        semantic_search:
            enabled: true
    ```

3. Recreate and reindex the collection (`typesense:create` then `typesense:import`). Typesense downloads the model on first use: indexing is slower.

If `semantic_search` is enabled but the collection has no such field, every search fails and the grids fall back to Doctrine (see the warning in your logs).

### Relevance guard: `distance_threshold`

Without a threshold, a vector search ranks the **whole catalogue**: every product has some distance to the query. `distance_threshold` drops the products found by meaning only whose vector distance (0 to 2, lower is closer) is above it. Products matching the keywords are always kept.

The right value **depends on the model and on your catalogue**. The default, 0.22, was measured with `ts/e5-small` on the Sylius fixtures: this model keeps all distances in a narrow band (about 0.17 to 0.24), so a fixed threshold is a compromise. At 0.22, "hat" finds 12 of the 16 caps and nothing else, "trousers" finds 31 jeans and 3 dresses. A larger or external model usually separates relevant products better.

To calibrate it, search on the embedding field only and look at the `vector_distance` of each hit:

```bash
curl -s -H "X-TYPESENSE-API-KEY: $TYPESENSE_KEY" \
  "$TYPESENSE_URL/collections/app_products/documents/search?q=trousers&query_by=embedding&per_page=50&include_fields=code&exclude_fields=embedding"
```

Pick a value just above the distances of the products you expect for a few typical queries, and below the first unrelated ones.

## How it works

`TypesenseResourcesResolver` decorates the Sylius resources resolver. When a grid of a model indexed by the Typesense bundle has a search value, it returns a Pagerfanta backed by Typesense (`ProductSearchAdapter`), so Sylius applies its own page, page size and templates. Any other listing, or a search when Typesense fails, goes through the decorated resolver.

## Development

The plugin is tested with [sylius/test-application](https://github.com/Sylius/TestApplication); its configuration lives in `tests/TestApplication/`. You need PHP, Composer, the Symfony CLI, Docker and Yarn.

```bash
make install        # dependencies, Docker services, database, Typesense collection, fixtures, assets
make server.start   # serves the test application (URL printed by the Symfony CLI, admin: sylius / sylius)
make test.all       # composer validate, PHPStan, PHPUnit, coding standards, linters, Doctrine schema
make help           # every target
```

Local Docker overrides go in an ignored `compose.override.yaml`.

## License

This plugin is released under the [MIT License](LICENSE).
