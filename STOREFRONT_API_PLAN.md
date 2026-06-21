# План Storefront API та інтеграції клієнтських сайтів

## Статус реалізації

| Етап | Результат | Статус |
|---:|---|---|
| 1 | Основна специфікація, ownership-матриця, словник і sequence diagrams | `completed` |
| 2 | OpenAPI-контракт | `completed` |
| 3 | StorefrontIntegration, admin CRUD, RBAC і керування токенами | `completed` |
| 4 | Stateless authentication, problem details і request correlation | `completed` |
| 5 | SEO та media-модель каталогу, міграція, UML та i18n | `completed` |
| 6 | Catalog snapshot та incremental changes | `completed` |
| 7 | Transactional outbox, webhooks і reconcile | `completed` |
| 8 | Read model на клієнтському backend | `completed` |
| 9 | Checkout preview | `completed` |
| 10 | Ідемпотентне створення draft-замовлення | `completed` |
| 11 | Storefront API доставки | `completed` |
| 12 | Rate limiting | `completed` |
| 13 | Логи, метрики й alert-и | `completed` |
| 14 | Загальна документація, UML та переклади | `completed` |
| 15 | Пілотний rollout | `completed` |

Поточна точка: **усі 15 етапів завершені**.

### Правила виконання етапів

1. За один цикл реалізується лише один етап.
2. Перед змінами перевіряються актуальний код, залежності та незакомічені зміни.
3. Зміни не повинні включати функціональність наступного етапу або сторонній рефакторинг.
4. Після реалізації виконуються релевантні перевірки через Docker, крім локальної генерації PlantUML.
5. Результат, змінені файли, перевірки та наступний етап записуються в журнал виконання цього файла.
6. Статус етапу змінюється на `completed` лише після успішних перевірок.
7. Після завершення етапу робота зупиняється до окремої команди користувача.
8. Git commit автоматично не створюється.

## Результат

Цей файл є основною специфікацією для Codex/Claude Code під час поетапної реалізації.

Архітектура:

- Symfony-адмінка — system of record для магазинів, каталогу, SEO, медіа, цін, залишків, доставки та замовлень.
- Клієнтський сайт — окремий backend-застосунок із власною БД.
- Клієнтська БД зберігає локальну read-модель каталогу, кошики, сесії, оформлення сайту та технічний стан синхронізації.
- Checkout завжди перевіряє критичні дані через адмінку.
- При недоступній адмінці замовлення не приймається, але кошик зберігається.
- API-замовлення створюється у статусі `draft` для перевірки менеджером.

## 1. Межі відповідальності

### Ownership-матриця

| Дані або процес | Канонічне джерело | Дані на клієнтському сайті | Напрям синхронізації | Поведінка при недоступності адмінки |
|---|---|---|---|---|
| Store і storefront capabilities | Адмінка | Read-only проєкція | Адмінка → сайт | Використовується остання проєкція для перегляду |
| Категорії, товари, параметри та зв’язки | Адмінка | Read model для каталогу | Адмінка → сайт | Каталог доступний з останнього успішного snapshot |
| SEO, описи та медіа каталогу | Адмінка | Read model і кеш похідних ресурсів | Адмінка → сайт | Показується остання синхронізована версія |
| Ціни, знижки та валюти | Адмінка | Read model для показу | Адмінка → сайт; повторна перевірка під час checkout | Кошик можна переглядати, checkout блокується |
| Залишки, виробнича доступність і backorder policy | Адмінка | Наближена read model | Адмінка → сайт; повторна перевірка під час checkout | Дані позначаються як непідтверджені, checkout блокується |
| Доставка і довідники перевізників | Адмінка | Опціональний кеш довідників | Адмінка → сайт або live API | Checkout блокується, якщо неможливо перевірити вибір |
| Кошики, сесії, обране та UI-стан | Клієнтський сайт | Канонічні локальні дані | Не синхронізуються в адмінку до checkout | Продовжують працювати локально |
| Сторінки сайту, меню та UI-конфігурація | Клієнтський сайт | Канонічні локальні дані | Локальне керування | Продовжують працювати локально |
| Checkout preview | Адмінка | Тимчасова відповідь і pricing fingerprint | Сайт → адмінка → сайт | Не підтверджувати checkout |
| Замовлення | Адмінка | `clientOrderId`, результат створення і локальний статус відправлення | Сайт → адмінка; статуси адмінки можуть проєктуватися назад | Не створювати локально підтверджене замовлення |
| Складські резерви та виробничий попит | Адмінка | Не зберігаються | Не синхронізуються | Не виконуються до підтвердження draft менеджером |
| Sync cursor і webhook inbox | Клієнтський сайт | Канонічний технічний стан інтеграції | Локальне оновлення після API/webhook | Повторити reconcile після відновлення |
| Outbox і webhook delivery attempts | Адмінка | Лише отримані event IDs | Адмінка → сайт | Retry з backoff; сайт відновлюється через changes API |

### Адмінка зберігає

- Store, Category, Product, параметри й зв’язки товарів.
- SEO slug/title/description, товарні описи та зображення.
- Актуальні ціни, знижки, валюти.
- Залишки, доступність виробництва та backorder policy.
- Перевізників і правила доставки.
- Канонічні замовлення та їх статуси.
- Storefront integrations, токени, webhook-конфігурацію.
- Журнал подій синхронізації.

### Клієнтська БД зберігає

- Копію категорій, товарів, медіа, цін і доступності.
- Локальний sync cursor та inbox отриманих webhook-подій.
- Кошики, сесії, обране, UI-конфігурацію, меню та сторінки сайту.
- Чернетки checkout-запитів і технічні журнали інтеграції.
- Копію SEO/медіа лише як проєкцію; зміни повертаються з адмінки.

Не дублювати в клієнтській БД бізнес-операції зі складом, резервами, ціноутворенням або статусами замовлення.

## 2. Підключення до конкретного Store

Додати `StorefrontIntegration`:

- `store`;
- opaque `publicId`;
- назва інтеграції;
- `tokenHash`;
- статус `active/inactive/revoked`;
- webhook URL;
- зашифрований webhook secret;
- дозволені IP/origins як додаткове обмеження, не як автентифікація;
- timestamps, `lastUsedAt`, `tokenRotatedAt`.

Формат токена: `sfi_<publicId>_<randomSecret>`.

- Secret показується лише один раз.
- У БД зберігається тільки password hash.
- `publicId` використовується для пошуку інтеграції.
- Один Store може мати кілька незалежних storefront-ів.
- Ротація створює новий token, старий діє лише протягом явно заданого короткого grace period.
- Адмінка отримує окремі permission-коди для перегляду, створення, ротації та відкликання інтеграцій.

Створити окремий stateless firewall для `^/api/storefront/v1`. Використовувати `Authorization: Bearer ...`; токени не передавати в URL або request body. CORS для API не відкривати, оскільки виклики виконує backend клієнтського сайту.

## 3. Контракт Storefront API v1

Використовувати нативні Symfony-контролери, request/response DTO та Validator. Не серіалізувати Doctrine entities напряму.

Загальні правила:

- prefix `/api/storefront/v1`;
- JSON, UTF-8;
- opaque string IDs;
- money — decimal strings;
- timestamps — ISO 8601 UTC;
- cursor pagination;
- помилки — `application/problem+json` за RFC 9457;
- `X-Request-Id` у запитах, відповідях і логах;
- версія API змінюється лише при breaking changes.

### Context і каталог

- `GET /context` — Store, валюта, локаль, доступні можливості.
- `GET /catalog/snapshot` — повний початковий snapshot із пагінацією.
- `GET /catalog/changes?after={cursor}` — послідовні зміни після cursor.
- `GET /categories`.
- `GET /categories/{publicId}`.
- `GET /products`.
- `GET /products/{publicId}`.
- `POST /products/resolve` — пакетне отримання актуальних товарів для кошика.

Catalog DTO містить тільки публічні поля. Собівартість, склади, постачальники, внутрішні коментарі й службові статуси не експортуються.

### Checkout і доставка

