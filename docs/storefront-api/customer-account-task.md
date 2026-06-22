# Storefront API — підтримка особистого кабінету клієнта (task для admin)

> Задача для AI-агента / розробника **admin-проєкту** (`shop`). Згенеровано з боку
> storefront-проєкту (`modular_furniture`) як узгодження server-to-server контракту.
> Адмінка лишається system of record. Технічні ідентифікатори подано в оригіналі.

## Контекст

Storefront (`modular_furniture`) додає **особистий кабінет клієнта**: логін через
Google/Apple (OAuth) + **верифікація номера телефону через SMS OTP**, після чого кабінет
показує замовлення клієнта (статуси поточних + історія).

Архітектура звʼязки — **identity at the edge**:

- Storefront володіє автентифікацією кінцевого користувача (OAuth) і **сам верифікує
  володіння номером телефону** (OTP). Адмінка SMS не надсилає.
- Адмінка лишається system of record для customers/orders і довіряє існуючому
  **integration token** (machine-to-machine). Storefront *стверджує*, що телефон
  верифіковано, і лише після цього звертається до нижченаведених endpoint-ів.
- Ключ звʼязки — **нормалізований телефон** (`+380XXXXXXXXX`, `Customer::normalizePhone()`),
  унікальний у межах store.

Поточні обмеження адмінки, які блокують кабінет (саме їх і треба усунути):

1. У `Customer` **немає публічного ідентифікатора** (`publicId`), назовні віддається лише
   автозаповнення без id (`POST /customers/lookup`).
2. **Немає endpoint-у списку замовлень клієнта** — є лише `GET /orders/by-client-id/{id}`
   в межах однієї інтеграції.
3. Назовні `Order.status` **зафіксовано як `draft`** (`OrderDto`) — реальний lifecycle не
   віддається.

Sync-модель кабінету — **pull on-demand** (storefront тягне замовлення при відкритті
кабінету). Webhook-push — опційне майбутнє (пункт 7), для MVP не потрібен.

---

## Обсяг змін

### 1. Стабільний публічний ідентифікатор клієнта — `Customer.publicId`

- Додати поле `publicId` (UUID, unique, not null) до `src/Entity/Customer.php` за зразком
  `Order`/`Product`/`StorefrontIntegration` (ті вже мають `publicId`).
- Міграція Doctrine: додати колонку + unique index, **backfill** для існуючих рядків
  (згенерувати UUID для кожного). Узгодити з partial-index/soft-delete конвенціями таблиці.
- Генерувати `publicId` при створенні `Customer` (зокрема у
  `StorefrontOrderCreateHandler::resolveCustomer()`, де клієнт створюється при першому
  замовленні).
- `publicId` **не PII**; його можна віддавати назовні для звʼязки кабінету.

### 2. Resolve-by-phone endpoint (тільки пошук, без створення)

`POST /api/storefront/v1/customers/resolve`

- Тіло: `{ "phone": "+380XXXXXXXXX" }` (валідація `^\+380[0-9]{9}$`, як у
  `/customers/lookup`).
- Логіка: `CustomerRepository::findOneAvailableByStoreAndPhone(store, phone)`, store
  резолвиться з інтеграції через `StorefrontStoreResolver` (як в інших storefront-контролерах).
- Відповідь:
  ```json
  { "found": true, "customer": { "publicId": "uuid", "firstName": "…", "lastName": "…|null", "email": "…|null" } }
  ```
  або `{ "found": false }`.
- **Не створювати** клієнта тут (створення лишається при першому замовленні), щоб не
  засмічувати CRM акаунтами без замовлень.
- Відмінність від існуючого `POST /customers/lookup`: той лишається анонімним
  автозаповненням **без `publicId`**, `Cache-Control: no-store`. Новий `resolve`
  **повертає `publicId`** для звʼязки кабінету; так само `Cache-Control: no-store, private`,
  телефон/PII не логувати.
- Реалізація: новий метод у `src/Controller/Api/Storefront/CustomerController.php`
  (атрибут `#[Route('/api/storefront/v1/customers/resolve', methods: ['POST'])]`), тонкий
  контролер → repository.

### 3. Список замовлень клієнта

`GET /api/storefront/v1/customers/{publicId}/orders`

- Резолв `Customer` по `publicId` у межах store (інакше `404 resource_not_found`).
- Повертає список замовлень клієнта (FK `Order.customer`; за потреби fallback на
  `customerPhoneSnapshot`). Пагінація за зразком catalog endpoint-ів (`cursor`/`limit` або
  page-based — узгодити з наявним стилем).
- Новий **customer-facing DTO** `src/Dto/Storefront/CustomerOrderDto.php` з **реальним**
  `status` (повний `OrderStatus` lifecycle: `draft, confirmed, awaiting_stock,
  ready_to_ship, partially_shipped, shipped, delivered, completed, canceled,
  partially_returned, returned`), а також `publicId`, `number`, `total {amount, currency}`,
  `createdAt`, короткий підсумок позицій (`itemsCount` / назви) і summary доставки.
- ⚠️ Це **не** той самий `OrderDto`, що віддає `POST /orders` (там `status` навмисно
  `const draft`). Не змінювати контракт `POST /orders`; ввести окремий DTO для кабінету.

