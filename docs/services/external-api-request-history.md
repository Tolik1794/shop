# External API request history

Outbound integrations record diagnostic request history in `ExternalApiRequestLog`.
The log is append-only and is shown in the store admin under `System` ->
`External API requests`.

## Scope

- Store-scoped integration calls set `store_id`; global calls such as NBU exchange-rate
  sync keep `store_id` empty and are visible from every store context.
- `relatedEntityType`, `relatedEntityId` and `relatedEntityLabel` are polymorphic on
  purpose. They can point to orders, customers, shipping declarations, TTN, payments
  or future integration owners without adding nullable foreign keys for every module.
- Current instrumentation covers Nova Poshta carrier calls and NBU exchange-rate sync.

## Safety

- `ExternalApiPayloadRedactor` masks API keys, tokens, authorization headers, cookies,
  passwords and similar sensitive keys before persistence.
- Request/response body text is capped by `ExternalApiRequestRecorder::MAX_BODY_BYTES`.
  The UI marks truncated payloads and keeps body blocks scrollable.
- JSON and XML are formatted for reading. HTML, plain text, form data and empty bodies
  are rendered as escaped text, never as executable HTML.
- Request history is diagnostic only. Recorder failures are swallowed by external API
  callers so carrier and tax operations are not blocked by audit-log persistence issues.

## Access

The admin page requires `external_api_request.view`. Default `admin` and `store_admin`
groups receive it through `PermissionCatalog` and the matching migration seed.
