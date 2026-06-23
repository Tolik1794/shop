# Storefront integrations

`StorefrontIntegration` binds one client website backend to one `Store`. It owns the server-to-server access token configuration, webhook signing secret, optional allowlists, lifecycle status and audit timestamps.

## Storefront order creation

`POST /api/storefront/v1/orders` creates an admin-visible draft only after authoritative
checkout recalculation. The request includes `Idempotency-Key`, `clientOrderId`, customer
snapshots, cart items and the fingerprint returned by `/checkout/preview`.

- Idempotency is scoped to one integration; only SHA-256 hashes of the key and canonical
  payload are stored.
- An exact retry returns the original order with `Idempotency-Replayed: true`.
- A reused key with another payload, reused `clientOrderId`, or stale checkout fingerprint
  returns `409`.
- Draft creation does not reserve stock or create production demand.
- `payment.method = cash_on_delivery` is required in v1 and sets `Order.codEnabled`.
- Order creation resolves the Store customer by normalized phone, creates one when absent,
  links it to the draft, and keeps the submitted values as immutable order snapshots.
  Existing customer master data is not overwritten by the public checkout.
- Each stock-backed order entry is assigned the Store warehouse with the greatest available
  quantity (`quantityOnHand - reservedQuantity`). Ties use the lowest warehouse ID. The warehouse
  is still assigned when it cannot cover the whole line; no stock row leaves the entry unassigned.
- Delivery values are snapshots; carrier directory validation is shared with checkout while
  delivery tariff pricing remains outside Storefront API v1.
- `GET /api/storefront/v1/orders/by-client-id/{clientOrderId}` only resolves orders belonging
  to the authenticated integration.

## Storefront customer lookup

`POST /api/storefront/v1/customers/lookup` performs an exact Store-scoped lookup only after
the complete `+380XXXXXXXXX` phone is supplied. It returns autofill fields
(`firstName`, `lastName`, `email`) without an internal customer ID. Responses are
`Cache-Control: no-store`; the endpoint has a dedicated edge rate limit and logs never contain
the phone or returned customer data.

`POST /api/storefront/v1/customers/resolve` performs the same exact Store-scoped phone lookup but
additionally returns the stable customer `publicId` used to link the storefront customer account
(plus the same `firstName`, `lastName`, `email` autofill fields). Like lookup it **never creates a
customer** (customers are still created only on first order), responds `Cache-Control: no-store,
private`, shares the same conservative edge rate limit, and keeps the phone and returned data out of
logs. The `publicId` is a non-PII opaque identifier.

**Trust boundary.** This endpoint (and the customer order endpoints built on `publicId`) returns
order PII keyed by customer. The integration token authorizes the **storefront backend**
(machine-to-machine); the responsibility for verifying that the end user actually **owns the phone
number** (OTP) lies with the storefront. The admin project never sends or verifies OTP and trusts the
storefront's assertion that the phone was verified before these endpoints are called.

## Storefront customer account orders

Two read-only endpoints back the storefront customer account, keyed by the customer `publicId`:

- `GET /api/storefront/v1/customers/{publicId}/orders` — the customer's orders, **scoped to the
  integration's Store and the `Order.customer` FK only** (no phone-snapshot fallback), newest first,
  with the **real** `OrderStatus` lifecycle (`draft, confirmed, awaiting_stock, ready_to_ship,
  partially_shipped, shipped, delivered, completed, canceled, partially_returned, returned`). This is
  deliberately different from `POST /orders`, whose `OrderDto` is draft-only. Cursor/keyset paginated
  (`cursor`/`limit`, mirroring the catalog endpoints); each item carries `itemsCount`, a preview of up
  to three product name snapshots, and a delivery summary. An unknown `publicId` returns `404`.
- `GET /api/storefront/v1/customers/{publicId}/orders/{orderPublicId}` — full details of one order
  that belongs to that customer within the Store: line snapshots, delivery snapshot, current status,
  total, and a **status timeline**. The timeline is built from `OrderHistory` with an allowlist of
  `order.created` and `order.status_changed` events only; comments, edits, entry changes, internal
  notes and actor identities are never exposed. An order of another customer or Store returns `404`.

Both endpoints are read-only and return PII keyed by customer, so the same **trust boundary** applies:
the integration token authorizes the storefront backend, while OTP / phone ownership remains the
storefront's responsibility. They are served under the general `storefront_api` edge rate limit.
Sync model is pull-on-demand (the storefront fetches on account open); status push via the
outbox/webhook pattern is a future enhancement and is not required for the account.

## Storefront delivery directory

The delivery API exposes only carriers enabled for the authenticated Store:

- `GET /api/storefront/v1/delivery/carriers`;
- `GET /api/storefront/v1/delivery/carriers/{carrierCode}/cities`;
- `GET /api/storefront/v1/delivery/carriers/{carrierCode}/warehouses`.

