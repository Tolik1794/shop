# Storefront API — пілотний rollout (runbook)

Операційний чеклист підключення першого тестового магазину до Storefront API та подальшого
онбордингу наступних сайтів. Адмінка — system of record; клієнтський backend — окремий проєкт із
відновлюваною read-моделлю. Усі виклики server-to-server. Технічні ідентифікатори (команди,
endpoint-и, заголовки) подано в оригіналі.

Пов'язані документи: контракт `docs/storefront-api/openapi.yaml`, деталі сервісу
`docs/services/storefront-integrations.md`, UML `src/Uml/services/14–19_*`.

## Передумови

1. У потрібному магазині створено інтеграцію: `System → Storefront integrations → Create`
   (назва, опційний HTTPS webhook URL, опційні IP/origin allowlists).
2. Токен доступу (`sfi_<publicId>_<secret>`) і webhook-секрет показано **один раз** — збережено у
   secret storage клієнтського backend. У БД адмінки лишається лише hash токена і зашифрований секрет.
3. Клієнт налаштовано на базовий URL `…/api/storefront/v1` і заголовок `Authorization: Bearer <token>`.
4. Перевірка зв'язності: `GET /api/storefront/v1/ping` повертає `200` з `{status, integration, requestId}`.
   Невалідний/відсутній токен → `401 problem+json`; неактивна інтеграція → `403`.

## Крок 1 — первинний snapshot

1. Клієнт тягне `GET /catalog/snapshot` посторінково (`cursor`/`limit`) у **окреме generation**.
2. Усі сторінки одного snapshot мають спільний `snapshotCursor` (поточний max outbox sequence).
3. Read-модель **активується лише після** завантаження всіх сторінок; `snapshotCursor` зберігається
   як стартова позиція для incremental sync.

## Крок 2 — перевірка парності (вручну)

На спільному `snapshotCursor` порівняти адмінку і проєкцію клієнта:

- **Публічний набір** = категорії/товари зі статусом ACTIVE, не видалені, товар додатково sellable
  (це рівно те, що віддає `/catalog/snapshot`).
- Звірити **кількість** публічних категорій і товарів.
- Звірити per-item `publicId` + `revision` (обидві сторони мають ці поля). Збіг `revision` по всіх
  `publicId` = парність read-моделі та system of record.
- Будь-яку розбіжність розслідувати **до** go-live: типова причина — зміни, що сталися під час
  snapshot (підбираються на кроці 3) або неповна активація generation.

## Крок 3 — incremental sync

1. Клієнт тягне `GET /catalog/changes?after=<snapshotCursor>` — впорядковані події (`upsert` несе
   поточний DTO, `delete` — `null`), `nextCursor`, `hasMore`.
2. Батч застосовується і cursor просувається **атомарно** (одна транзакція).
3. `410 sync_cursor_expired` (cursor нижче retention) → безпечний **resnapshot** із кроку 1.
4. Періодичний reconcile (повторний `/catalog/changes` після останнього cursor) компенсує втрачені
   webhook-и.

## Крок 4 — webhooks і cron

1. Задати webhook URL і секрет інтеграції (за потреби `Rotate webhook secret`).
2. Перевірити wire-format на клієнті: підпис `X-Storefront-Signature: sha256=<hmac>`,
   payload `type: catalog.changed` з `latestCursor`; заголовки event-id/timestamp/attempt; відхиляти
   replay за timestamp; обробляти ідемпотентно (зберігати event id + останній cursor).
3. Запланувати з host crontab (адмінка):
   - `php bin/console app:storefront:webhook:deliver` — напр. щохвилини;
   - `php bin/console app:storefront:outbox:prune --days=30` — щодня;
   - `php bin/console app:storefront:health` — напр. кожні 5 хв (пороги `--max-backlog`,
     `--max-lag-seconds`, `--max-webhook-attempts`; non-zero exit + critical-лог при перевищенні).
4. Спроби доставки webhook видно в `System → External API requests` (integration `storefront_webhook`,
   секрети замасковані).

## Крок 5 — checkout / order smoke

1. `POST /checkout/preview` — авторитетний перерахунок цін/знижок/доступності + `fingerprint`;
   ціни клієнта не приймаються.
2. `POST /orders` з `Idempotency-Key` і тим самим `fingerprint` — створює `draft`.
3. Перевірити: draft з'являється у списку замовлень із badge `Клієнтський сайт`, видно інтеграцію,
   client order ID і коментар покупця; менеджер робить ревʼю. Draft не резервує залишки й не запускає
   виробництво.
4. Повтор того самого `Idempotency-Key` + payload → попередня `201` (`Idempotency-Replayed: true`);
   інший payload, повторний `clientOrderId` або застарілий fingerprint → `409`.

## Моніторинг і go/no-go

Go-live для пілота, коли одночасно:

- `app:storefront:health` у межах порогів (backlog, sync lag, webhook failures);
- немає сплесків auth-failure у логах (Monolog-канал `storefront`: `auth.invalid_token` / `auth.missing_token`);
- парність кроку 2 тримається після кількох циклів incremental sync;
- checkout/order smoke (крок 5) проходить, дублі не створюються.

## Rollback

- `Rotate token` — контрольована заміна токена; попередній діє ще 24 години (grace period).
- `Revoke` — остаточне відключення інтеграції (незворотне, анулює всі токени).
- Клієнт зупиняє sync/checkout; локальна проєкція відновлювана повним snapshot. Канонічні дані
  (замовлення, залишки) у адмінці не залежать від стану клієнта.

## Онбординг наступних магазинів

Інтеграції store-scoped і незалежні: повторити кроки 1–5 для кожного нового магазину з власними
токеном і webhook-секретом. Один магазин може мати кілька незалежних storefront-ів.

## Acceptance-чеклист (go-live критерії)

Звести з розділу 8 `STOREFRONT_API_PLAN.md`, зокрема:

- валідний токен відкриває лише прив'язаний Store; revoked/expired → `401`, неактивна інтеграція → `403`;
- неможливо отримати товар/категорію/замовлення іншого Store;
- snapshot і changes містять лише активні публічні дані;
- повторна/невпорядкована webhook-подія не пошкоджує клієнтську БД; пропущені webhook-и відновлює reconcile;
- повторний `POST /orders` не створює дубль; змінений payload з тим самим ключем → `409`;
- зміна ціни/доступності після кешування виявляється на checkout;
- при недоступній адмінці замовлення не створюється, кошик лишається на сайті;
- API-замовлення створюється як `draft` із source/integration/clientOrderId і не резервує товар;
- логи не містять token, webhook secret або customer PII.
