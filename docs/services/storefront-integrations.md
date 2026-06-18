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

## Stage boundary

This module only manages integrations and credentials. The stateless API firewall, token authenticator, origin/IP enforcement and `lastUsedAt` updates belong to Storefront API stage 4.
