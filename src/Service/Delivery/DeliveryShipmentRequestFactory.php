<?php

namespace App\Service\Delivery;

use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Entity\InventoryDocument;
use App\Service\Delivery\Dto\DeliveryShipmentRequest;
use App\Service\Delivery\Dto\ShipmentParcel;
use App\Service\Delivery\Dto\ShipmentParty;
use App\Service\Delivery\Measurement\ProductMeasurementCalculator;

/**
 * Builds a carrier-neutral {@see DeliveryShipmentRequest} from a SALE_SHIPMENT
 * inventory document, its order and the per-store carrier settings.
 *
 * Sender data comes from the store carrier settings (falling back to the store
 * profile); recipient data comes from the order (structured city/warehouse refs
 * chosen on the order, with snapshots); parcels come from the shipment lines.
 * Provider-specific settings are passed through unchanged via sender attributes
 * and request options so the factory stays carrier-agnostic.
 */
class DeliveryShipmentRequestFactory
{
	public function __construct(private readonly ProductMeasurementCalculator $productMeasurement)
	{
	}

	public function build(InventoryDocument $shipment, StoreDeliveryCarrier $storeCarrier): DeliveryShipmentRequest
	{
		$settings = $storeCarrier->getSettings() ?? [];
		$store = $shipment->getStore();
		$order = $shipment->getOrder();

		$sender = new ShipmentParty(
			name: $this->stringOrNull($settings['senderName'] ?? null) ?? $store?->getName(),
			phone: $this->stringOrNull($settings['senderPhone'] ?? null) ?? $store?->getPhone(),
			email: $this->stringOrNull($settings['senderEmail'] ?? null) ?? $store?->getEmail(),
			city: $this->stringOrNull($settings['senderCity'] ?? null),
			address: $this->stringOrNull($settings['senderAddress'] ?? null),
			attributes: $settings,
		);

		// Structured carrier references chosen on the order flow straight to the provider.
		$recipientAttributes = array_filter([
			'cityRef' => $order?->getDeliveryCityRef(),
			'warehouseRef' => $order?->getDeliveryWarehouseRef(),
		], static fn (?string $value): bool => $value !== null && $value !== '');

		$recipient = new ShipmentParty(
			name: $order?->getCustomerNameSnapshot(),
			phone: $order?->getCustomerPhoneSnapshot(),
			email: $order?->getCustomerEmailSnapshot(),
			city: $order?->getDeliveryCityName(),
			address: $order?->getDeliveryAddress(),
			attributes: $recipientAttributes,
		);

		$parcels = [];
		foreach ($shipment->getLines() as $line) {
			$product = $line->getProduct();
			$quantity = $line->getQuantity() ?? '0';
			$unitWeight = $product !== null ? $this->productMeasurement->weightKg($product) : null;

			$parcels[] = new ShipmentParcel(
				description: $product?->getName() ?? 'Item',
				quantity: $quantity,
				weight: $unitWeight !== null ? number_format((float) $unitWeight * (float) $quantity, 3, '.', '') : null,
				declaredValue: $line->getTotalPrice(),
			);
		}

		return new DeliveryShipmentRequest(
			sender: $sender,
			recipient: $recipient,
			parcels: $parcels,
			declaredValue: $shipment->getTotalAmount(),
			currencyCode: $shipment->getCurrency()?->getCode() ?? $order?->getCurrency()?->getCode(),
			reference: $shipment->getNumber(),
			options: $settings,
		);
	}

	private function stringOrNull(mixed $value): ?string
	{
		if (!is_string($value)) {
			return null;
		}

		$value = trim($value);

		return $value === '' ? null : $value;
	}
}
