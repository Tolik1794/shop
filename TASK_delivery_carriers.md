# Модуль служб доставки (ТК) — журнал виконання

Універсальна архітектура інтеграції з транспортними компаніями (ТК): генерація
декларацій/накладних (ТТН), відстеження статусів, взаємодія через API різних
перевізників. Перша реальна інтеграція — **Нова Пошта** (остання фаза). Спочатку —
універсальна архітектура (адаптер/провайдер), у яку підключається будь-яка ТК.

## Рішення (узгоджені)

- **Конфігурація ТК — два рівні:** глобальний каталог `DeliveryCarrier` (код+адаптер) +
  per-store увімкнення та налаштування/креденшіали через `StoreDeliveryCarrier`.
- **Генерація декларацій** — на сторінці складських документів
  (`InventoryDocument` типу `SALE_SHIPMENT`): поодинока на show + масова на index.
- **Момент генерації:** дозволено для документа відвантаження у стані `DRAFT` і `POSTED`.
- **Креденшіали** шифруються у БД через PHP `sodium`, ключ похідний від `APP_SECRET`.
- **Зовнішній HTTP — поза БД-транзакцією** (двофазний патерн: reserve → call → finalize).

## Чеклист підзадач

- [x] **Фаза 0.** Журнал виконання (`TASK_delivery_carriers.md`).
- [x] **Фаза 1.** Домен і персистентність: сутності `DeliveryCarrier`,
      `StoreDeliveryCarrier`, `ShippingDeclaration`; enum `ShippingDeclarationStatus`;
      репозиторії; міграція `Version20260613183042` (+ seed Nova Poshta);
      `src/Uml/database/12_Delivery.puml` + SVG.
- [x] **Фаза 2.** Шифрування креденшіалів: `CredentialCipher` (sodium/APP_SECRET) + тести.
- [x] **Фаза 3.** Абстракція провайдера: `DeliveryProviderInterface`,
      `DeliveryProviderRegistry`, DTO, схема полів, `FakeDeliveryProvider` (tests/).
- [x] **Фаза 4.** Оркестрація: `DeliveryShipmentRequestFactory`,
      `ShippingDeclarationService` (single+bulk, двофазний патерн, idempotency),
      `ShippingStatusUpdater`, `StoreDeliveryCarrierManager`; 16 тестів зелені.
- [x] **Фаза 5.** RBAC: права `delivery.*` у каталозі + групи; міграція
      `Version20260613184000`; пункт меню `delivery_carriers`.
- [x] **Фаза 6.** Per-store конфіг UI: `StoreDeliveryCarrierController`, динамічна
      `StoreDeliveryCarrierType`, шаблони, переклади, StoreVoter-scope; тести зелені.
- [x] **Фаза 7.** UI генерації на складських документах: single (картка) + bulk
      (чекбокси + тулбар у списку), блок декларації, `ShippingDeclarationController`,
      Stimulus `bulk-declaration`, encore, переклади; тести зелені.
- [x] **Фаза 8.** Трекінг статусів: команда `app:delivery:refresh-statuses` + ручне
      оновлення; тести зелені. (авто-`markDelivered` лишено опційним, не реалізовано.)
- [x] **Фаза 9.** Документація: `src/Service/Delivery/README.md`,
      `docs/services/delivery-carriers.md`, `docs/admin-user-guide.md`,
      `src/Uml/services/13_Delivery_Carriers.puml` + SVG.
- [x] **Фаза 10.** Нова Пошта: `NovaPoshtaApiClient` + `NovaPoshtaProvider`
      (InternetDocument save/track/delete, маппінг статусів); unit-тести з mock HTTP.

## Фаза 11 — структурована адреса доставки в замовленні

- [x] Фізичні параметри товару: `Product.weight/lengthCm/widthCm/heightCm` + форма/шаблон.
- [x] Структуровані поля замовлення: `Order.deliveryCarrier` (FK) + `deliveryType`
      (enum `DeliveryAddressType`) + city/warehouse `ref`+`name`; `deliveryAddress`
      лишено як читабельний снапшот/ручний fallback.
- [x] Сервіси прорахунку: `ProductMeasurementCalculator`, `OrderMeasurementCalculator`.
- [x] Універсальний пошук адрес: `DeliveryAddressProviderInterface` + DTO
      (`CityOption`/`WarehouseOption`/`WarehouseQuery`); реалізація в `NovaPoshtaProvider`
      (`getCities`/`getWarehouses`, прапор `fits`, фільтр відділення/поштомат).
- [x] AJAX: `Api/Admin/Delivery/DeliveryAddressController` (cities/warehouses, Select2).
- [x] UI: блок `Доставка` в `_header_settings`, Stimulus `delivery-address`,
      `data-weight`/`data-volume` у рядках позицій + у product-search.
- [x] Звʼязок із декларацією: `DeliveryShipmentRequestFactory` бере refs замовлення й
      вагу товару; картка генерації підставляє ТК замовлення.
- [x] Міграція `Version20260614062937`; UML `02_Catalog`/`05_Sales_Orders`/`12_Delivery` + SVG.
- [x] Тести: measurement, NP address-API, DeliveryAddressController, factory; зелені.
- Рішення: непридатні відділення показуються з позначкою й недоступні для вибору;
  фізичні параметри — окремі типізовані поля товару (не вільнотекстовий `ProductParameter`).

## Відкриті пункти (потребують реальних даних/дозволу)

- **Міграції на dev/prod БД** ще не застосовано (застосовано лише до `shop_test`).
  Застосувати після підтвердження: `php bin/console doctrine:migrations:migrate`
  (`Version20260613183042`, `Version20260613184000`, `Version20260614062937`).
- **Живе тестування Нової Пошти** потребує реального API-ключа. Структуровані реф’и
  одержувача тепер захоплюються в замовленні (місто/відділення/поштомат); лишається
  живий прогін зі справжнім ключем.

## Журнал

- 2026-06-13 — старт. Створено план і журнал; зафіксовано рішення.
- 2026-06-13 — реалізовано фази 0–10. 501 тест PHPUnit зелений, lint:container,
  lint:twig (170 шаблонів), debug:translation uk (0 пропусків), encore dev — ОК.
  Двофазний патерн (reserve→call→finalize) валідовано тестами (idempotency, bulk
  isolation, cancel, status refresh, NP mock). Зафіксовано в allow-list
  `WorkflowStatusDriftTest` (легітимні писачі статусу декларації).
- 2026-06-14 — фаза 11: структурований вибір адреси ТК у замовленні (ТК → місто →
  відділення/поштомат із фільтром за вагою/обʼємом), фізичні параметри товару,
  AJAX-пікер. Міграцію застосовано до `shop_test`; решта перевірок — нижче.
