# Delivery carriers service

Universal integration with transport carriers (Nova Poshta first): generate
declarations/waybills (ТТН), track statuses and cancel through carrier APIs.

## Components

| Concern | Class |
| --- | --- |
| Carrier adapter contract | `App\Service\Delivery\Provider\DeliveryProviderInterface` (tag `app.delivery_provider`) |
| Adapter resolution | `App\Service\Delivery\Provider\DeliveryProviderRegistry` |
| Config field schema | `App\Service\Delivery\Provider\CarrierSettingField` |
| Carrier-neutral request | `App\Service\Delivery\Dto\DeliveryShipmentRequest` (+ `ShipmentParty`, `ShipmentParcel`) |
| Results | `DeliveryDeclarationResult`, `DeliveryTrackingResult`, `BulkDeclarationResult` |
| Credential encryption | `App\Service\Delivery\CredentialCipher` (libsodium, key from `APP_SECRET`) |
| Per-store config lifecycle | `App\Service\Delivery\StoreDeliveryCarrierManager` |
| Dispatch resolution | `App\Service\Delivery\DispatchContextResolver` + `DispatchAccessChecker` |
| Request building | `App\Service\Delivery\DeliveryShipmentRequestFactory` |
| Sending point resolution | `App\Service\Delivery\SendingPointResolver` (`resolve` per shipment, `resolveForWarehouse` per package) |
| Orchestration | `App\Service\Delivery\ShippingDeclarationService` |
| Delivery cost estimation | `App\Service\Delivery\Cost\DeliveryCostCalculator` (+ `DeliveryCostRequest`/`DeliveryCostPackage`/`DeliveryCostQuote`) |
| Storefront origin policy | `App\Service\Storefront\Delivery\StorefrontDeliveryOriginResolverInterface` (`StorefrontStockDeliveryOriginResolver`) + `StorefrontDeliveryCostEstimator` |
| Status polling | `App\Service\Delivery\ShippingStatusUpdater` + `app:delivery:refresh-statuses` |
| API request history | `App\Service\ExternalApi\ExternalApiRequestRecorder` |

## Data model

- `DeliveryCarrier` — global catalog (`code` → provider adapter).
- `CarrierAccount` + `CarrierStoreLink` — carrier account for a legal entity, enabled per store.
- `CarrierContact` — carrier-side sender contact printed on declarations.
- `CarrierSendingPoint` — warehouse mapped to sender refs. City and branch refs are selected from the cached carrier directory; pickup-address mode stores the registered sender-address Ref manually.
- `ShippingDeclaration` — versioned business document; one active per shipment document.

See `src/Uml/database/12_Delivery.puml`.

## Generation flow (two-phase, lock-safe)

1. **Reserve** (short transaction): lock the `SALE_SHIPMENT` inventory document,
   enforce "no active declaration", persist a `PENDING` declaration.
2. **Call carrier** (no transaction): resolve one physical dispatch location from
   all shipment warehouses, merge account and location carrier settings, build the
   request, decrypt credentials and call the provider.
3. **Finalize** (short transaction): lock the declaration, store the result
   (`CREATED` with waybill number / `FAILED` with error).

External HTTP never runs inside a DB transaction, so row locks are never held across
network I/O. Conflict exceptions are thrown outside `wrapInTransaction` (otherwise
Doctrine closes the EntityManager and a bulk run would abort).

## Delivery cost estimation (recalculation)

`DeliveryCostCalculator` is a shared, carrier-neutral, read-only estimator (no
transactions, no persistence) used by both the admin order form and the storefront
checkout. It receives a `DeliveryCostRequest`: the store, carrier, destination
delivery selection (carrier refs + recipient), COD/payer choices and a list of
`DeliveryCostPackage` (one per sending warehouse).

For each package it resolves the warehouse to a sending point
(`SendingPointResolver::resolveForWarehouse`), builds a `DeliveryShipmentRequest`
(`DeliveryShipmentRequestFactory::buildRequest`) with per-package parcels and COD
amount, and calls the provider's `getPrice`. Priced packages are summed; the optional
cash-on-delivery service fee is summed separately as `codFee`. Packages that cannot be
priced become warnings instead of failing the whole request:

