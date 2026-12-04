# Project Overview

> **Українською:** це внутрішня система керування магазинами (адмінка): каталог товарів, замовлення, оплати, закупівлі, виробництво, склад із партійним обліком, доставка, податковий модуль для ФОП та серверний API для клієнтських сайтів. Цей файл — стислий самодостатній опис суті та можливостей проєкту, призначений як контекст для АІ-чату. Основний текст нижче — англійською.

## What it is

An internal, multi-store shop administration system and the **system of record** for all commerce data: catalog, prices, customers, orders, payments, procurement, production, and warehouse stock. It is **not** a public webshop — client storefront websites connect server-to-server through a dedicated Storefront API and keep only a rebuildable read model, while this application owns the data and business rules.

## Tech stack

- PHP >= 8.4, Symfony 7.4, Doctrine ORM
- PostgreSQL 16, Redis 7
- Twig + Webpack Encore / Stimulus (AdminKit theme) for the admin UI
- Docker Compose for local and production environments
- PHPUnit for tests

## Capabilities

**Catalog** — products with categories, parameters, images, relations between products, measurement units; multi-currency prices with exchange rates (including NBU sync) and configurable discount rules.

**Customers** — customer records with labels and order history, shared per store.

**Orders** — order lifecycle managed by an explicit workflow module (`draft → confirmed`, `→ canceled`); order entries keep price/name/currency snapshots; comments with read state, fulfillment sources per entry, and a full order history timeline. Historical documents are never recalculated from current prices.

**Payments** — payment recording, review, reversal, and payment history tied to orders.

**Procurement** — purchases from suppliers with statuses and receipt of goods into warehouse stock.

**Production** — production orders based on recipes with material consumption and demand planning driven by confirmed orders.

**Warehouse & stock** — multiple warehouses; stock with FIFO batches, stock movements, reservations, inventory documents (post/cancel with strict invariants), inventory reasons, and background reconcilers for stock and reservations.

**Delivery** — carrier integrations (accounts, configuration, locally cached carrier reference data such as cities/warehouses) and shipping declarations linked to orders.

**Tax module (Ukrainian sole proprietor / ФОП)** — income records, tax accruals, reporting periods, report drafts, and tax rate sets.

**Storefront API v1** (`/api/storefront/v1`) — server-to-server contract for client sites: per-store Bearer-token auth; catalog sync via transactional outbox, HMAC-signed webhook signal, cursor-based change feed, and full snapshot; exact customer lookup; checkout preview with an authoritative pricing fingerprint; idempotent order creation (creates a draft, no stock reserved until a manager confirms); read-only delivery lookups. Errors follow RFC 9457 problem+json.

**Product feeds** — per-store secret URLs (`/feed/{publicId}/{token}.xml`) that export the sellable catalog, prices and stock as a YML/XML feed for marketplaces (Prom, Rozetka) and price aggregators.

**Multi-store & access control** — stores with legal entities; permission-based RBAC (stable permission codes, user groups, individual allow/deny, per-store assignment) enforced in controllers, services, and UI.

**Cross-cutting** — optimistic locking plus row-level concurrency guards on all mutable business documents; status history; external API request log; Sentry observability; UI in English with Ukrainian translations.

## Architecture in one paragraph

A practical layered Symfony monolith: Controllers handle HTTP only; Forms handle input and validation; Managers perform business operations on entities; Services hold reusable technical logic; Repositories contain queries only; Twig renders without business logic. Status changes go through a dedicated workflow module (`src/Workflow/`) with explicit transition definitions, guards, and actions. Business-critical history (orders, payments, stock movements, posted documents, exchange rates used in documents) is never physically deleted — statuses, reversals, and snapshots are used instead. State-changing flows run in transactions with deterministic row locking to survive concurrent edits.

## Where to look deeper

- `docs/architecture.md` — layers and the Storefront API boundary
- `docs/business-flows.md` — key business scenarios end to end
- `docs/admin-user-guide.md` — user-facing admin guide (Ukrainian)
- `docs/services/` — per-service documentation (RBAC, concurrency, delivery, stock reconcilers, storefront integrations, …)
- `docs/storefront-api/openapi.yaml` — Storefront API contract
- `src/Uml/` — PlantUML diagrams: database model, service architecture
