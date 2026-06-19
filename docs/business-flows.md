# Business flows

## Product creation

Admin form → ProductController → ProductManager → ImageUploader → EntityManager

## Order creation

Admin form → OrderController → OrderManager → WarehouseStockManager → OrderHistory

## Stock update

Procurement → ProcurementManager → WarehouseStockManager → StockMovement

## Storefront catalog sync

GET /catalog/snapshot (paged, snapshotCursor) → client upsert into new generation → activate → GET /catalog/changes?after=cursor → apply batch + advance cursor atomically

## Storefront webhook signal

Business change + StorefrontOutboxEvent (one transaction) → DeliverStorefrontWebhooksCommand → signed ping (latest cursor) → client pulls /catalog/changes

## Storefront checkout to draft order

POST /checkout/preview → CheckoutPricingCalculator → fingerprint → POST /orders (Idempotency-Key) → StorefrontOrderCreateHandler → OrderManager → draft order