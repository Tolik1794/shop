# Storefront integrations

`StorefrontIntegration` binds one client website backend to one `Store`. It owns the server-to-server access token configuration, webhook signing secret, optional allowlists, lifecycle status and audit timestamps.

## Secret handling

- Access tokens use `sfi_<publicId>_<secret>`.
- Only the secret portion is hashed with Argon2id; plaintext is shown once.
- Token rotation retains the previous hash for 24 hours.
- Webhook secrets are independent from access tokens and encrypted with libsodium using a storefront-specific key derived from `APP_SECRET`.
- Revocation is terminal and invalidates current and previous access tokens.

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

Origin/IP allowlist enforcement and rate limiting are out of stage 4 (allowlists remain advisory configuration here; rate limiting is stage 12).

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
