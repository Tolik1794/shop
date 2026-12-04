# Product feeds

A product feed is a secret public URL that exports one Store's sellable catalog as a YML
(`yml_catalog`) XML document. Marketplaces and price aggregators (Prom, Rozetka, Hotline)
import products, prices and stock from it by polling the URL. This is stage 1 of
`docs/marketplace-integrations-plan.md`; order import and push updates are later stages.

## Components

| Class | Responsibility |
|---|---|
| `App\Entity\ProductFeed` | Store-scoped feed: name, status, public id, token hash, last fetch time |
| `App\Manager\ProductFeedManager` | Create, replace the link (rotate token), enable/disable, verify a token |
| `App\Service\ProductFeed\ProductFeedGenerator` | Renders the YML document for a Store |
| `App\Service\ProductFeed\ProductFeedCache` | Serves the rendered document from `cache.app` for 10 minutes |
| `App\Controller\ProductFeedController` | Public endpoint `GET /feed/{publicId}/{token}.xml` |
| `App\Controller\Admin\ProductFeedController` | Admin pages under `/admin/store/{store_id}/product-feed` |

## Public endpoint

`GET /feed/{publicId}/{token}.xml` (also reachable under the `/uk` prefix).

- No session or login. The 64-hex-character token in the URL is the only credential.
- Only the SHA-256 hash of the token is stored. The token is 256 bits of randomness, so a
  fast hash is sufficient and keeps the unauthenticated endpoint cheap.
- The plaintext link is shown once, right after creation or after **Replace link**. Replacing
  the link invalidates the previous one immediately; there is no grace period.
- Unknown feed, wrong token, disabled feed and inactive store all answer `404`, so the
  endpoint never reveals whether a feed exists.
- `lastFetchedAt` is updated at most once per minute by a partial DQL update.

## What is exported

The feed reuses the storefront visibility rule (`ProductRepository::createStorefrontListQB`):
active, not deleted, `canBeSold = true`. On top of that an offer is skipped when:

- it has no positive price (current `REGULAR` base price, falling back to `baseSalePrice`);
- its category is not active (the category would be missing from `<categories>`).

| YML element | Source |
|---|---|
| `offer@id` | `Product.publicId` (stable; use it as the external id on the marketplace) |
| `offer@available` | `true` only when physical available stock is at least 1 |
| `name`, `description` | `Product.name`; `description`, falling back to `shortDescription` |
| `price`, `currencyId` | Regular price in the Store base currency |
| `categoryId` | Internal numeric `Category.id` (YML requires numeric category ids) |
| `picture` | Up to 10 product images as absolute URLs built from the request host |
| `vendor`, `barcode` | `Product.brand`, `Product.barcode` (omitted when empty) |
| `vendorCode` | `Product.code` |
| `stock_quantity`, `quantity_in_stock` | Whole units of `quantityOnHand - reservedQuantity` summed over the Store warehouses |
| `weight`, `dimensions` | `weight` (kg) and `lengthCm/widthCm/heightCm` when all three are set |
| `param` | Product parameters with a non-empty value |

Backorder and made-to-order products are exported as `available="false"` with quantity `0`:
a marketplace must never be promised stock that is not physically on hand.

## Performance

Products are read in keyset batches of 200. Each batch issues one query per related
collection (prices, stock, parameters, images), so the query count grows with the number of
batches, not products. The document is built in memory and cached for 10 minutes, which also
means price and stock changes can take up to 10 minutes to appear in the feed.

## Authorization

- `product_feed.view` — open the feed list.
- `product_feed.manage` — create feeds, replace links, enable/disable.

Default access: `admin` and `store_admin` groups. Store ownership is enforced by
`AdminStoreAccessSubscriber` and re-checked in the controller for every feed id.

## Known limitations

- One language: `name` and `description` are exported as stored; there are no separate
  `name_ua` / `description_ua` values.
- Discounts and sale prices are not exported (`oldprice` is not emitted).
- Marketplace category mapping is done in the marketplace cabinet, not in this project.
- Acceptance by the Prom importer and the Rozetka validator still has to be confirmed with
  real seller accounts.
