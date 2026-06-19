# Модуль доставки (служби доставки / ТК)

Універсальна інтеграція з транспортними компаніями (ТК): генерація декларацій
(накладних / ТТН), відстеження статусів і скасування через API різних перевізників.
Архітектура побудована так, щоб підключення нової ТК зводилося до одного адаптера-
провайдера; перша реальна інтеграція — **Нова Пошта**.

## Навіщо цей шар

- Тримати специфіку кожної ТК ізольованою за спільним інтерфейсом провайдера.
- Не дублювати оркестрацію (блокування, ідемпотентність, транзакції) у кожному адаптері.
- Зберігати креденшіали безпечно (шифрування) і викликати зовнішнє API **поза**
  БД-транзакцією.

## Універсальна модель налаштувань

Єдине джерело даних + тонкий шар мапінгу під кожну ТК. Бізнес-сутності (юр.особа,
склад, користувач) лишаються на місці; інтеграція лише додає до них зовнішні
ідентифікатори (Ref/токени).

- **`DeliveryCarrier`** — глобальний каталог ТК. `code` (напр. `nova_poshta`)
  звʼязує запис із зареєстрованим провайдером-адаптером.
- **`CarrierAccount`** — обліковка = пара (`carrier` + `legalEntity`). Єдине джерело
  credentials (шифр.) і `externalSenderRef`; `isDefault`/`enabled`.
- **`CarrierStoreLink`** — мульти-стор: робить обліковку доступною магазину.
- **`CarrierContact`** — контактна особа відправника з власним `externalRef` (її телефон
  друкується на ТТН); `sourceManager` — лише підказка для передзаповнення, не identity.
- **`CarrierSendingPoint`** — точка = наявний `Warehouse` + carrier-refs
  (`externalCityRef`/`externalAddressRef`) + дефолтний контакт. Для відправки з відділення
  refs обираються з кешу довідників ТК; для курʼєрського забору `externalAddressRef` — це
  Ref зареєстрованої адреси з кабінету перевізника. Фізична адреса (`Warehouse.city/address`)
  і доступ оператора (`Warehouse.responsibles`) — на складі, не дублюються.
- **`CarrierShipmentDefaults`** — дефолти у scope `account` → `sendingPoint` → `storeLink`
  (мульти-стор override); резолвер мерджить у цьому порядку.
- **`CarrierServiceMapping`** — внутрішній спосіб доставки (`DeliveryAddressType`) ↔ код
  послуги ТК + опційна націнка.
- **`CarrierReferenceCity`/`Warehouse`/`Sync`** — кеш довідників ТК (фоновий синк), щоб
  пошук адрес у замовленні читав кеш, а не живе API.

> Попередня store-центрична модель (`StoreDeliveryCarrier`, `DispatchLocation*`,
> `StoreContactProfile`) повністю видалена; дані перенесені у нову модель і на склад
> (`responsibles`/`city`/`address`), таблиці прибрано міграцією.

## Класи

- `Provider/DeliveryProviderInterface` — адаптер ТК (`#[AutoconfigureTag('app.delivery_provider')]`).
  Методи ядра: `getCode`, `getSettingFields`, `testConnection`, `createDeclaration`,
  `trackStatus`, `cancelDeclaration`.
- **Опційні capability-інтерфейси** (ядро про них не знає; провайдер реалізує лише ті, що
  підтримує): `DeliveryAddressProviderInterface` (`syncReferenceData`, `searchCities`,
  `listWarehouses`), `DeliveryPricingProviderInterface` (`getPrice`, `getDeliveryDate`),
  `DeliveryScanSheetProviderInterface` (`createScanSheet` — реєстр).
- `Provider/DeliveryProviderRegistry` — резолвить адаптер за кодом ТК
  (`#[AutowireIterator('app.delivery_provider')]`, дзеркало `WorkflowRegistry`).
- `Provider/Ukrposhta/UkrposhtaProvider` — **скелет** (доказ універсальності): реалізує
  лише ядро, без опційних capability; його поля credentials не течуть у ядро.
- `CarrierAccountManager` — резолв обліковки магазину, розшифрування credentials,
  персист обліковки (+автолінк магазину), маскування ключів за правом
  `delivery.carrier.credentials`.
- `SendingPointResolver` — по складах shipment знаходить єдину `CarrierSendingPoint`,
  мерджить дефолти й sender-контакт у carrier-neutral `settings` (заміна старого
  `DispatchContextResolver`).
- `CarrierReferenceSyncService` — синк довідників у кеш + bookkeeping; команда
  `app:delivery:sync-references`.
- `CarrierAddressLookup` — пошук міст/відділень із кешу для пікера адреси.
- Storefront delivery endpoints також використовують `CarrierAddressLookup`; storefront
  request ніколи не запускає live API lookup або reference sync.
- `Dto/ConnectionResult`, `PriceResult`, `ScanSheetResult`, `ReferenceSyncResult`,
  `ReferenceWarehouseRow` — результати нових capability.
- `Provider/CarrierSettingField` — опис поля конфігурації; драйвить динамічну форму
  per-store і поділ на `credentials`/`settings`.
- `Dto/DeliveryShipmentRequest`, `ShipmentParty`, `ShipmentParcel` — carrier-neutral
  запит (відправник/одержувач/місця + provider-specific `options`).
- `Dto/CarrierCredentials` — розшифровані креденшіали лише на час виклику API.
- `Dto/DeliveryDeclarationResult`, `DeliveryTrackingResult` — незмінні результати
  створення/трекінгу (фабрики `success`/`failure`/`of`).
- `Dto/BulkDeclarationResult` — підсумок масової генерації (created/skipped/failed).
- `CredentialCipher` — симетричне шифрування креденшіалів (libsodium secretbox, ключ
  похідний від `APP_SECRET`). Без нових залежностей.