### 4. Деталі замовлення + таймлайн статусів

`GET /api/storefront/v1/customers/{publicId}/orders/{orderPublicId}`

- Резолв клієнта по `publicId` + замовлення по `orderPublicId`, що **належить цьому
  клієнту** в межах store (інакше `404`).
- Повертає повні деталі: позиції (snapshot-и), summary/snapshot доставки, поточний `status`,
  суми, і **таймлайн статусів** на основі `OrderHistory` (подія `order.status_changed`,
  пишеться `OrderHistoryRecorder` / `OrderManager`). Віддавати лише дані, безпечні для
  показу клієнту (без внутрішніх нотаток адмінів — відфільтрувати історію за типом подій).
- Логіку винести в сервіс `src/Service/Storefront/...` за наявним патерном (тонкий контролер
  → сервіс → repository).

### 5. Rate limiting на edge

- Додати zone-обмеження для нових endpoint-ів у `docker/nginx/default.conf`, дзеркально до
  зони `storefront_api` (`10r/s burst=20`, ключ — `Authorization`/IP). `customers/resolve`
  можна віднести до загальної зони або окремої (як `storefront_customer_lookup`), на розсуд.

### 6. OpenAPI + сервісна документація + межа довіри

- Оновити `docs/storefront-api/openapi.yaml`: нові шляхи `/customers/resolve`,
  `/customers/{publicId}/orders`, `/customers/{publicId}/orders/{orderPublicId}`, нові схеми
  (`CustomerResolveResult`, `CustomerOrder`, `CustomerOrderDetail`, повний `OrderStatus`
  enum). Помилки — той самий RFC 9457 `application/problem+json`.
- Оновити `docs/services/storefront-integrations.md` і задокументувати **межу довіри**:
  ці endpoint-и віддають PII замовлень, ключовані по клієнту; integration token авторизує
  **storefront backend**, а відповідальність за перевірку, що кінцевий користувач **володіє
  телефоном** (OTP), лежить на storefront. Адмінка OTP не надсилає і не верифікує.

### 7. (Пізніше, опційно — лише примітка)

Push-sync статусів через існуючий outbox/webhook патерн: `StorefrontOutboxEvent` зараз
тільки catalog (`RESOURCE_CATEGORY`/`RESOURCE_PRODUCT`), а `StorefrontWebhookDeliveryService`
хардкодить `type: 'catalog.changed'`. Для подій замовлень знадобиться новий resource-тип +
подія `order.status_changed`, producer з order-workflow, і розширення payload/`type`. **Для
MVP кабінету не потрібно** (sync — pull). Зафіксовано як майбутнє покращення.

---

## Acceptance / звірка контракту

- Новий `Customer.publicId` згенеровано для всіх існуючих рядків; стабільний між запитами.
- `POST /customers/resolve` повертає `publicId` для існуючого клієнта і `{found:false}` для
  невідомого телефону; нічого не створює; `no-store`; телефон не в логах.
- `GET /customers/{publicId}/orders` повертає замовлення клієнта з **реальними** статусами,
  store-scoped; чужі замовлення недоступні.
- `GET /customers/{publicId}/orders/{orderPublicId}` повертає деталі + таймлайн; повертає
  `404` для замовлення іншого клієнта/store.
- `POST /orders` і `POST /customers/lookup` лишаються незмінними за контрактом.
- OpenAPI і сервісні доки оновлені та відповідають фактичним відповідям.

## Узгодження зі storefront

Storefront очікує саме ці форми відповідей (типи в
`modular_furniture/shared/types/storefront.ts`). За будь-якої розбіжності між цим описом і
фактичним контрактом адмінки — зупинити реалізацію відповідного шматка та узгодити
розбіжність зі storefront-проєктом (правило з обох `AGENTS.md`).

---

## Follow-up (2026-06-22) — `carrierCode` у delivery snapshot (рекомендовано, не блокує)

**Контекст:** storefront підставляє на checkout «останнє місце доставки» з історії
замовлень. Щоб відновити вибір доставки, потрібен **код перевізника** (`carrierCode`), а
поточний `CustomerOrderDelivery` віддає лише **назву** (`carrier`). Зараз storefront
визначає код через зіставлення назви з `GET /delivery/carriers` (name → code), що працює,
бо назви спільні, але крихке щодо локалізації/перейменувань.

**Прохання:** додати поле `carrierCode: string | null` до `CustomerOrderDeliveryDto`
(і в OpenAPI-схему `CustomerOrderDelivery`) — це той самий код перевізника, який storefront
надсилав при створенні замовлення (наприклад `nova_poshta`). Якщо код є в order delivery
snapshot — повертайте його; storefront віддасть йому перевагу над name-matching.

- Файли: `src/Dto/Storefront/CustomerOrderDeliveryDto.php`,
  `src/Service/Storefront/Order/StorefrontCustomerOrderAssembler.php`,
  `docs/storefront-api/openapi.yaml`.
- Зворотна сумісність: поле опційне; storefront вже приймає його як `carrierCode?` і має
  fallback, тож реліз можна робити незалежно.
