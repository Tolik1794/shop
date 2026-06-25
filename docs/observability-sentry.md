# Error monitoring (Sentry)

The admin/storefront backend reports errors through the Sentry SDK
(`sentry/sentry-symfony`). Configuration is fully env-driven, so the DSN can point at
Sentry, **GlitchTip**, or any Sentry-compatible backend without code changes.

## Activation and environment gating

Reporting is **DSN-driven**: the SDK only sends events when `SENTRY_DSN` is non-empty.
The bundle is registered in all environments, but `config/packages/sentry.yaml` forces
`dsn: ~` in `when@dev` and `when@test`, so **dev and test never send events** even if a DSN
leaks into local config. Production (and any future `stage` environment) is covered
automatically once `SENTRY_DSN` is set.

## Environment variables

| Variable | Purpose | Default |
| --- | --- | --- |
| `SENTRY_DSN` | Sentry/GlitchTip DSN. Empty = disabled. | `''` (in `.env`) |
| `SENTRY_ENVIRONMENT` | Environment tag on events. | `%env(APP_ENV)%` |
| `SENTRY_RELEASE` | Release/version tag (e.g. git sha or tag). | `''` |

Defaults for `SENTRY_ENVIRONMENT` / `SENTRY_RELEASE` are declared as `env()` parameters in
`config/packages/sentry.yaml`, so the committed `.env` does not need editing. Set the real
values via the **server environment** or an uncommitted `.env.local` (never commit secrets):

```dotenv
# .env.local (uncommitted)
SENTRY_DSN=https://<key>@<host>/<project>
SENTRY_ENVIRONMENT=prod
SENTRY_RELEASE=2026.06.25
```

### Switching to GlitchTip / another backend

GlitchTip is Sentry-API compatible: just set `SENTRY_DSN` to the GlitchTip project DSN. No
code or config changes required.

## What is NOT sent (expected, non-bug exceptions)

Configured in `sentry.yaml` `options.ignore_exceptions` (matches subclasses too):

- `NotFoundHttpException` (404)
- `AccessDeniedException` / `AccessDeniedHttpException` (403)
- `App\Exception\ConcurrencyConflictException` (409 optimistic-lock race)
- `App\Exception\StorefrontOrderConflictException` (409)
- `App\Exception\StorefrontOrderValidationException` (422 validation)
- `App\Workflow\Exception\WorkflowException` (+ subclasses)
- `App\Service\Delivery\Exception\ShippingDeclarationException` (+ subclasses)
- `App\Exception\ProductionDemandException`, `App\Exception\StockOperationException`,
  `App\Service\Delivery\Exception\DeliveryProviderNotFoundException`

Admin form validation surfaces as form errors (not exceptions), so it never reaches Sentry.

## User context

`App\EventSubscriber\SentryUserContextSubscriber` attaches the authenticated admin/manager to
the event scope (no-op when Sentry is inactive): `id`, `email`, `username`
(nickname → user identifier), and a `user.roles` tag. No request IP/cookies are collected
(`send_default_pii: false`).

## Breadcrumbs

`App\Service\Observability\SentryBreadcrumbRecorder` records the trail leading to an error
(no-op when Sentry is inactive). Recorded for:

- **Order create / edit** — `OrderManager::saveOrderInternal()`
- **Payment record / reversal** — `PaymentManager::savePayment()` / `reversePayment()`
- **Delivery** — `ShippingDeclarationService` (declaration created/failed/canceled)
- **External API requests** — `ExternalApiRequestRecorder::record()` (every integration, incl. Nova Poshta)
- **Failed queue job** — `StorefrontWebhookDeliveryService::fail()`
- **Status changes** — `StatusTransitionBreadcrumbSubscriber` on `StatusTransitionAppliedEvent`
  (confirm/cancel/return/complete for orders/documents)

## Critical errors in prod.log

`config/packages/monolog.yaml` (`when@prod`) adds a `critical_file` handler that duplicates
`error`+ records to `%kernel.logs_dir%/prod.log` (in addition to stderr). Sentry capture is
handled by the bundle's error listener — no Sentry Monolog handler is registered, to avoid
double reporting.

## Verifying the integration

Use the console command (safe; not exposed over HTTP):

```bash
docker exec shop_php php bin/console app:sentry:test
```

- In dev/test or without a DSN it prints a warning and sends nothing.
- With a real DSN (e.g. on stage or via `.env.local`) it sends a test event and prints the
  event ID; confirm it appears in Sentry/GlitchTip with the user context and breadcrumbs.
