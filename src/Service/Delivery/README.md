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

## Дворівнева конфігурація

- **`DeliveryCarrier`** — глобальний каталог ТК. `code` (напр. `nova_poshta`)
  звʼязує запис із зареєстрованим провайдером-адаптером.
- **`StoreDeliveryCarrier`** — увімкнення ТК для магазину + його налаштування.
  Чутливі поля (API-ключі, реф’и) шифруються у `credentials`; нечутливі — у `settings`.

## Класи

- `Provider/DeliveryProviderInterface` — адаптер ТК (`#[AutoconfigureTag('app.delivery_provider')]`).
  Методи: `getCode`, `getSettingFields`, `createDeclaration`, `trackStatus`, `cancelDeclaration`.
- `Provider/DeliveryProviderRegistry` — резолвить адаптер за кодом ТК
  (`#[AutowireIterator('app.delivery_provider')]`, дзеркало `WorkflowRegistry`).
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
- `StoreDeliveryCarrierManager` — лайфсайкл per-store конфігурації: шифрування при
  збереженні, розшифрування для викликів, збереження секретів при порожньому сабміті.
- `DeliveryShipmentRequestFactory` — будує `DeliveryShipmentRequest` із документа
  відвантаження + замовлення + налаштувань ТК.
- `ShippingDeclarationService` — генерація (single/bulk), скасування.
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
- Per-store конфіг: `/admin/store/{store_id}/delivery/carrier` (право `delivery.carrier.*`).
- Delivery admin UX об’єднано в `Склад` → `Доставка`: список служб показує readiness
  API та проблеми, а форма фізичної точки одним submit зберігає базові дані й
  `DispatchLocationCarrier` для всіх підключених служб. Контакти відправника
  залишаються перевикористовуваними, але створюються/редагуються inline у формі точки.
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
   з унікальним `getCode()` і описом полів у `getSettingFields()`.
2. Додати запис у каталог `DeliveryCarrier` (фікстура/міграція) з тим самим `code`.
3. Реалізувати маппінг запиту/відповіді та нормалізацію статусів у
   `ShippingDeclarationStatus`. Жодних змін в оркестрації не потрібно.

## Повʼязані файли

- Сутності: `src/Entity/Delivery/*`, enum `src/Enum/ShippingDeclarationStatus.php`.
- Контролери: `src/Controller/Admin/Delivery/*`.
- UML: `src/Uml/database/12_Delivery.puml`, `src/Uml/services/13_Delivery_Carriers.puml`.
- Документація: `docs/services/delivery-carriers.md`, `docs/admin-user-guide.md`.