City and warehouse searches use `CarrierAddressLookup` and the locally synchronized carrier
reference tables. Storefront requests never trigger live carrier HTTP calls. An unsynchronized
directory returns `503`; a valid search without matches returns an empty array.

Checkout preview and order creation share `StorefrontDeliveryValidator`. Structured delivery
must reference a cached city and point of the correct type, enabled for the Store and within
the cart’s known weight/volume limits. Order creation stores the resolved city and point names
as historical snapshots. Delivery tariff calculation is not part of Storefront API v1 yet.

## Secret handling

- Access tokens use `sfi_<publicId>_<secret>`.
- Only the secret portion is hashed with Argon2id; plaintext is shown once.
- Token rotation retains the previous hash for 24 hours.
- Webhook secrets are independent from access tokens and encrypted with libsodium using a storefront-specific key derived from `APP_SECRET`.
- Revocation is terminal and invalidates current and previous access tokens.
- Webhook URLs are HTTPS-only in production. The `dev` environment additionally
  permits `http://host.docker.internal:3000` so the Dockerized admin can deliver
  signed events to a locally running storefront.

The admin controller stores newly issued plaintext credentials in the authenticated session only until the one-time credentials page is opened. The response is marked `Cache-Control: no-store`.

## Authorization

- `storefront.integration.view`
- `storefront.integration.manage`
- `storefront.integration.rotate`
- `storefront.integration.revoke`

Default access is granted to the `admin` and `store_admin` groups. Store ownership is always checked in the controller; UI permission checks are not the security boundary.

## API request edge (stage 4)

The stateless firewall `storefront_api` protects `^/(?:uk/)?api/storefront/v1` and authenticates requests by `Authorization: Bearer sfi_<publicId>_<secret>`.

- `StorefrontAccessTokenHandler` parses the token, loads the integration by `publicId` (`StorefrontIntegrationRepository::findOneByPublicId`) and verifies the secret via `StorefrontTokenService::matches`. A malformed token, unknown integration, wrong secret, revoked integration, or expired rotation grace results in `401`.
- An **inactive** integration with a valid secret still authenticates but is granted only `ROLE_STOREFRONT`, not `ROLE_STOREFRONT_ACTIVE`; the `access_control` rule then returns `403`. This matches the contract's "integration is inactive" Forbidden case.
- Successful authentication records `lastUsedAt` through `StorefrontLoginSuccessSubscriber`, throttled to at most once per 60 s, using a version-safe DQL update (`StorefrontIntegrationRepository::touchLastUsedAt`) that does not touch the optimistic-lock `version` column.

### Errors and correlation

- All API errors are rendered as RFC 9457 `application/problem+json` by `StorefrontApiExceptionSubscriber` + `ProblemDetailsFactory`: required `type`, `title`, `status`, `code`, `requestId`, optional `detail`/`instance`, and a `violations` array for validation problems. Internal exception messages are never leaked outside debug.
- `StorefrontRequestIdSubscriber` accepts a bounded, sanitized `X-Request-Id` from the client or generates one, stores it for the request, and echoes it on every response (success and error).
- `GET /api/storefront/v1/ping` is a connectivity/token probe returning `{status, integration, requestId}`.

Origin/IP allowlist enforcement is out of stage 4 (allowlists remain advisory configuration here). Edge rate limiting is implemented at the Nginx layer — see "Rate limiting (stage 12)".

## Sync: outbox, /catalog/changes, webhooks, retention (stage 7)

The catalog change stream is a **transactional outbox**. A Doctrine `onFlush` listener (`CatalogOutboxListener`) writes a `StorefrontOutboxEvent` in the **same transaction** as every Category/Product insert/update/delete. The operation is derived from public-state before/after (`CatalogChangeEventFactory`): a change into/within the public set is an `upsert`, a change out of it (or a removal) is a `delete`. "Public" = `status = ACTIVE`, `deletedAt IS NULL`, and for products `canBeSold = true`. The event's auto-increment `id` is the monotonic cursor.

- `GET /api/storefront/v1/catalog/changes?after={cursor}` returns ordered `CatalogChange` items after the cursor (`upsert` carries the current entity DTO via the stage-6 assemblers; `delete` carries `null`), with `nextCursor` and `hasMore`. A missing/invalid `after` → `422`; a cursor older than the retained window → `410 sync_cursor_expired` (the client rebuilds from `/catalog/snapshot`, whose `snapshotCursor` is the current max sequence).

### Webhooks (signal only)

A webhook is a **coalesced "changes available" signal**, never the data source. `app:storefront:webhook:deliver` (cron) finds active integrations with a webhook URL whose backoff gate has elapsed, atomically claims each (`claimWebhook`), and — when the outbox has advanced past `webhookDeliveredSeq` — POSTs one signed JSON ping `{id, type: 'catalog.changed', store, latestCursor, occurredAt}` to `webhookUrl`. The client then pulls `/catalog/changes`.