- `POST /checkout/preview` — авторитетний перерахунок цін, знижок і доступності.
- `GET /delivery/carriers`.
- `GET /delivery/carriers/{id}/cities`.
- `GET /delivery/carriers/{id}/warehouses`.
- `POST /orders` — створення draft-замовлення.
- `GET /orders/by-client-id/{clientOrderId}` — server-to-server перевірка результату повторного запиту.

`POST /orders` вимагає:

- `Idempotency-Key`;
- унікальний `clientOrderId`;
- customer snapshots;
- product public IDs і кількості;
- очікуваний pricing fingerprint;
- вибрані дані доставки.

Адмінка повторно перевіряє Store, активність товарів, ціни, знижки та доступність. Ціни від клієнта ніколи не приймаються як істина.

Замовлення отримує source `storefront` і зв’язок із `StorefrontIntegration`. Повторний idempotency key з тим самим payload повертає збережену відповідь; з іншим payload — `409 Conflict`.

## 4. Каталожна модель

Додати стабільні `publicId` для Category і Product.

Розширити каталог:

- slug;
- short/long description;
- SEO title і description;
- ordered product images;
- alt text;
- статус публікації;
- revision/updatedAt для синхронізації.

Перед schema changes перевірити наявні upload/image patterns. Використати LiipImagine для похідних форматів, не зберігати generated URLs як канонічні дані.

Окрема міграція повинна:

- додати поля й унікальні індекси в межах Store;
- безпечно заповнити public IDs для наявних записів;
- не змінювати історичні бізнес-дані;
- оновити відповідні `src/Uml/database/` PlantUML і SVG.

## 5. Синхронізація

Реалізувати transactional outbox без додавання Messenger у v1:

- `StorefrontOutboxEvent` з послідовним cursor, Store, resource type/publicId, event type, revision і timestamp.
- Подія створюється в тій самій транзакції, що й бізнес-зміна.
- Webhook є сигналом про зміну, а не єдиним джерелом даних.
- Клієнт після webhook забирає зміни через `/catalog/changes`.
- Періодичний reconcile відновлює пропущені або невпорядковані події.
- Повний snapshot дозволяє перебудувати локальну read-модель.

Webhook:

- HMAC-SHA256 підпис;
- event ID, timestamp і delivery attempt у headers;
- захист від replay;
- exponential backoff;
- журнал результатів;
- console-команда доставки outbox-подій для cron;
- окрема команда очищення старих доставлених подій після retention period.

Клієнт обробляє webhook і зміни ідемпотентно, зберігаючи унікальний event ID та останній успішний cursor.

## 6. Основні сценарії взаємодії

### Первинний snapshot і перехід до incremental sync

```mermaid
sequenceDiagram
    autonumber
    participant Site as Client backend
    participant API as Storefront API
    participant DB as Client database

    Site->>API: GET /api/storefront/v1/catalog/snapshot
    API-->>Site: items, nextCursor, snapshotCursor
    Site->>DB: Upsert page in one transaction

    loop while nextCursor exists
        Site->>API: GET snapshot?cursor=nextCursor
        API-->>Site: items, nextCursor, snapshotCursor
        Site->>DB: Upsert page in one transaction
    end

    Site->>DB: Mark snapshot complete and save snapshotCursor
    Site->>API: GET /catalog/changes?after=snapshotCursor
    API-->>Site: Changes after snapshot
    Site->>DB: Apply changes and advance cursor atomically
```

Вимоги:

- усі сторінки одного snapshot повинні використовувати узгоджену межу `snapshotCursor`;
- read model стає активною лише після повного snapshot;
- зміни, що виникли під час snapshot, забираються через changes API після його завершення.

### Webhook як сигнал і отримання змін за cursor

```mermaid
sequenceDiagram
    autonumber
    participant Admin as Admin transaction
    participant Outbox as Outbox
    participant Site as Client webhook endpoint
    participant API as Storefront API
    participant DB as Client database

    Admin->>Outbox: Commit business change and outbox event
    Outbox->>Site: Signed webhook with event ID and latest cursor
    Site->>Site: Verify HMAC, timestamp and replay window
    Site->>DB: Record event ID idempotently
    Site-->>Outbox: 2xx accepted
    Site->>API: GET /catalog/changes?after=currentCursor
    API-->>Site: Ordered changes and next cursor
    Site->>DB: Apply batch and advance cursor atomically
```

Вимоги:

- webhook не містить повну канонічну модель і не замінює changes API;
- duplicate webhook повертає успішну відповідь без повторного застосування даних;
- втрата webhook компенсується періодичним reconcile.

### Checkout preview і створення draft-замовлення

```mermaid
sequenceDiagram
    autonumber
    participant Browser
    participant Site as Client backend
    participant API as Storefront API
    participant Order as Checkout/Order use cases

    Browser->>Site: Submit cart and customer/delivery data
    Site->>API: POST /checkout/preview
    API->>Order: Recalculate prices, discounts and availability
    Order-->>API: Authoritative preview and pricing fingerprint
    API-->>Site: Preview
    Site-->>Browser: Show confirmed totals

    Browser->>Site: Confirm order
    Site->>API: POST /orders with Idempotency-Key and fingerprint
    API->>Order: Revalidate and create draft through OrderManager
    Order-->>API: Draft order ID and number
    API-->>Site: Created response
    Site-->>Browser: Order accepted for manager review
```

Вимоги:

- сайт не передає авторитетну ціну;
- `POST /orders` повторно перевіряє fingerprint і commerce-дані;
- timeout після відправлення не є підставою створювати новий order з іншим ключем;
- повторний запит використовує той самий `Idempotency-Key` або перевіряє результат за `clientOrderId`;
- створення draft не резервує товар і не запускає виробничий попит.

## 7. Реалізація по етапах

1. Підтримувати цей файл як основну специфікацію, додати data ownership table, sequence diagrams і словник термінів.
2. Зафіксувати OpenAPI-контракт у `docs/storefront-api/openapi.yaml` до написання контролерів.
3. Додати `StorefrontIntegration`, admin CRUD, RBAC, token generation/rotation/revocation.
4. Налаштувати stateless authentication, єдиний problem-details renderer і request correlation.
5. Розширити Category/Product SEO та media-моделлю, виконати migration, UML та i18n.
6. Реалізувати DTO/repository queries для catalog snapshot і incremental changes без N+1.
7. Додати transactional outbox, webhook delivery, retry та reconcile flow.
8. На клієнтському backend створити catalog projection, webhook inbox, sync state і атомарний projection updater.
9. Реалізувати checkout preview з використанням наявних pricing/discount/availability сервісів.
10. Реалізувати ідемпотентне створення draft-замовлення через окремий UseCase/Handler, який викликає `OrderManager`, а не дублює його правила.
11. Додати delivery endpoints поверх наявних carrier services.
12. Додати rate limiting у Nginx: окремі ліміти за Authorization header для API та жорсткіший ліміт для checkout/order endpoints.
13. Додати логи, метрики, alert-и для auth failures, webhook backlog, sync lag, checkout errors і duplicate requests.
14. Оновити `docs/architecture.md`, `docs/business-flows.md`, `docs/admin-user-guide.md`, UML та українські переклади.
15. Запускати rollout для одного тестового Store, порівняти snapshot і локальну проєкцію, після чого підключати наступні сайти.

## 8. Тести та acceptance criteria

- Валідний token відкриває тільки прив’язаний Store.
- Revoked/expired token повертає `401`; неактивна інтеграція — `403`.
- Неможливо отримати товар, категорію або замовлення іншого Store.
- Snapshot і changes містять лише активні публічні дані.
- Повторна або невпорядкована webhook-подія не пошкоджує клієнтську БД.
- Пропущені webhook-и відновлюються reconcile-запитом.
- Повторний `POST /orders` не створює duplicate order.
- Змінений payload з тим самим idempotency key повертає `409`.
- Ціна або доступність, змінена після локального кешування, виявляється під час checkout.
- При недоступній адмінці замовлення не створюється, а кошик залишається на сайті.
- API-order створюється як `draft`, має source/integration/clientOrderId і не резервує товар до підтвердження.
- Логи не містять token, webhook secret або customer PII.
- Є contract tests, controller tests, security tests, sync tests і concurrency tests.
- Перевірки виконуються через Docker; schema changes супроводжуються migration dry-run, UML regeneration та translation check.

