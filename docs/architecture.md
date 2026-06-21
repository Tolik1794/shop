# Architecture

## Layers

Controller:
- handles request/response only
- no business logic

Manager:
- business operations on entities

Service:
- reusable technical/application services

Repository:
- database query logic only

Form:
- input structure and validation

Twig:
- rendering only

## Storefront integration boundary

Client storefronts connect server-to-server through a store-scoped `StorefrontIntegration`. The administration application owns commerce data and credentials; the client site keeps a replaceable read model. Access-token authentication is intentionally isolated from the admin session firewall and is introduced separately from credential-management CRUD.

### Storefront API v1 overview

The Storefront API (`/api/storefront/v1`) is the server-to-server contract for client storefronts. The admin app is the system of record for commerce data; the client keeps a rebuildable read model. The Store is the isolation boundary — a token only ever sees its own Store's data. Responses are native request/response DTOs (`src/Dto/Storefront/`); Doctrine entities are never serialized directly.

- **Surface.** `context`, catalog (`categories`, `products`, `catalog/snapshot`, `catalog/changes`, `products/resolve`), exact customer lookup, `checkout/preview`, delivery (`delivery/carriers[/cities|/warehouses]`), and orders (`POST /orders`, `GET /orders/by-client-id/{id}`).
- **Authentication.** A stateless Bearer firewall (`^/(?:uk/)?api/storefront/v1`) resolves `sfi_<publicId>_<secret>` to an integration. Errors are RFC 9457 `application/problem+json`; every request is correlated by `X-Request-Id`.
- **Catalog sync.** A transactional outbox (`StorefrontOutboxEvent`) records catalog changes in the same transaction as the business change. A coalesced, HMAC-signed webhook is only a *signal*; the client pulls ordered changes by cursor from `/catalog/changes` and reconciles periodically. A full `/catalog/snapshot` rebuilds the read model.
- **Checkout and orders.** Exact phone lookup may prefill customer fields without exposing an internal ID. `checkout/preview` recalculates price/discount/availability authoritatively and returns a pricing fingerprint. `POST /orders` revalidates the fingerprint, requires cash-on-delivery in v1, finds or creates and links the Store customer, and creates a `draft` through `OrderManager` (idempotent by `Idempotency-Key` + `clientOrderId`); a draft reserves no stock and triggers no production until a manager confirms it.
- **Delivery.** Read-only carrier/city/warehouse lookups reuse the existing carrier services and the locally synchronized `CarrierReference*` cache.
- **Edge and observability.** Nginx applies per-token rate limiting (stricter on the write endpoints) before PHP-FPM. Operational events log on the Monolog `storefront` channel (no token/secret/PII); `app:storefront:health` reports webhook backlog, sync lag and webhook failures and alerts via non-zero exit.

Details: `docs/services/storefront-integrations.md`, the OpenAPI contract `docs/storefront-api/openapi.yaml`, and the service diagrams `src/Uml/services/14–19_*`.