- Signature: `X-Storefront-Signature: sha256=` + `HMAC-SHA256(timestamp + '.' + body, <decrypted webhook secret>)`; plus `X-Storefront-Event-Id`, `X-Storefront-Timestamp`, `X-Storefront-Delivery-Attempt`. The timestamp lets the client reject replays.
- On 2xx the delivery cursor advances and backoff resets; otherwise `webhookFailedAttempts`/`webhookNextAttemptAt` apply capped exponential backoff. Delivery-state updates are version-safe partial DQL writes (no optimistic-lock collision with rotation).
- Each attempt is journaled through the existing `ExternalApiRequestRecorder` (`integration = storefront_webhook`), so deliveries appear in the External API requests admin UI with secrets masked.
- `app:storefront:outbox:prune --days=30` removes outbox events past the retention period; clients that fall behind it receive `410` and resnapshot.

Schedule both commands from the host crontab (e.g. deliver every minute, prune daily); no scheduler is bundled.

## Rate limiting (stage 12)

The Storefront API is rate limited at the **Nginx edge** (`docker/nginx/default.conf`), before PHP-FPM, so floods — including unauthenticated and auth-failure traffic — are absorbed without reaching the application. No Symfony rate limiter or new dependency is used.

- **Key.** A `map` resolves the limit key to the `Authorization` header when present (one bucket per integration token), falling back to the client IP (`$binary_remote_addr`) when the header is empty. The fallback is required because an empty `limit_req` key would disable limiting and leave anonymous floods unthrottled.
- **Zones.** `storefront_api` (`rate=10r/s`, `burst=20`, `nodelay`) applies to the whole `^/(?:uk/)?api/storefront/v1` surface; `storefront_write` (`rate=1r/s`, `burst=5`, `nodelay`) applies additionally to `POST /checkout/preview` and `POST /orders`; `storefront_customer_lookup` (`rate=1r/s`, `burst=5`, `nodelay`) protects exact phone lookup separately. The order lookup route stays on the general limit. Values are conservative defaults and are tunable.
- **Response.** A rejected request returns `429` with `Retry-After` and an `application/problem+json` body (`location @storefront_rate_limited`), keeping the error format consistent with the rest of the API. The OpenAPI contract documents `429`/`TooManyRequests` on the write endpoints.

Structured logs, metrics, and alerts for rate-limit events are stage 13.

## Pilot rollout

The step-by-step onboarding runbook for a test store (initial snapshot, manual snapshot↔projection parity check, incremental sync, webhooks/cron, checkout smoke, monitoring, rollback and go-live criteria) lives in `docs/storefront-api/rollout.md`.

## Observability (stage 13)

Operational signals run on a dedicated Monolog channel and an on-demand health command. `symfony/monolog-bundle` is installed; a `storefront` channel (`config/packages/monolog.yaml`) is emitted **directly** to stderr as JSON — not buffered by the prod `fingers_crossed` handler — so warning-level signals are never dropped when a request has no error. Every log context is a whitelist (`event`, `requestId`, `integration` public id, `store` public id, `status`, `code`); it **never** contains a token, webhook secret or customer PII.

Logged events:

- **Auth failures** — `auth.invalid_token` (`StorefrontApiFailureHandler`, bad Bearer token) and `auth.missing_token` (`StorefrontApiEntryPoint`, no credentials), at `warning`. The reason is the framework message key, never the token.
- **Checkout errors / duplicate requests** — centralized in `StorefrontApiExceptionSubscriber`: `order.duplicate_or_conflict` (409, with the conflict `code`), `checkout.validation_failed` (422, with a violation count), `order.concurrency_conflict`, all `warning`; any `5xx` → `api.server_error` at `error`. Routine 404/403 client errors are not logged.
- **Webhook delivery failures** — `webhook.delivery_failed` at `warning` in `StorefrontWebhookDeliveryService::fail()` (complements the per-attempt `ExternalApiRequestLog` journal).

Metrics + alerts — `app:storefront:health` (cron, read-only). For every active webhook subscriber it computes, from existing tables:

- **webhook backlog** = `StorefrontOutboxEventRepository::countAfterForStore(store, webhookDeliveredSeq)` (a COUNT, because the outbox id is globally monotonic across stores);
- **sync lag (s)** = `now − oldestUndeliveredOccurredAtForStore(store, webhookDeliveredSeq)`;
- **webhook failures** = `webhookFailedAttempts` / `webhookNextAttemptAt`.

It prints a table (or `--json` for scraping). Thresholds are options with defaults: `--max-backlog` (500), `--max-lag-seconds` (900), `--max-webhook-attempts` (5). On any breach the command logs a `critical` `health.threshold_breach` event on the `storefront` channel and exits non-zero, so the host cron/monitoring escalates — alerting needs no extra dependency. Schedule it from the host crontab alongside the webhook deliver/prune commands.