## 9. Свідомо поза v1

- Особистий кабінет і авторизація покупців.
- Онлайн-оплати та платіжні webhooks.
- Автономне приймання замовлень при недоступній адмінці.
- Прямі browser-to-admin API calls.
- GraphQL.
- OAuth2 server/API Platform.
- Двостороннє редагування каталогу.
- Автоматичне підтвердження і резервування API-замовлень.

## 10. Словник термінів

| Термін | Значення в межах інтеграції |
|---|---|
| Store | Магазин в адмінці та верхня межа ізоляції commerce-даних. |
| StorefrontIntegration | Окреме server-to-server підключення клієнтського сайту до одного Store зі своїми токеном, webhook secret і статусом. |
| System of record | Єдине канонічне джерело даних, яке має право остаточно визначати їх значення. Для commerce-даних це адмінка. |
| Read model | Відновлювана локальна проєкція даних, оптимізована для читання клієнтським сайтом. |
| Snapshot | Узгоджена повна вибірка публічних даних Store для первинної або аварійної перебудови read model. |
| Cursor | Opaque монотонна позиція в потоці змін; клієнт не повинен інтерпретувати її структуру. |
| Transactional outbox | Таблиця подій, записи якої створюються в одній транзакції з бізнес-змінами для гарантованої подальшої доставки. |
| Webhook | Підписаний сигнал від адмінки про наявність нових змін; не є єдиним джерелом даних. |
| Reconcile | Періодичне отримання змін після останнього cursor для виявлення і відновлення пропущених webhook-подій. |
| Idempotency key | Ключ операції запису, який гарантує, що безпечний повтор того самого запиту не створить дубль. |
| Pricing fingerprint | Opaque відбиток авторитетного checkout preview, який дозволяє виявити зміну ціни, знижки або доступності перед створенням order. |
| Client order ID | Унікальний ідентифікатор checkout на стороні клієнтського backend для пошуку результату та додаткового захисту від дублів. |
| Draft order | Канонічне замовлення в адмінці, яке очікує перевірки менеджером і ще не запускає резервування чи виробничий попит. |

## 11. Практики, на яких базується рішення

- Symfony Access Token authentication і Bearer header.
- OWASP API Security Top 10: object-level authorization, resource limits, inventory API surface.
- RFC 9457 для уніфікованих API-помилок.
- RFC 9111 для validators, ETag і контрольованого кешування.
- Idempotency keys для безпечного повторення order requests.
- CloudEvents-подібний envelope для event ID/type/source/time без обов’язкового впровадження всього стандарту.

Джерела:

