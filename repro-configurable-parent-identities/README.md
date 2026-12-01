# Reproduction: configurable parents loaded in full to tag their variants on listings

`Magento\ConfigurableProduct\Model\Plugin\ProductIdentitiesExtender::afterGetIdentities()` loads every
parent of a simple product through `ProductRepository::getById()`, only to read the parent's cache tag.
`Magento\Catalog\Block\Product\ListProduct::getIdentities()` calls `getIdentities()` on every listed
product, so on any listing that shows variants, each parent on the page is loaded again in full.

- Fix: mage-os/mageos-magento2 PR from `ProxiBlue:fix/configurable-identities-no-parent-load`
- Upstream: magento/magento2#35546 (open since 2022), first reported as magento/magento2#25636 (2019)
- Same code in Mage-OS `main`, `release/4.x`, `release/5.x` and Magento `2.4-develop`
- Video walkthrough (3:31, voice-over): [`video/configurable-parent-identities-repro-720p.mp4`](video/configurable-parent-identities-repro-720p.mp4)

## Environment

Mage-OS 4.0.0 (`mage-os/project-community-edition` 4.0.0) with the Luma sample data and nothing else,
PHP 8.4, MariaDB 11.4, OpenSearch 2.19, production mode, built-in full page cache (DDEV).

## Steps (admin only, verified end to end on a fresh install)

The sample data already assigns every variant (e.g. `MH01-XS-Black`) to its parent's categories, with
"Visibility: Not Visible Individually". Many stores show variants as products of their own instead.

1. Admin › Catalog › Products › Filters: Type = Simple Product, SKU = `MH` › Apply Filters (195 records)
   › mass-select "Select All" › Actions › Update attributes › Visibility: tick "Change", choose "Catalog" › Save.
2. Repeat step 1 with SKU `MJ` (165), `MS` (316) and `MT` (90): all men's tops variants.
3. Process the four queued "Update attributes" tasks:
   `bin/magento queue:consumers:start product_action_attribute.update` (Ctrl+C once the admin
   notification says the tasks are done), or let cron run the consumers.
4. `bin/magento indexer:reindex` (indexers are "Update by Schedule" in Mage-OS 4.0).
5. Open `/men/tops-men.html?color=49&size=168&product_list_limit=36` twice (warms config/layout caches).
   Men › Tops, Color: Black, Size: M: 36 products, 18 configurables and 18 variants from 18 different
   parents (all 18 parents are on the same page).
6. `bin/magento dev:query-log:enable --include-all-queries=true --query-time-threshold=0 --include-call-stack=true`,
   then open the same URL once more with any new query string (a full-page-cache miss), e.g. `&nocache=1`.
7. Count:

   ```bash
   grep -c '^SQL: ' var/debug/db.log
   awk 'BEGIN{RS="\n## "} /SQL: / && /ProductIdentitiesExtender/ {n++} END{print n+0}' var/debug/db.log
   ```

   (`count-plugin-queries.sh` runs both.) Smaller case: only step 1 (SKU `MH`) and
   `/men/tops-men/hoodies-and-sweatshirts-men.html?product_list_limit=36`.

`set-variant-visibility.php 2 M` does steps 1-3 for every men's variant in one go, with the same model
call as the admin action (`Product\Action::updateAttributes`).

## Expected

The page is tagged `cat_p_<parentId>` for each listed variant's parent, without loading the parent:
an unchanged, freshly loaded product has no other product-specific identity.

## Actual

Each distinct parent is loaded in full, about 25 queries each (`catalog_product_entity` and every EAV
value table, `_media_gallery`, `catalog_product_option`, `catalog_product_super_attribute(_label)`,
`catalog_product_super_link`, `catalog_product_website`, `catalog_category_product`,
`cataloginventory_stock_item`, `cataloginventory_stock_status`), although the parent is already in the
listing collection.

## Results

| Page | Code | SQL queries | from the plugin | TTFB median (page-cache miss) |
|---|---|---|---|---|
| Men › Tops · Black · M (18 parents) | before | 875 | 450 | 525 / 481 ms |
| | with the fix | 461 | 36 | 362 / 324 ms |
| Hoodies & Sweatshirts, 36 products (3 parents) | before | 252 | 135 | 231 / 216 ms |
| | with the fix | 153 | 36 | 188 / 158 ms |
| Hoodies & Sweatshirts, variants hidden (stock) | before | 167 | 0 | 169 ms |

Query counts are identical between the admin-only steps above and the script; timings are the median of
15 page-cache misses after 3 warm-up requests (`measure.py`), runs before › after › before › after.
The 36 queries left after the fix are one `getParentIdsByChild()` per listed variant plus one website
lookup per parent (store 1 is not the default store); the fix leaves those alone.

## Behaviour checks with the fix

- `dump-identities.php`: `Product::getIdentities()` for all 1,847 child products, freshly loaded, in
  `frontend` / store 1 (what pages are tagged with) and `adminhtml` / store 0 (what a child save cleans,
  the case magento/magento2#36529 fixed). Before and after are byte-identical (`results/identities-*.json`).
- `save-child-price.php MH01-M-Black 53`: after the save, the parent page `/chaz-kangeroo-hoodie.html` is a
  page-cache miss (161 ms against 21 ms cached), so a child save still cleans its parent's pages.

## Files

- `set-variant-visibility.php` — steps 1-3 as a script
- `count-plugin-queries.sh` — step 7
- `measure.py` — warm-up, timing over page-cache misses and the query-log count for one URL (DDEV)
- `dump-identities.php`, `save-child-price.php` — behaviour checks
- `fix-module-relative.patch` — the fix as a diff against `vendor/mage-os/module-configurable-product`
- `results/` — measurements and identity dumps; `video/` — the walkthrough
