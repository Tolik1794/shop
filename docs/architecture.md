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