- [Symfony Access Token Authentication](https://symfony.com/doc/7.4/security/access_token.html)
- [Symfony Rate Limiter](https://symfony.com/doc/7.4/rate_limiter.html)
- [OWASP API Security Top 10](https://owasp.org/API-Security/editions/2023/en/0x11-t10/)
- [RFC 9457 Problem Details](https://www.rfc-editor.org/rfc/rfc9457.html)
- [RFC 9111 HTTP Caching](https://www.rfc-editor.org/rfc/rfc9111.html)
- [Stripe Idempotent Requests](https://docs.stripe.com/api/idempotent_requests)
- [CloudEvents](https://cloudevents.io/)

## 12. Припущення

- Клієнтський сайт має server-side backend і окрему БД.
- З’єднання з адмінкою виконується лише server-to-server.
- SEO, описи та медіа редагуються в адмінці.
- Клієнтська БД є відновлюваною проєкцією commerce-даних.
- Перша версія підтримує гостьовий checkout.
- API не змінює існуючі admin AJAX contracts.
- Нові Composer-залежності для v1 не додаються для API-функціональності. Виняток (свідома ревізія на
  етапі 13): для спостережуваності додано стандартний `symfony/monolog-bundle` як ops-інструмент.

## Журнал виконання

### Етап 1 — завершено

- Дата: `2026-06-18`.
- Результат:
  - додано таблицю прогресу 15 етапів;
  - визначено правила поетапної реалізації;
  - додано ownership-матрицю;
  - додано словник термінів;
  - додано sequence diagrams для snapshot, webhook sync і checkout;
  - зафіксовано ключові failure modes та межі відповідальності.
- Змінені файли: `STOREFRONT_API_PLAN.md`.
- Перевірки:
  - статичний перегляд структури Markdown і Mermaid-блоків;
  - `git diff --check`.
- Git commit: не створювався.
- Наступний етап: **2 — OpenAPI-контракт у `docs/storefront-api/openapi.yaml`**.

### Етап 2 — завершено

- Дата: `2026-06-18`.
- Результат:
  - створено OpenAPI `3.1.2` контракт для Storefront API v1;
  - описано 14 endpoint-ів context, catalog, checkout, delivery та orders;
  - додано Bearer security scheme, RFC 9457 problem details і validation errors;
  - зафіксовано cursor pagination, snapshot/change contracts та webhook;
  - описано одну валюту Store, aggregate availability і автоматичний fulfillment;
  - описано checkout fingerprint, idempotency та створення draft-замовлення;
  - зафіксовано типізовані delivery payload-и без внутрішніх warehouse/batch IDs.
- Змінені файли:
  - `docs/storefront-api/openapi.yaml`;
  - `STOREFRONT_API_PLAN.md`.
- Перевірки:
  - YAML успішно розібрано через Symfony YAML у PHP-контейнері;
  - перевірено 14 унікальних `operationId`;
  - перевірено наявність цілей для всіх локальних `$ref`;
  - `git diff --check`.
- Git commit: не створювався.
- Наступний етап: **3 — `StorefrontIntegration`, admin CRUD, RBAC і керування токенами**.

### Етап 3 — завершено

- Дата: `2026-06-18`.
- Результат:
  - додано store-scoped `StorefrontIntegration` з optimistic version, статусами, audit timestamps та optional IP/origin allowlists;
  - додано нову Doctrine migration для інтеграцій і чотирьох permission-кодів без застосування міграції;
  - реалізовано admin CRUD, store isolation, CSRF, RBAC і terminal revoke;
  - реалізовано opaque access tokens `sfi_<publicId>_<secret>`, Argon2id hash, 24-годинний grace period та одноразовий показ;
  - реалізовано незалежний encrypted webhook secret і його ротацію;
  - додано concurrency-safe rotate/revoke з row lock і HTTP 409 для конфліктів;
  - оновлено menu, English/Ukrainian i18n, admin/service docs, database/service UML та SVG;
  - додано unit, manager, controller-auth і permission tests.
- Основні змінені файли:
  - `src/Entity/StorefrontIntegration.php`;
  - `src/Manager/StorefrontIntegrationManager.php`;
  - `src/Controller/Admin/StorefrontIntegrationController.php`;
  - `src/Service/Storefront/*`;
  - `templates/admin/storefront_integration/*`;
  - `migrations/Version20260618180000.php`;
  - `src/Security/PermissionCatalog.php`;
  - `docs/services/storefront-integrations.md`;
  - `src/Uml/database/13_Storefront_Integration.puml`;
  - `src/Uml/services/14_Storefront_Integration.puml`;
  - `tests/Service/Storefront/*`;
  - `tests/Manager/StorefrontIntegrationManagerTest.php`;
  - `tests/Controller/StorefrontIntegrationControllerTest.php`.
- Перевірки:
  - 18 релевантних PHPUnit-тестів: успішно, 56 assertions;
  - `php bin/console lint:container`;
  - `php bin/console lint:twig templates`;
  - `php bin/console lint:yaml translations/messages.en.yaml translations/messages.uk.yaml`;
  - `php bin/console debug:translation uk --domain=messages --only-missing`;
  - `php bin/console doctrine:migrations:migrate --dry-run --no-interaction`: одна нова migration, 24 SQL queries;
  - Doctrine mapping валідний; database schema очікувано не синхронна до застосування нової migration;
  - PlantUML SVG перегенеровано локально;
  - `git diff --check`.
- Повний PHPUnit suite зупинено після 481/572 тестів через тривалу відсутність прогресу в наявному блоці `StockReservationServiceTest`; тести етапу 3 окремо проходять.
- Git commit: не створювався.
- Наступний етап: **4 — stateless authentication, problem details і request correlation**.

### Етап 4 — завершено

- Дата: `2026-06-18`.
- Результат:
  - додано stateless firewall `storefront_api` для `^/(?:uk/)?api/storefront/v1` з Bearer access-token автентифікацією;
  - реалізовано `StorefrontAccessTokenHandler`, який резолвить токен у `StorefrontIntegration` через новий `findOneByPublicId` і `StorefrontTokenService::matches` (malformed/unknown/revoked/expired-grace → 401);
  - неактивна інтеграція автентифікується, але без `ROLE_STOREFRONT_ACTIVE`, тому access-control повертає 403;
  - додано `StorefrontApiEntryPoint` (missing token) і `StorefrontApiFailureHandler` (invalid token), обидва віддають однаковий 401 problem+json;
  - реалізовано RFC 9457 `application/problem+json` через `ProblemDetailsFactory` і `StorefrontApiExceptionSubscriber` (403/404/409/500, без витоку внутрішніх повідомлень поза debug);
  - реалізовано кореляцію `X-Request-Id` через `StorefrontRequestIdSubscriber` (приймає безпечний клієнтський id або генерує, відлунює у відповіді);
  - додано version-safe throttled оновлення `lastUsedAt` через `StorefrontLoginSuccessSubscriber` і `touchLastUsedAt` DQL update (не чіпає `version`);
  - додано пробний `GET /api/storefront/v1/ping`;
  - додано service UML `15_Storefront_Api_Security` зі згенерованим SVG і оновлено `docs/services/storefront-integrations.md`.
- Основні змінені/додані файли:
  - `config/packages/security.yaml`;
  - `src/Security/Storefront/StorefrontApiUser.php`;
  - `src/Security/Storefront/StorefrontAccessTokenHandler.php`;
  - `src/Security/Storefront/StorefrontApiEntryPoint.php`;
  - `src/Security/Storefront/StorefrontApiFailureHandler.php`;
  - `src/Service/Storefront/ProblemDetailsFactory.php`;
  - `src/Service/Storefront/StorefrontApiRequest.php`;
  - `src/EventSubscriber/StorefrontRequestIdSubscriber.php`;
  - `src/EventSubscriber/StorefrontApiExceptionSubscriber.php`;
  - `src/EventSubscriber/StorefrontLoginSuccessSubscriber.php`;
  - `src/Controller/Api/Storefront/PingController.php`;
  - `src/Repository/StorefrontIntegrationRepository.php`;
  - `src/Uml/services/15_Storefront_Api_Security.puml` + `.svg`;
  - `docs/services/storefront-integrations.md`;
  - `tests/Security/Storefront/StorefrontAccessTokenHandlerTest.php`;
  - `tests/Controller/StorefrontApiAuthTest.php`.
- Перевірки:
  - `php bin/console lint:container`;
  - `php bin/console lint:yaml config/packages/security.yaml`;
  - `php bin/console lint:twig templates`;
  - `php bin/console debug:router | grep storefront`: `/api/storefront/v1/ping` (+`/uk/` варіант) зареєстровано;
  - `php bin/console doctrine:schema:validate --skip-sync`: mapping валідний;
  - `php bin/console debug:translation uk --domain=messages --only-missing`: нових ключів немає (API problem titles — стабільні машинні рядки, не admin UI);
  - стейдж-3 міграцію застосовано до **тестової** БД (з дозволу) для функціональних тестів; dev/prod БД не змінювалися, нової міграції етап не додає;
  - 27 storefront PHPUnit-тестів: успішно, 62 assertions (6 unit handler + 7 functional auth + 14 наявних стейдж-3);
  - `git diff --check`.
- Git commit: не створювався.
- Наступний етап: **5 — SEO та media-модель каталогу, міграція, UML та i18n**.

### Етап 5 — завершено

- Дата: `2026-06-18`.
- Результат:
  - додано до `Category` поля `publicId`, `slug`, `seoTitle`, `seoDescription`, `revision` з unique-індексами `(public_id)` і `(store_id, slug)`;
  - додано до `Product` поля `publicId`, `slug`, `shortDescription`, `description`, `seoTitle`, `seoDescription`, `revision`, зв'язок `images` та unique-індекси `(public_id)`, `(store_id, slug)`;
  - додано сутність `ProductImage` (`publicId`, `fileName`, `alt`, `sortOrder`) з FK `ON DELETE CASCADE` і unique `(public_id)`;
  - публікаційним сигналом залишено наявний `ActiveStatusEnum.status` (ACTIVE = опубліковано), нового поля не додавали;
  - `revision` — звичайний лічильник, що інкрементується менеджером (`bumpRevision`), без `#[ORM\Version]`, щоб не нав'язувати optimistic-lock і stale-form на всі правки каталогу;
  - додано сервіси `PublicIdGenerator` і `CatalogSlugGenerator` (AsciiSlugger + унікальність у межах магазину);
  - `CategoryManager`/`ProductManager.save` призначають publicId, генерують унікальний slug і бампають revision; `ProductManager.addUploadedImages` завантажує файли через наявний `FileUploader` у теку `/product/image`;
  - `CatalogIdentityListener` (prePersist) гарантує `publicId`/`slug` на будь-якому шляху persist (фікстури, тести, ad-hoc) — без правок десятків наявних тест-хелперів;
  - `ProductImageFileListener` (postRemove) видаляє файл зображення з диска при видаленні рядка;
  - форми `CategoryType`/`ProductType` розширено полями slug/SEO/описів; додано `ProductImageType` і мультизавантаження `newImages`; адмін-шаблони показують мініатюри через нову Twig-функцію `product_image_path` + `imagine_filter`;
  - додано LiipImagine filter sets `product_thumbnail`, `product_gallery`;
  - оновлено UML `02_Catalog`, `10_Database_Invariants_And_Indexes`, `Database` (+ SVG), переклади en/uk та `docs/admin-user-guide.md`.
- Основні змінені/додані файли:
  - `src/Entity/Category.php`, `src/Entity/Product.php`, `src/Entity/ProductImage.php`;
  - `src/Repository/ProductImageRepository.php`;
  - `src/Service/Catalog/PublicIdGenerator.php`, `src/Service/Catalog/CatalogSlugGenerator.php`;
  - `src/Manager/CategoryManager.php`, `src/Manager/ProductManager.php`;
  - `src/EventListener/CatalogIdentityListener.php`, `src/EventListener/ProductImageFileListener.php`;
  - `src/Form/Admin/Type/CategoryType.php`, `src/Form/Admin/Type/ProductType.php`, `src/Form/Admin/Type/ProductImageType.php`;
  - `src/Controller/Admin/ProductController.php`;
  - `src/Twig/CatalogImageExtension.php`;
  - `templates/admin/category/form.html.twig`, `templates/admin/product/form.html.twig`;
  - `config/packages/liip_imagine.yaml`;
  - `migrations/Version20260618190000.php`;
  - `src/Uml/database/02_Catalog.*`, `10_Database_Invariants_And_Indexes.*`, `Database.*`;
  - `translations/messages.en.yaml`, `translations/messages.uk.yaml`, `docs/admin-user-guide.md`;
  - `tests/Service/Catalog/*`, `tests/Manager/ProductManagerCatalogTest.php`, `tests/Database/BusinessConstraintsTest.php`.
- Перевірки:
  - `php bin/console lint:container`;
  - `php bin/console lint:twig templates`;
  - `php bin/console lint:yaml config/packages/liip_imagine.yaml translations/messages.en.yaml translations/messages.uk.yaml`;
  - `php bin/console debug:translation uk --domain=messages --only-missing`: missing-ключів немає;
  - `php bin/console doctrine:migrations:migrate --dry-run --no-interaction`: 1 нова міграція, 32 SQL;
  - стейдж-5 міграцію застосовано до **тестової** БД (з дозволу); dev/prod не змінювалися;
  - `php bin/console doctrine:schema:validate` (test): mapping коректний і БД синхронна;
  - PHPUnit: каталожні тести (13) + регресійний прогін product/category/order/warehouse/storefront (84) — успішно;
  - PlantUML SVG перегенеровано локально;
  - `git diff --check`.
- Git commit: не створювався.
- Наступний етап: **6 — catalog snapshot та incremental changes**.

### Етап 6 — завершено

- Дата: `2026-06-18`.
- Результат:
  - реалізовано read-only catalog API під `/api/storefront/v1`: `GET /context`, `GET /categories`, `GET /categories/{publicId}`, `GET /products`, `GET /products/{publicId}`, `POST /products/resolve`, `GET /catalog/snapshot`;
  - усі відповіді — JSON DTO (`src/Dto/Storefront/*`, `JsonSerializable`), ніколи не серіалізуються Doctrine-сутності; усі запити scoped до автентифікованого Store;
  - `/catalog/changes` свідомо відкладено до етапу 7 (потребує outbox: `eventId`, послідовний cursor, `delete`-події); `snapshotCursor` віддається як opaque forward-compatible токен (`{seq:0}`);
  - додано `Store.publicId` (VARCHAR(32) unique) для `/context` — окрема міграція з backfill через `gen_random_uuid()`, заповнення гарантує `CatalogIdentityListener` (prePersist) для всіх шляхів persist;
  - N+1 усунено: для списків застосовано batch-запити (ціна `priceBase`, доступність `SUM(CASE...)`, параметри, зв'язки, зображення — по одному запиту), category/unit fetch-join у list QB;
  - ціна = поточна REGULAR `priceBase` (базова валюта) з fallback на `baseSalePrice`; availability = `max(0, onHand-reserved)` по складах магазину, статус in_stock/backorder/production/unavailable;
  - реалізовано opaque keyset cursor (`CursorCodec`), пагінація списків і snapshot (категорії, потім товари); невалідний cursor → 422 problem+json;
  - store isolation: токен одного магазину не бачить дані іншого (404/порожні списки).
- Основні змінені/додані файли:
  - `src/Entity/Store.php`, `migrations/Version20260618200000.php`, `src/EventListener/CatalogIdentityListener.php`;
  - `src/Dto/Storefront/*` (Seo, Money, Availability, Unit, ProductParameter, ProductRelation, ProductMedia, Category, Product, Context, page-envelopes);
  - `src/Service/Storefront/Catalog/*` (`StorefrontCatalogFormatter`, `CursorCodec`, `StorefrontProductAssembler`, `StorefrontStoreResolver`);
  - `src/Repository/{Product,Category,ProductPrice,WarehouseStock,ProductParameter,ProductRelation,ProductImage}Repository.php` (storefront QB + batch методи);
  - `src/Controller/Api/Storefront/{Context,Category,Product,ProductResolve,CatalogSnapshot}Controller.php`;
  - `src/Uml/database/01_Core_Store_Users.*`, `10_Database_Invariants_And_Indexes.*`;
  - `tests/Service/Storefront/Catalog/CursorCodecTest.php`, `tests/Controller/StorefrontCatalogApiTest.php`.
- Перевірки:
  - `php bin/console lint:container`;
  - `php bin/console debug:router | grep storefront`: 7 нових endpoint-ів (+`/uk/` варіанти);
  - `php bin/console doctrine:migrations:migrate --dry-run --no-interaction`: 1 нова migration, 6 SQL;
  - стейдж-6 міграцію застосовано до **тестової** БД (з дозволу); dev/prod не змінювалися;
  - `php bin/console doctrine:schema:validate` (test): mapping коректний і БД синхронна;
  - `php bin/console debug:translation uk --domain=messages --only-missing`: нових ключів немає (UI-тексту не додано);
  - PHPUnit: 29 storefront-тестів (catalog + auth) + регресійний прогін 63 тестів (catalog/store/order/dashboard) — успішно;
  - PlantUML SVG перегенеровано локально;
  - `git diff --check`.
- Git commit: не створювався.
- Наступний етап: **7 — transactional outbox, webhooks і reconcile (з `/catalog/changes`)**.

### Етап 7 — завершено

- Дата: `2026-06-19`.
- Результат:
  - додано transactional outbox `StorefrontOutboxEvent` (id = монотонний cursor, eventPublicId, store, resourceType, resourcePublicId, operation upsert|delete, revision, occurredAt);
  - `CatalogOutboxListener` (Doctrine `onFlush`) записує подію в **тій самій транзакції**, що й зміна Category/Product (insert/update/delete); `CatalogChangeEventFactory` визначає upsert/delete за public-станом до/після (public = ACTIVE + не видалено, для товару ще canBeSold);
  - **важливо**: pre-зміни значення беруться з `UnitOfWork::getEntityChangeSet()` (не з `getOriginalEntityData`, який після `computeChangeSet` уже містить новий стан), із нормалізацією enum/bool із backing-формату;
  - реалізовано `GET /catalog/changes?after={cursor}`: впорядковані `CatalogChange` (upsert → поточний DTO через stage-6 assemblers, delete → null), `nextCursor`, `hasMore`; `after` обов'язковий → 422; курсор нижче retention → **410 `sync_cursor_expired`** через per-store prune-watermark `Store.storefrontPrunedSeq`;
  - `snapshotCursor` тепер = max outbox sequence (раніше hardcoded 0), тож свіжий клієнт стартує з актуального watermark;
  - вебхук — **coalesced сигнал**: `StorefrontWebhookDeliveryService` шле один підписаний JSON-ping `{id, type, store, latestCursor, occurredAt}` коли `maxSeq > deliveredSeq`; HMAC-SHA256 (`StorefrontWebhookSigner`) у заголовку `X-Storefront-Signature` + event-id/timestamp/attempt; 2xx → просування cursor, інакше capped-exponential backoff; стан доставки — version-safe partial-DQL поля на `StorefrontIntegration`;
  - кожна спроба журналюється через наявний `ExternalApiRequestRecorder` (integration `storefront_webhook`) — видно в адмін-UI External API requests із маскуванням секретів;
  - console-команди `app:storefront:webhook:deliver` (claim-lease проти подвійної доставки) і `app:storefront:outbox:prune --days` (просуває watermark, потім видаляє).
- Основні змінені/додані файли:
  - `src/Entity/StorefrontOutboxEvent.php`, `src/Repository/StorefrontOutboxEventRepository.php`;
  - `src/EventListener/CatalogOutboxListener.php`, `src/Service/Storefront/Catalog/CatalogChangeEventFactory.php`;
  - `src/Service/Storefront/Catalog/CatalogChangeAssembler.php`, `src/Controller/Api/Storefront/CatalogChangesController.php`, `src/Dto/Storefront/CatalogChange*.php`;
  - `src/Service/Storefront/Webhook/{StorefrontWebhookSigner,StorefrontWebhookDeliveryService}.php`;
  - `src/Command/{DeliverStorefrontWebhooks,PruneStorefrontOutbox}Command.php`;
  - `src/Entity/StorefrontIntegration.php` (+5 delivery полів), `src/Entity/Store.php` (+`storefrontPrunedSeq`), `src/Repository/{StorefrontIntegration,Store,Category}Repository.php`;
  - `src/Controller/Api/Storefront/CatalogSnapshotController.php` (snapshotCursor);
  - `migrations/Version20260618210000.php`;
  - `src/Uml/database/{13_Storefront_Integration,10_Database_Invariants_And_Indexes,01_Core_Store_Users}.*`, `src/Uml/services/16_Storefront_Sync.*`;
  - `docs/services/storefront-integrations.md`;
  - `tests/Service/Storefront/Catalog/CatalogChangeEventFactoryTest.php`, `tests/Service/Storefront/Webhook/StorefrontWebhookSignerTest.php`, `tests/Service/Storefront/Webhook/StorefrontWebhookDeliveryServiceTest.php`, `tests/Controller/StorefrontCatalogChangesApiTest.php`.
- Перевірки:
  - `php bin/console lint:container`; `debug:router` — `/catalog/changes` (+`/uk/`); команди `app:storefront:*` зареєстровані й виконуються;
  - `doctrine:migrations:migrate --dry-run`: 1 нова migration, 16 SQL;
  - стейдж-7 міграцію застосовано до **тестової** БД (з дозволу); dev/prod не змінювалися;
  - `doctrine:schema:validate` (test): mapping коректний і БД синхронна;
  - `debug:translation uk --only-missing`: нових ключів немає;
  - PHPUnit: 44 storefront-тести (auth/catalog/changes/outbox/webhook) + 68 регресійних — успішно;
  - PlantUML SVG перегенеровано локально; `git diff --check`.
- Git commit: не створювався.
- Наступний етап: **8 — read model на клієнтському backend (catalog projection, webhook inbox, sync state, атомарний projection updater)**.

### Етап 8 — завершено

- Дата: `2026-06-19`.
- Результат:
  - додано PostgreSQL + Drizzle schema/migration для category/product projection, sync state і webhook inbox;
  - snapshot завантажується в окреме generation та активується атомарно лише після завершення всіх сторінок;
  - incremental changes і opaque cursor застосовуються в одній транзакції; `410 sync_cursor_expired` запускає безпечну перебудову snapshot;
  - lease у sync state не допускає паралельних projection updater-ів;
  - додано server-only Storefront API client, signed webhook endpoint, idempotent inbox, Nitro task і reconcile кожні 5 хвилин;
  - додано локальні read-only endpoint-и `/api/catalog/categories`, `/api/catalog/products`, `/api/catalog/products/{slug}`;
  - browser API переведено на локальний `/api`; Storefront token і webhook secret залишаються private runtime config;
  - зафіксовано фактичний webhook wire-format адмінки: `sha256=` і `type: catalog.changed`; OpenAPI етапу 2 ще містить застарілі `v1=` / `catalog.changes_available` і має бути синхронізований у відповідному admin/doc етапі.
- Основні змінені/додані файли:
  - `server/database/schema.ts`, `server/database/migrations/*`, `drizzle.config.ts`, `compose.yaml`;
  - `server/services/catalog-projection.ts`, `server/utils/storefront-{upstream,webhook}.ts`;
  - `server/api/webhooks/storefront/catalog.post.ts`, `server/api/catalog/*`, `server/tasks/catalog/sync.ts`;
  - `shared/types/storefront.ts`, `tests/*`, `README.md`, `AGENTS.md`, `ROADMAP.md`.
- Перевірки:
  - Drizzle migration застосована до чистого PostgreSQL 17 у Docker;
  - Vitest: 7 тестів успішно (HMAC/replay + PostgreSQL snapshot/incremental/rollback/rebuild/duplicate webhook);
  - `npm run typecheck`;
  - `npm run build`;
  - `git diff --check`.
- Git commit: не створювався.
- Наступний етап: **9 — checkout preview в адмін-проєкті**.

### Етап 9 — завершено

- Дата: `2026-06-19`.
- Результат:
  - реалізовано авторитетний `POST /api/storefront/v1/checkout/preview` (read-only, без записів/локів/міграції);
  - перерахунок дзеркалить admin order builder: ціна через `CatalogPriceResolver::tryResolve` (catalog → baseSalePrice), знижка через `ProductDiscountResolver::defaultRule()->getPercent()`, лінійна математика 4-dp як в `OrderCalculator`/`OrderEntryDiscountService` (без below-cost guard, бо немає користувача);
  - доступність — batch `WarehouseStockRepository::findAvailableQuantitiesByStore` + `Store::isAllowBackorders()` + `Product::isCanBeManufactured()`; статус винесено у спільний `CatalogAvailability`, який тепер використовує і stage-6 assembler (без розбіжностей);
  - issues за контрактом: product_not_found / invalid_quantity / price_unavailable / product_unavailable / quantity_unavailable; `canCreateOrder = немає issues`;
  - детермінований `CheckoutFingerprint` (sha256 над сортованими лініями + total, 64-hex) — `CheckoutPricingCalculator`/`CheckoutResult` зроблені для повторного використання в етапі 10 (re-validation → 409);
  - поле `delivery` приймається, але не валідовується (валідація і вартість доставки — етап 11);
  - structural-помилки тіла → 422 problem+json; гроші форматуються під `Currency.decimalPlaces`.
- Основні змінені/додані файли:
  - `src/Controller/Api/Storefront/CheckoutPreviewController.php`;
  - `src/Service/Storefront/Checkout/{CheckoutPricingCalculator,CheckoutResult,CheckoutFingerprint}.php`;
  - `src/Service/Storefront/Catalog/CatalogAvailability.php` (+ рефактор `StorefrontProductAssembler`);
  - `src/Dto/Storefront/{CheckoutIssueDto,CheckoutLineDto,CheckoutPreviewDto}.php`;
  - `tests/Service/Storefront/Checkout/*`, `tests/Controller/StorefrontCheckoutPreviewApiTest.php`.
- Перевірки:
  - `php bin/console lint:container`; `debug:router` — `/checkout/preview` (+`/uk/`);
  - `doctrine:schema:validate` (test): mapping коректний і БД синхронна (схема не змінювалась);
  - `debug:translation uk --only-missing`: нових ключів немає;
  - PHPUnit: 10 checkout-тестів + 77 регресійних (storefront catalog/changes/auth + order) — успішно;
  - `git diff --check`.
- Git commit: не створювався.
- Наступний етап: **10 — ідемпотентне створення draft-замовлення через окремий UseCase/Handler, який викликає `OrderManager`**.

### Етап 10 — завершено

- Дата: `2026-06-19`.
- Результат:
  - реалізовано `POST /api/storefront/v1/orders` та `GET /api/storefront/v1/orders/by-client-id/{clientOrderId}` з ізоляцією за автентифікованою `StorefrontIntegration`;
  - додано окремий `StorefrontOrderCreateHandler`: транзакція та row lock інтеграції серіалізують конкурентні POST, а `OrderManager` лишається єдиним шляхом створення і перерахунку order;
  - точний повтор `Idempotency-Key` + canonical payload повертає попередню `201`-відповідь з `Idempotency-Replayed: true`; інший payload, повторний `clientOrderId` або застарілий checkout fingerprint повертають `409`;
  - `Order` отримав stable `publicId`, `source`, зв’язок із storefront integration, `clientOrderId`, SHA-256 hashes idempotency key/canonical payload і customer comment snapshot;
  - storefront draft повторно проходить `CheckoutPricingCalculator`, не приймає клієнтські ціни/знижки, зберігає product/customer/delivery snapshots і записує history із source `integration`;
  - draft не створює stock reservations, production demand або inventory mutations;
  - delivery payload структурно перевіряється і зберігається як snapshot; live-перевірка carrier city/warehouse та delivery pricing залишені етапу 11;
  - admin order list/show показують storefront badge, integration, client order ID і customer comment;
  - додано migration, OpenAPI уточнення 64-hex fingerprint, English/Ukrainian i18n, admin/service docs, database/service UML та SVG.
- Основні змінені/додані файли:
  - `src/Entity/Order.php`, `src/Enum/OrderSource.php`, `src/EventListener/OrderIdentityListener.php`;
  - `src/Service/Storefront/Order/*`, `src/Controller/Api/Storefront/OrderController.php`, `src/Dto/Storefront/OrderDto.php`;
  - `src/Manager/OrderManager.php`, `src/Service/Discount/OrderEntryDiscountService.php`, `src/Workflow/History/OrderHistoryRecorder.php`;
  - `migrations/Version20260619100000.php`;
  - `templates/admin/order/{_index_row,show}.html.twig`;
  - `docs/storefront-api/openapi.yaml`, `docs/services/storefront-integrations.md`, `docs/admin-user-guide.md`;
  - `src/Uml/database/{05_Sales_Orders,13_Storefront_Integration,Database}.*`, `src/Uml/services/17_Storefront_Order_Creation.*`;
  - `tests/Controller/StorefrontOrderApiTest.php`, `tests/Service/Storefront/Order/StorefrontOrderPayloadHasherTest.php`.
- Перевірки:
  - migration `Version20260619100000` застосовано до **тестової** БД з дозволу; dev/prod БД не змінювалися;
  - `doctrine:migrations:status --env=test`: 42/42 migrations, latest version;
  - `doctrine:schema:validate --env=test`: mapping коректний, test schema синхронна;
  - 13 targeted storefront-order/checkout тестів: успішно, 48 assertions;
  - 119 storefront/order regression тестів: успішно, 715 assertions;
  - `lint:container`, `lint:twig templates`, `lint:yaml` для OpenAPI/i18n;
  - `debug:translation uk --domain=messages --only-missing`: missing-ключів немає;
  - order routes зареєстровані для базового та `/uk/` prefix;
  - PlantUML SVG перегенеровано локально;
  - `git diff --check`.
- Git commit: не створювався.
- Наступний етап: **11 — Storefront API доставки поверх наявних carrier services**.

### Етап 11 — завершено

- Дата: `2026-06-19`.
- Результат:
  - реалізовано read-only Storefront delivery API: `GET /delivery/carriers`, `GET /delivery/carriers/{carrierCode}/cities`, `GET /delivery/carriers/{carrierCode}/warehouses`;
  - carriers ізольовані за автентифікованим Store і повертаються лише за наявності active carrier + enabled account/store link;
  - `supportedTypes` визначаються через provider capability: structured address provider віддає warehouse/postomat/courier/manual, provider без address capability — manual;
  - city/warehouse lookup читає лише локальний `CarrierReference*` cache через `CarrierAddressLookup`; live carrier HTTP та автоматичний sync зі storefront request не запускаються;
  - warehouse endpoint мапить internal branch → public warehouse, підтримує type/query/weight/volume filters і повертає capacity flag `fits`;
  - невідомий або недоступний Store carrier повертає `404`, validation errors — `422`, несинхронізований directory — `503`, коректний пошук без збігів — порожній `200`;
  - додано спільний `StorefrontDeliveryValidator`: checkout preview повертає `delivery_invalid`, а order handler повторно перевіряє carrier, city, point type, city ownership і capacity;
  - cart weight/volume обчислюються з наявних product measurements без довіри до клієнтських значень;
  - створене замовлення зберігає нормалізовані city/warehouse name snapshots;
  - delivery tariff не включено у total/fingerprint, оскільки v1 contract не містить delivery quote;
  - admin AJAX response shape, schema та existing delivery UI не змінювалися.
- Основні змінені/додані файли:
  - `src/Controller/Api/Storefront/DeliveryController.php`;
  - `src/Service/Storefront/Delivery/*`, `src/Dto/Storefront/Delivery*Dto.php`;
  - `src/Controller/Api/Storefront/CheckoutPreviewController.php`;
  - `src/Service/Storefront/Order/StorefrontOrderCreateHandler.php`;
  - `src/Service/Delivery/CarrierAddressLookup.php`;
  - `docs/storefront-api/openapi.yaml`, `docs/services/storefront-integrations.md`, `src/Service/Delivery/README.md`;
  - `src/Uml/services/18_Storefront_Delivery.*`;
  - `tests/Controller/StorefrontDeliveryApiTest.php`, storefront checkout/order controller tests.
- Перевірки:
  - 17 targeted delivery/checkout/order тестів: успішно, 72 assertions;
  - 197 storefront/order/delivery regression тестів: успішно, 1042 assertions;
  - `lint:container`, `lint:twig templates`, `lint:yaml` для OpenAPI/i18n;
  - `debug:translation uk --domain=messages --only-missing`: missing-ключів немає;
  - `doctrine:schema:validate --env=test`: mapping коректний, test schema синхронна;
  - `doctrine:migrations:status --env=test`: 42/42 migrations, нової migration немає;
  - delivery routes зареєстровані для базового та `/uk/` prefix;
  - PlantUML SVG згенеровано локально;
  - `git diff --check`.
- Git commit: не створювався.
- Наступний етап: **12 — rate limiting для Storefront API та жорсткіші ліміти checkout/order endpoint-ів**.

### Етап 12 — завершено

- Дата: `2026-06-19`.
- Результат:
  - реалізовано edge rate limiting Storefront API на рівні **Nginx** (`docker/nginx/default.conf`), до PHP-FPM, тож флуд (включно з неавтентифікованим/auth-failure) поглинається без доступу до застосунку; нових Composer-залежностей не додано (Symfony Rate Limiter не використовується);
  - ключ ліміту через `map`: `Authorization` header для автентифікованих (один бакет на integration-токен) із fallback на `$binary_remote_addr` при порожньому header (порожній `limit_req`-ключ вимкнув би лімітування і лишив анонімні флуди без захисту);
  - дві зони: загальна `storefront_api` (`rate=10r/s`, `burst=20`, `nodelay`) на весь `^/(?:uk/)?api/storefront/v1`; жорсткіша `storefront_write` (`rate=1r/s`, `burst=5`, `nodelay`) додатково на write-endpoint-и `POST /checkout/preview` і `POST /orders`;
  - жорсткий location `$`-anchored на шляху, тож `GET /orders/by-client-id/{id}` лишається лише на загальному ліміті;
  - відмова → `429` з `Retry-After` і `application/problem+json` тілом через named `@storefront_rate_limited`, узгоджено з рештою API; OpenAPI документує `429`/`TooManyRequests`;
  - значення — консервативні tunable defaults; логи/метрики/alert-и rate-limit подій свідомо лишено етапу 13.
- Основні змінені/додані файли:
  - `docker/nginx/default.conf` (`map` + 2× `limit_req_zone` у http-context; 3 location-блоки);
  - `docs/storefront-api/openapi.yaml` (`429` на `checkout/preview`, нота в `info.description`);
  - `docs/services/storefront-integrations.md` (розділ «Rate limiting (stage 12)», правка stage-4 нотатки).
- Перевірки:
  - `docker compose exec nginx nginx -t`: syntax ok, test successful (після `restart nginx` для пере-під'єднання single-file bind-mount на macOS);
  - поодинокий запит не лімітується (`/ping` → 401, не 429);
  - паралельний burst x60 на `/ping`: 22 пройшло, 38 → `429` (загальна зона);
  - write burst на `/checkout/preview`: ~6 пройшло, далі `429` (жорстка зона); тіло `429` — `application/problem+json` з `Retry-After: 1`;
  - `GET /orders/by-client-id/{id}` x15 послідовно: без раннього `429` (лише загальна зона);
  - `php bin/console lint:yaml docs/storefront-api/openapi.yaml`: valid;
  - PHPUnit не зачіпається (BrowserKit б'є по kernel, не через Nginx; PHP-коду не змінювали);
  - `git diff --check`.
- Без міграцій, без правок Entity/DB/UML, без i18n (429-тіло — машинний problem+json рядок); `docker-compose.yml` не змінювався.
- Git commit: не створювався.
- Наступний етап: **13 — логи, метрики й alert-и для auth failures, webhook backlog, sync lag, checkout errors і duplicate requests**.

### Етап 13 — завершено

- Дата: `2026-06-19`.
- Результат:
  - встановлено `symfony/monolog-bundle` (свідома ревізія припущення v1 «без нових залежностей» для
    ops-інструменту); додано виділений Monolog-канал `storefront`, що пишеться **напряму** у stderr
    (JSON), не буферизуючись prod-`fingers_crossed`, тож `warning`-сигнали не губляться без помилки запиту;
  - структуроване логування зі whitelist-контекстом (`event`, `requestId`, `integration`, `store`,
    `status`, `code`) — **без** token/secret/PII: auth failures (`auth.invalid_token`,
    `auth.missing_token`), checkout/duplicate/conflict/5xx централізовано в `StorefrontApiExceptionSubscriber`
    (`order.duplicate_or_conflict`, `checkout.validation_failed`, `order.concurrency_conflict`, `api.server_error`),
    webhook (`webhook.delivery_failed`);
  - нова read-only cron-команда `app:storefront:health`: gauges з наявних таблиць (backlog =
    `countAfterForStore`, sync lag = `oldestUndeliveredOccurredAtForStore`, webhook failures);
    table/`--json`; пороги `--max-backlog`/`--max-lag-seconds`/`--max-webhook-attempts` (500/900/5);
    при перевищенні → `critical`-лог `health.threshold_breach` + **non-zero exit** (cron ескалює);
  - backlog рахується як COUNT недоставлених подій магазину (outbox id глобально-монотонний),
    не різниця cursor-ів.
- Основні змінені/додані файли:
  - `config/packages/monolog.yaml` (канал `storefront` + handler), `config/bundles.php`, `composer.json/lock`;
  - `src/Security/Storefront/{StorefrontApiFailureHandler,StorefrontApiEntryPoint}.php`,
    `src/EventSubscriber/StorefrontApiExceptionSubscriber.php`,
    `src/Service/Storefront/Webhook/StorefrontWebhookDeliveryService.php`;
  - `src/Command/StorefrontHealthCommand.php` (новий);
  - `src/Repository/StorefrontOutboxEventRepository.php` (+2 read-методи),
    `src/Repository/StorefrontIntegrationRepository.php` (+`findActiveWithWebhook`);
  - `docs/services/storefront-integrations.md`, `src/Uml/services/16_Storefront_Sync.*`;
  - `tests/Command/StorefrontHealthCommandTest.php`,
    `tests/Security/Storefront/StorefrontApiFailureHandlerLoggingTest.php`,
    `tests/Service/Storefront/Webhook/StorefrontWebhookDeliveryServiceTest.php` (ctor +logger).
- Перевірки:
  - `composer require symfony/monolog-bundle` (через Docker `php`); recipe застосовано;
  - `lint:container`, `lint:yaml config/packages/monolog.yaml`, `lint:twig templates` — OK;
  - `debug:autowiring logger` — `Psr\Log\LoggerInterface $storefrontLogger → monolog.logger.storefront`;
  - `app:storefront:health` і `--json` — звіт gauges; перевірено non-zero exit + critical-лог при `--max-backlog=0`;
  - `doctrine:migrations:status --env=test`: 42/42, нової migration немає; схема без змін;
  - `debug:translation uk --only-missing`: нових ключів немає;
  - PHPUnit: 3 нові тести (39 assertions) + 78 storefront-регресійних (264 assertions) — успішно;
    тест webhook-сервісу оновлено під новий ctor-arg;
  - PlantUML SVG перегенеровано локально; `git diff --check`.
- Без міграцій (схема не змінювалась), без OpenAPI-змін (API-поверхня не змінилась), без i18n (CLI/лог —
  машинні рядки).
- Git commit: не створювався.
- Наступний етап: **14 — оновлення `docs/architecture.md`, `docs/business-flows.md`, `docs/admin-user-guide.md`, UML та українських перекладів**.

### Етап 14 — завершено

- Дата: `2026-06-19`.
- Результат:
  - `docs/architecture.md`: розділ «Storefront integration boundary» розширено цілісним v1-оглядом
    (system of record vs read model, API-поверхня, stateless Bearer + problem+json + X-Request-Id,
    outbox/webhook sync, checkout preview + fingerprint, ідемпотентні draft-замовлення, delivery,
    edge rate limiting, observability) з посиланнями на сервісний док і UML 14–19;
  - `docs/business-flows.md`: додано три storefront-потоки у наявному терсному стилі (catalog sync,
    webhook signal, checkout → draft order);
  - `docs/admin-user-guide.md`: розділ «Storefront integrations» перекладено **українською** (узгоджено
    з рештою повністю українського документа) і виправлено рівень заголовка `#` → `##`;
  - `docs/storefront-api/openapi.yaml`: синхронізовано webhook wire-format із фактичною реалізацією
    (відкладено у журналі stage 8): `WebhookSignature.pattern` `^v1=` → `^sha256=`;
    `CatalogWebhook.type` `catalog.changes_available` → `catalog.changed`, додано поля `id`/`store`,
    `required: [id, type, store, latestCursor, occurredAt]`;
  - додано оглядову UML `src/Uml/services/19_Storefront_Overview.*` (компонентний огляд підсистем v1).
- Основні змінені/додані файли:
  - `docs/architecture.md`, `docs/business-flows.md`, `docs/admin-user-guide.md`,
    `docs/storefront-api/openapi.yaml`;
  - `src/Uml/services/19_Storefront_Overview.puml` + `.svg` (нові).
- Перевірки:
  - `lint:yaml` для OpenAPI + en/uk перекладів — valid;
  - OpenAPI розбір через Symfony YAML: 15 `operationId`, webhook type=`catalog.changed`,
    sig pattern=`^sha256=[a-f0-9]{64}$`, required містить `id`/`store`;
  - `debug:translation uk --domain=messages --only-missing` — без пропусків (нових ключів не додано);
  - PlantUML SVG згенеровано локально; `git diff --check` чисто.
- Без міграцій, без правок коду/схеми/API-поведінки, без нових залежностей і message-ключів
  (лише документація відображає наявну поведінку).
- Git commit: не створювався.
- Наступний етап: **15 — пілотний rollout для одного тестового Store з порівнянням snapshot і локальної проєкції**.

### Post-plan enhancement — customer lookup і COD checkout (`completed`)

- Дата: `2026-06-21`.
- Результат:
  - додано exact Store-scoped `POST /customers/lookup` без internal ID, з
    `Cache-Control: no-store` і окремим edge rate limit;
  - `POST /orders` вимагає `payment.method = cash_on_delivery`, включає payment
    у canonical idempotency hash і встановлює `Order.codEnabled`;
  - order handler повторно знаходить Customer за нормалізованим телефоном або
    створює нового, прив’язує його до draft і не перезаписує existing master
    data; підтверджені checkout values зберігаються у snapshots;
  - OpenAPI, service/architecture/business docs, UML і regression tests
    синхронізовано.
- Міграція не потрібна: використано наявні `Order.customer` і `codEnabled`.
- Перевірки: 77 storefront regression tests; focused 14 tests; `lint:container`;
  `lint:twig`; OpenAPI/i18n YAML; `doctrine:schema:validate --env=test`;
  localized routes; `debug:translation uk --only-missing`; `nginx -t`;
  PlantUML SVG; live storefront proxy lookup; `git diff --check`.

### Етап 15 — завершено

- Дата: `2026-06-19`.
- Результат:
  - додано операційний rollout-runbook `docs/storefront-api/rollout.md` для пілота одного тестового
    Store і подальшого онбордингу: передумови (інтеграція/токен/секрет, `ping`), первинний snapshot,
    **ручна перевірка парності** snapshot↔проєкція (count публічних категорій/товарів + per-item
    `publicId`/`revision` на спільному `snapshotCursor`), incremental sync і `410` resnapshot,
    webhooks + cron (`webhook:deliver`/`outbox:prune --days=30`/`health`), checkout/order smoke,
    go/no-go-критерії, rollback (`Rotate`/`Revoke`), онбординг наступних магазинів і acceptance-чеклист;
  - рішення користувача — **runbook-only**: жодного нового коду/команд/тестів; parity-digest свідомо
    не додавали (порівняння через наявний `/catalog/snapshot`);
  - клієнтський backend — окремий проєкт, поза цим репозиторієм (тут лише адмінка/system of record);
  - додано рядок-посилання на runbook у `docs/services/storefront-integrations.md`.
- Основні змінені/додані файли:
  - `docs/storefront-api/rollout.md` (новий);
  - `docs/services/storefront-integrations.md` (розділ «Pilot rollout»).
- Перевірки:
  - звірено точність runbook із кодом: `php bin/console list app:storefront` (3 команди),
    `debug:router | grep storefront` (15 endpoint-ів), webhook `sha256=`/`catalog.changed`,
    опція `--days` (default 30);
  - Markdown sanity; `git diff --check`.
- Без коду, міграцій, UML, залежностей, i18n.
- Git commit: не створювався.
- Наступний етап: **немає — усі 15 етапів плану завершені**.