- `DispatchAccessChecker` — доступ оператора до операцій з ТТН за `Warehouse.responsibles`
  (або право `delivery.dispatch.operate_all`).
- `DeliveryShipmentRequestFactory` — будує `DeliveryShipmentRequest` із документа
  відвантаження + замовлення + мерджнутих `settings` (від `SendingPointResolver`).
- `ShippingDeclarationService` — генерація (single/bulk), скасування, **реєстр**
  (`createScanSheet` — групує створені ТТН у реєстр і пише номер на декларації).
- `ShippingStatusUpdater` — оновлення статусу (ручне + командою опитування).
- `Provider/DeliveryAddressProviderInterface` — *опційна* здатність провайдера:
  пошук міст (`searchCities`) і відділень/поштоматів (`listWarehouses`) для пікера
  адреси. Резолвиться через `DeliveryProviderRegistry::getAddressProvider()`.
- `Dto/CityOption`, `Dto/WarehouseOption`, `Dto/WarehouseQuery` — DTO пікера адреси
  (`WarehouseOption::$fits` — чи вміщує замовлення за вагою/обʼємом).
- `Measurement/ProductMeasurementCalculator` — вага (кг) і обʼєм (л = Д·Ш·В/1000)
  з фізичних параметрів товару.
- `Measurement/OrderMeasurementCalculator` / `OrderMeasurement` — сумарна вага/обʼєм
  замовлення (з кількістю) + перелік товарів із неповними даними.

## Ключовий інваріант конкурентності (двофазний патерн)

`ShippingDeclaration` — мутабельний бізнес-документ із зовнішнім станом (versioned,
блокування рядків). Зовнішній HTTP **ніколи** не виконується всередині БД-транзакції:

1. Коротка транзакція: `lock` документа відвантаження → перевірка «немає активної
   декларації» → створення рядка декларації у стані `PENDING` (резерв слота).
2. Виклик API ТК **поза** транзакцією.
3. Коротка транзакція: `lock` декларації → запис результату (`CREATED`/`FAILED`).

Винятки конфлікту кидаються **поза** `wrapInTransaction`, бо інакше Doctrine закриває
EntityManager і це зламало б решту елементів масового запуску.

Одна активна декларація на документ відвантаження
(`PENDING/CREATED/IN_TRANSIT/DELIVERED/RETURNED`); нова можлива лише після
`CANCELED`/`FAILED`. Масова генерація ізолює елементи: збій/конфлікт одного не
зупиняє інших.

## Куди підключено в UI

- Структурована адреса в замовленні: блок `Доставка` у формі замовлення (ТК → місто →
  відділення/поштомат, фільтр за вагою/обʼємом). AJAX:
  `App\Controller\Api\Admin\Delivery\DeliveryAddressController` (cities/warehouses,
  Select2). Stimulus `assets/controllers/delivery-address_controller.js`. Вага/обʼєм
  рахуються на клієнті з `data-weight`/`data-volume` рядків позицій. Обрані refs
  (`Order.deliveryCityRef`/`deliveryWarehouseRef`) і ТК (`Order.deliveryCarrier`)
  підставляються у декларацію через `DeliveryShipmentRequestFactory`.
- Налаштування ТК — вкладки на `/admin/store/{store_id}/delivery/carrier/{carrier_id}`:
  *Підключення* (обліковки по юр.особах, ключі за правом `delivery.carrier.credentials`,
  «Перевірити з'єднання»), *Контактні особи*, *Точки відправлення*, *Параметри*
  (+ мульти-стор override), *Послуги і мапінг*, *Довідники* (статус кешу + ресинк).
  Select2-пошук для точки відправлення має окремі admin endpoints з правом
  `delivery.carrier.manage`, щоб форма налаштувань не залежала від `order.view`.
- Генерація на складських документах (`InventoryDocument` типу `SALE_SHIPMENT`,
  стан `DRAFT` або `POSTED`): поодинока — на картці документа; масова — чекбокси +
  тулбар у списку складських документів (право `delivery.declaration.create`).
- Скасування — `delivery.declaration.cancel`; ручне оновлення статусу — кнопка на
  картці; періодичне — команда `app:delivery:refresh-statuses` (cron).

## Чого цей шар НЕ робить

- Не змінює статуси замовлення/складського документа (декларація розв’язана з ними).
- Не зберігає креденшіали у відкритому вигляді й не повертає їх у форму.
- Не виконує мережевих викликів усередині транзакцій.

## Підключення нової ТК

1. Створити провайдер `Provider/<Carrier>/<Carrier>Provider implements DeliveryProviderInterface`
   з унікальним `getCode()` і описом полів credentials у `getSettingFields()`.
2. Додати запис у каталог `DeliveryCarrier` (фікстура/міграція) з тим самим `code`.
3. Реалізувати маппінг запиту/відповіді та нормалізацію статусів у
   `ShippingDeclarationStatus`. Опційно — capability-інтерфейси (адреса/ціна/реєстр).
   **Жодних змін в оркестрації, ядрі чи сторінках налаштувань не потрібно** — поля,
   специфічні для ТК, лишаються в драйвері (див. скелет `UkrposhtaProvider`).

## Повʼязані файли

- Сутності: `src/Entity/Delivery/*`, enum `src/Enum/ShippingDeclarationStatus.php`.
- Контролери: `src/Controller/Admin/Delivery/*`.
- UML: `src/Uml/database/12_Delivery.puml`, `src/Uml/services/13_Delivery_Carriers.puml`.
- Документація: `docs/services/delivery-carriers.md`, `docs/admin-user-guide.md`.
