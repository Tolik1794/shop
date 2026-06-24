# Storefront API — вартість доставки та комісія накладеного платежу (task для admin)

> Задача для AI-агента / розробника **admin-проєкту** (`shop`). Згенеровано з боку
> storefront-проєкту (`modular_furniture`). Адмінка — system of record і джерело істини
> контракту. Технічні ідентифікатори подано в оригіналі.

## Контекст

Storefront на сторінці `/checkout` показує **вартість доставки** і **комісію за накладений
платіж (COD)**. Дані має рахувати admin і віддавати в `POST /api/storefront/v1/checkout/preview`.

Поточний стан коду адмінки (підтверджено читанням):

- `CheckoutPreviewController` уже **приймає** `delivery`-вибір і вже **прикріплює**
  `DeliveryCostDto` до відповіді (`{ available, totalCost, currency, packages[], warnings[] }`),
  АЛЕ:
  1. `DeferredStorefrontDeliveryOriginResolver` (`#[AsAlias(StorefrontDeliveryOriginResolverInterface::class)]`)
     — **no-op** (`resolvePackages()` повертає `[]`), тож `estimate()` завжди дає
     `available:false`. Реальної вартості storefront не отримує.
  2. поле `delivery` **не описане в OpenAPI** (`CheckoutPreview` його не декларує);
  3. `total` НЕ включає доставку, і fingerprint її не враховує;
  4. **комісії COD немає взагалі** — лише булеве `codEnabled`; `getDocumentPrice`
     викликається без redelivery-параметрів, комісія не парситься і ніде не зберігається.

Storefront уже готовий споживати фінальний контракт (типи в
`modular_furniture/shared/types/storefront.ts`: `CheckoutDeliveryCost` з полями
`available, totalCost, currency, codFee, packages[], warnings[]`). До релізу адмінки
storefront показує graceful-примітку «за тарифами перевізника» і не показує COD-комісію.

## Обсяг змін

### 1. Увімкнути реальний розрахунок доставки для storefront

- Реалізувати `StorefrontDeliveryOriginResolverInterface`
  (`src/Service/Storefront/Delivery/StorefrontDeliveryOriginResolverInterface.php`) реальним
  класом замість no-op `DeferredStorefrontDeliveryOriginResolver.php` — політика
  відправного складу (одна налаштована sending-warehouse на store або групування за
  наявністю). Має перетворювати `list<{publicId, quantity}>` у `DeliveryCostPackage[]`.
- Після цього `POST /checkout/preview` з `delivery` повертатиме `available:true`,
  `totalCost`, `packages[]`. Решта пайплайну (`StorefrontDeliveryCostEstimator` →
  `DeliveryCostCalculator`) змін не потребує.

### 2. Комісія накладеного платежу (`codFee`)

- Додати `codFee: string|null` (десятковий рядок, та сама `currency`) у
  `src/Dto/Storefront/DeliveryCostDto.php`, прокинувши значення з
  `src/Service/Delivery/Cost/PackageQuote.php` / `DeliveryCostQuote.php`.
- Джерело значення (на вибір, узгодити з бізнес-правилами Nova Poshta):
  - або розрахунок із `getDocumentPrice` із redelivery/`BackwardDeliveryData`-параметрами у
    `src/Service/Delivery/Provider/NovaPoshta/NovaPoshtaProvider.php::getPrice()`;
  - або формула «% + фікс» із carrier settings.
- COD для storefront завжди увімкнено (`StorefrontDeliveryCostEstimator` вже передає
  `codEnabled: true`), тож `codFee` рахується для всіх storefront-preview із доставкою.
- `codFee` — це комісія за послугу (сплачується перевізнику), НЕ сума товарів і **не**
  входить у `total` замовлення (storefront показує її як інформаційний рядок).

### 3. Опис контракту в OpenAPI

- У `docs/storefront-api/openapi.yaml` додати до схеми `CheckoutPreview` властивість
  `delivery` (nullable) із новою схемою `DeliveryCost`:
  `{ available: boolean, totalCost: string|null, currency: string|null, codFee: string|null,
  packages: [{ warehouse: string, cost: string|null, error: string|null }], warnings: [string] }`.
- Узгодити назви полів 1:1 зі storefront-типом `CheckoutDeliveryCost`.

### 4. Фолдинг доставки в total і fingerprint (консистентність замовлення)

- Включити вартість доставки в `CheckoutPreviewDto.total` і в pricing fingerprint
  (`src/Service/Storefront/Checkout/CheckoutPricingCalculator.php`,
  `CheckoutFingerprint.php`), щоб сума замовлення лишалась authoritative та ідемпотентною
  при `POST /orders`. **Правило:** якщо `total` включає доставку — fingerprint теж має її
  враховувати (інакше розійдуться preview і order-create).
- `codFee` у `total` НЕ включати (це послуга перевізника, оплачується при отриманні).

## Acceptance / звірка контракту

- `POST /checkout/preview` із `delivery` повертає `delivery.available:true`, числовий
  `totalCost`, `currency` і (для COD) `codFee`.
- `total` включає вартість доставки; повторний `POST /orders` з тим самим fingerprint —
  ідемпотентний (delivery враховано в fingerprint).
- OpenAPI описує `delivery`/`DeliveryCost`, відповіді збігаються з документом.
- Поведінка без доставки у запиті — без змін.

## Узгодження зі storefront

Storefront очікує саме форму `CheckoutDeliveryCost` (поля вище). За будь-якої розбіжності —
зупинити реалізацію відповідного шматка та узгодити зі storefront-проєктом (правило з обох
`AGENTS.md`).
