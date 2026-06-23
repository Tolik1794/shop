<?php

namespace App\Service\Delivery;

use App\Entity\InventoryDocument;
use App\Entity\Order;
use App\Entity\Store;
use App\Service\Delivery\Dto\DeliveryShipmentRequest;
use App\Service\Delivery\Dto\ShipmentParcel;
use App\Service\Delivery\Dto\ShipmentParty;
use App\Service\Delivery\Measurement\ProductMeasurementCalculator;

/**
 * Builds a carrier-neutral {@see DeliveryShipmentRequest} from a SALE_SHIPMENT
 * inventory document, its order and the resolved sender settings.
 *
 * Sender data comes from the resolved sending point/contact (merged into $settings);
 * recipient data comes from the order (structured city/warehouse refs
 * chosen on the order, with snapshots); parcels come from the shipment lines.
 * Provider-specific settings are passed through unchanged via sender attributes
 * and request options so the factory stays carrier-agnostic.
 */
class DeliveryShipmentRequestFactory
{
	public function __construct(private readonly ProductMeasurementCalculator $productMeasurement)
	{
	}

	/**
	 * @param array<string, mixed> $settings merged carrier-neutral sender/shipment options
	 */
	public function build(InventoryDocument $shipment, array $settings): DeliveryShipmentRequest
	{
		$store = $shipment->getStore();
		$order = $shipment->getOrder();

		// Per-order delivery choices override the carrier shipment defaults.
		if ($order?->getDeliveryPayerType() !== null) {
			$settings['payerType'] = $order->getDeliveryPayerType()->value;
		}
		// COD is collected per waybill, so it equals this shipment document's value (not the
		// whole order) — partial and per-warehouse shipments each carry their own correct amount.
		if ($order?->isCodEnabled()) {
			$settings['codAmount'] = $shipment->getTotalAmount();
		}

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

		return $this->buildRequest(
			store: $store,
			recipient: $this->recipientFromOrder($order),
			settings: $settings,
			parcels: $parcels,
			declaredValue: $shipment->getTotalAmount(),
			currencyCode: $shipment->getCurrency()?->getCode() ?? $order?->getCurrency()?->getCode(),
			reference: $shipment->getNumber(),
		);
	}

	/**
	 * Builds the recipient party from an order's structured delivery refs and snapshots.
	 */
	private function recipientFromOrder(?Order $order): ShipmentParty
	{
		// Structured carrier references chosen on the order flow straight to the provider.
		$recipientAttributes = array_filter([
			'cityRef' => $order?->getDeliveryCityRef(),
			'warehouseRef' => $order?->getDeliveryWarehouseRef(),
		], static fn (?string $value): bool => $value !== null && $value !== '');

		return new ShipmentParty(
			name: $order?->getCustomerNameSnapshot(),
			phone: $order?->getCustomerPhoneSnapshot(),
			email: $order?->getCustomerEmailSnapshot(),
			city: $order?->getDeliveryCityName(),
			address: $order?->getDeliveryAddress(),
			attributes: $recipientAttributes,
		);
	}

	/**
	 * Assembles a carrier-neutral {@see DeliveryShipmentRequest} from already-resolved parts.
	 *
	 * Shared by the inventory-document path ({@see build()}) and by per-warehouse delivery
	 * cost estimation, where parcels, declared value and COD are computed per package by the
	 * caller. Sender comes from the merged $settings (sending point/contact).
	 *
	 * @param ShipmentParcel[]     $parcels
	 * @param array<string, mixed> $settings merged carrier-neutral sender/shipment options
	 */
	public function buildRequest(
		?Store $store,
		ShipmentParty $recipient,
		array $settings,
		array $parcels,
		?string $declaredValue = null,
		?string $currencyCode = null,
		?string $reference = null,
	): DeliveryShipmentRequest
	{
		$sender = new ShipmentParty(
			name: $this->stringOrNull($settings['senderName'] ?? null) ?? $store?->getName(),
			phone: $this->stringOrNull($settings['senderPhone'] ?? null) ?? $store?->getPhone(),
			email: $this->stringOrNull($settings['senderEmail'] ?? null) ?? $store?->getEmail(),
			city: $this->stringOrNull($settings['senderCity'] ?? null),
			address: $this->stringOrNull($settings['senderAddress'] ?? null),
			attributes: $settings,
		);

		return new DeliveryShipmentRequest(
			sender: $sender,
			recipient: $recipient,
			parcels: $parcels,
			declaredValue: $declaredValue,
			currencyCode: $currencyCode,
			reference: $reference,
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
