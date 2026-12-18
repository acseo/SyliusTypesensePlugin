# Upgrade from 1.x to 2.0

Version 2.0 supports Sylius 2. The search page is rebuilt on the Sylius product listing and Typesense now serves paginated, filtered results to the Sylius grids. Follow the steps below, then recreate and reindex the collection.

## Requirements

- PHP `^8.2`
- Sylius `^2.2` (every Sylius 2.1 release is affected by security advisories)
- acseo/typesense-bundle `^0.13`

## Configuration loading

- **Remove the import of the plugin services**: the bundle now loads its services, grid and Twig hooks itself.

    ```diff
    # config/packages/_sylius.yaml
    imports:
    -    - { resource: "@ACSEOSyliusTypesense/Resources/config/services.yaml" }
    ```

- **The plugin no longer sets the `locale` parameter** (1.x forced it to `fr_FR`). If your application relied on it, define it yourself:

    ```yaml
    # config/services.yaml
    parameters:
        locale: fr_FR
    ```

- **`PRODUCT_SEARCH_LIMIT` is removed.** The number of products per page now comes from the search grid limits (default `[9, 18, 27]`, selectable on the page):

    ```yaml
    sylius_grid:
        grids:
            acseo_sylius_typesense_shop_product:
                limits: [12, 24, 48]
    ```

## Search page

- **Route**: `sylius_product_search` is replaced by `acseo_sylius_typesense_shop_search` (same path, `/{_locale}/search`, `GET` only). Update your `path()` calls. Keep the routes import (`@ACSEOSyliusTypesense/Resources/config/routes.yaml`).
- **Query parameter**: the search value is now `criteria[search][value]` (the Sylius grid filter) instead of `q`. Update your links and forms, and redirect old URLs if needed.
- **Autocomplete**: the `sylius_product_search_autocomplete` route and its script are removed.
- **Templates**: the page now uses the Sylius 2 layout and Twig hooks. Delete the templates copied from 1.x:
    - `templates/bundles/SyliusShopBundle/Search/index.html.twig`
    - `templates/bundles/SyliusShopBundle/Taxon/_horizontalMenu.html.twig`

    The search bar is now in the shop header (hook `sylius_shop.base.header.content`, hookable `acseo_sylius_typesense_search`). To customize the page, override the hooks or the templates under `@ACSEOSyliusTypesense/shop/` (see the README).
- **Translations**: the plugin no longer overrides Sylius keys (`sylius.ui.search`, `sylius.ui.next`…). Its own keys are `acseo_sylius_typesense.ui.*`.

## Entities

Overriding the product entities is no longer needed:

- Index the translations with the product name instead of `__toString()`:

    ```diff
     translations:
         name: translations
         type: collection
    +    collection_field: name
         infix: true
    ```

- `ACSEO\SyliusTypesense\Entity\Product\ProductTranslation` is **deprecated** and will be removed in 3.0. Once `collection_field: name` is set, your `App\Entity\Product\ProductTranslation` can extend Sylius' `Sylius\Component\Core\Model\ProductTranslation` again (or be removed if it only existed for this plugin).
- The collection `entity` can be `'%sylius.model.product.class%'`, which follows your Sylius product model.

## Typesense collection

- **New shop filters**: shop searches are now restricted to enabled products of the current channel, translated in the current locale and, on taxon pages, of the taxon. Add these fields to the `products` collection:

    ```yaml
    enabled:
        name: enabled
        type: bool
    channel_codes:
        entity_attribute: channels
        name: channel_codes
        type: collection
        collection_field: code
    translation_locales:
        entity_attribute: translations
        name: translation_locales
        type: collection
        collection_field: locale
    taxon_codes:
        entity_attribute: taxons
        name: taxon_codes
        type: collection
        collection_field: code
    ```

    Without them, shop searches fail and fall back to Doctrine. To keep the 1.x behavior instead, disable the filters:

    ```yaml
    acseo_sylius_typesense:
        shop_filters:
            enabled_field: null
            channel_field: null
            locale_field: null
            taxon_field: null
    ```

- **Semantic search is no longer enabled by default.** 1.x always searched the `embedding` field, which returned the whole catalogue. To keep a semantic search, keep the field in the collection and enable it with a relevance threshold:

    ```yaml
    acseo_sylius_typesense:
        semantic_search:
            enabled: true
            distance_threshold: 0.22 # calibrate it, see the README
    ```

    Otherwise, remove the `embedding` field from the collection.
- **Stricter keyword search**: `drop_tokens_threshold` defaults to `0`, so a product must match every word of the query. Set it to `1` (Typesense's default) to let Typesense drop words when nothing matches.

Then recreate and reindex the collection:

```bash
php bin/console typesense:create
php bin/console typesense:import
```
