# Sales channels: connection-check foundation

Stage 2 of the marketplace plan is in progress. A store-scoped channel stores a name,
active/inactive status and encrypted Prom token. Its version protects edits from stale
submissions. The admin screen can create or edit a channel and run a connection check.
There is also a provider interface and tagged registry. The checker records safe metadata
through `ExternalApiRequestRecorder`.

The Prom provider makes `GET https://my.prom.ua/api/v1/products/list?limit=1` with the
token in the Bearer authorization header. It disables redirects and uses a 10-second
timeout. A successful check requires HTTP 200 and a JSON object with a `products`
array; other responses and transport errors return a safe error code. Empty or malformed
tokens are rejected before making a request. The result contains no response body,
credential, or exception text.

The checker logs the provider, endpoint, method, status, duration, safe query and an error
code when applicable. It does not log request headers or response bodies; callers must
also keep credentials out of the request context. The adapter itself does not access the
database. A successful mocked check does not prove that a real Prom token or account has
the necessary permissions. The response shape and connection must be verified with a
seller test account before marking stage 2 complete.

The new `Version20261115110000` migration must be applied to each target database before
using the screen. The token is encrypted with the existing `CredentialCipher`, whose key
is derived from `APP_SECRET`; changing that secret makes existing ciphertext unreadable.
The token is never displayed after saving. Form submissions disable Symfony profiler
collection so its request collector does not persist the plaintext token. The test action
also disables profiling because outgoing HTTP traces may contain the authorization header.

Permissions are `sales_channel.view`, `sales_channel.manage`,
`sales_channel.credentials` and `sales_channel.sync`. The store-access subscriber checks
the store, and the controller rejects a channel belonging to a different store. The test
action is a CSRF-protected POST. An edit locks the row inside a transaction and checks the
submitted version before applying changes. The HTTP check runs outside the transaction.

Still required for the full planned stage: the product-link mapping, channel settings
and the rest of the provider contract. A successful connection with a real Prom token
also remains to be verified. The check only requires product read access and does not
prove order or product write permissions.