- product missing weight, line without a warehouse, no enabled sending point for the
  warehouse, carrier without a pricing capability, or missing destination city.

`DeliveryCostQuote.successful` is true only when every package is priced; otherwise the
total is partial (or null) and `warnings` explains why. The shipment-document path
(`ShippingDeclarationService::estimatePrice`) is unchanged and still prices a single
posted shipment; the two paths now share the same request-building seam.

- **Admin**: `POST /api/admin/store/{store_id}/order/delivery-estimate`
  (`OrderDeliveryEstimateController`, permission `order.edit`) recomputes from the live
  order form, grouping line items by their chosen warehouse. A fully successful total is
  stored in `Order.deliveryCost` (hidden form field) and shown on the order; the COD
  service fee is persisted separately in `Order.codFee` (kept out of `deliveryCost` and
  the order total) and restored on the form when reopened.
- **Storefront**: `CheckoutPreviewController` calls `StorefrontDeliveryCostEstimator`
  after delivery validation and returns a `delivery` block with `totalCost`, `codFee`,
  packages and warnings. `StorefrontDeliveryOriginResolverInterface` resolves the cart's
  sending warehouses with the same preferred-stock policy used by storefront order
  creation, then groups lines by warehouse. A fully successful delivery `totalCost` is
  folded into the authoritative checkout total and pricing fingerprint; `codFee` is not
  part of the order total because it is a carrier service fee paid on receipt.

## Invariants

- One active declaration per shipment document (`PENDING/CREATED/IN_TRANSIT/DELIVERED/RETURNED`);
  a new one is allowed only after `CANCELED`/`FAILED`. The reserve step re-checks under a row lock.
- Bulk generation isolates each shipment (own transaction + carrier call); partial
  success is reported as created/skipped/failed.
- Status is set from the carrier API, not the workflow engine; declarations do not
  change order/inventory status.
- Every warehouse in one shipment must resolve to the same dispatch location.
  Shipments with different dispatch locations must be split before declaration generation.
- A responsible user may operate declarations for their dispatch locations. Users
  with `delivery.dispatch.operate_all` may operate every location; background status
  refresh runs in system context.

## Permissions

`delivery.carrier.view`, `delivery.carrier.manage`, `delivery.dispatch.operate_all`, `delivery.declaration.view`,
`delivery.declaration.create`, `delivery.declaration.cancel`. Store scope is enforced
by `AdminStoreAccessSubscriber` plus an explicit owner check in the controller.

## Security

Carrier API credentials are encrypted at rest with libsodium `secretbox` (key derived
from `APP_SECRET`), decrypted only for the duration of an API call, and never echoed
back into the configuration form.

## Operations

- Periodic status refresh: `php bin/console app:delivery:refresh-statuses [--limit=100]`
  (schedule via cron). Carrier/network errors on one declaration do not abort the batch.
- Nova Poshta carrier calls are recorded in `ExternalApiRequestLog` and can be reviewed
  from `System` -> `External API requests`.

## Order address picker

- The order form stores carrier-neutral destination snapshots in `deliveryAddress`,
  `deliveryType`, `deliveryCityRef`/`deliveryCityName` and
  `deliveryWarehouseRef`/`deliveryWarehouseName`.
- Branch and postomat modes use carrier-backed city and warehouse lookup. Courier mode
  keeps the structured city and a free-text street address. An optional courier instruction
  is saved as a general order comment and is not sent to the carrier API. Manual mode keeps
  only the carrier and free-text address, so carrier API failures never block saving an order.

## Adding a carrier

Implement a `DeliveryProviderInterface` adapter with a unique `getCode()`, add a
`DeliveryCarrier` catalog row with the same code, and map request/response plus status
normalization. No orchestration changes are required.

Provider configuration fields declare account or dispatch scope. API keys,
counterparty identifiers and common defaults belong to the account; city,
branch/pickup-address and sender-contact refs belong to `CarrierSendingPoint`.

The provider field schema also assigns account fields to connection or default
sections. `DeliveryConfigurationInspector` uses required-field metadata to build
admin readiness summaries without making live carrier API requests. Incomplete
configuration remains saveable; readiness only explains what is missing.
