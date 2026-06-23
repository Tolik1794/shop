# Business flows

## Product creation

Admin form → ProductController → ProductManager → ImageUploader → EntityManager

## Order creation

Admin form → OrderController → OrderManager → WarehouseStockManager → OrderHistory

Draft correction: stock entry without warehouse → choose warehouse with per-warehouse availability →
optionally split quantity into one entry per warehouse → OrderEntryForStore validation → OrderManager

## Stock update

Procurement → ProcurementManager → WarehouseStockManager → StockMovement

## Storefront catalog sync

GET /catalog/snapshot (paged, snapshotCursor) → client upsert into new generation → activate → GET /catalog/changes?after=cursor → apply batch + advance cursor atomically

## Storefront webhook signal

Business change + StorefrontOutboxEvent (one transaction) → DeliverStorefrontWebhooksCommand → signed ping (latest cursor) → client pulls /catalog/changes

## Storefront checkout to draft order

POST /customers/lookup (exact phone, optional autofill) → POST /checkout/preview → CheckoutPricingCalculator → fingerprint → POST /orders (Idempotency-Key + cash on delivery) → find/create Customer → select per-product warehouse by max available stock → StorefrontOrderCreateHandler → OrderManager → linked draft order
