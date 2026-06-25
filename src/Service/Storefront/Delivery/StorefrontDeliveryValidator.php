<?php

namespace App\Service\Storefront\Delivery;

use App\Entity\Delivery\CarrierReferenceWarehouse;
use App\Entity\Store;
use App\Enum\DeliveryAddressType;
use App\Repository\Delivery\CarrierReferenceCityRepository;
use App\Repository\Delivery\CarrierReferenceWarehouseRepository;

final readonly class StorefrontDeliveryValidator
{
	public function __construct(
		private StorefrontDeliveryResolver $resolver,
		private CarrierReferenceCityRepository $cities,
		private CarrierReferenceWarehouseRepository $warehouses,
	) {
	}

	/**
	 * @param array<string, mixed>|null $delivery
	 */
	public function validate(
		Store $store,
		mixed $delivery,
		?string $weightKg = null,
		?string $volumeLiters = null,
		bool $weightComplete = true,
		bool $volumeComplete = true,
	): StorefrontDeliveryValidationResult
	{
		if ($delivery === null) {
			return new StorefrontDeliveryValidationResult(null);
		}
		if (!is_array($delivery)) {
			return $this->invalid('delivery', 'Delivery must be an object or null.');
		}

		$type = DeliveryAddressType::tryFrom((string) ($delivery['type'] ?? ''));
		if (!$type instanceof DeliveryAddressType) {
			return $this->invalid('delivery.type', 'Delivery type is invalid.');
		}

		$carrierCode = $this->trimOrNull($delivery['carrierCode'] ?? null);
		$carrier = $carrierCode !== null ? $this->resolver->resolveEnabledCarrier($store, $carrierCode) : null;

		if ($type !== DeliveryAddressType::MANUAL && $carrier === null) {
			return $this->invalid('delivery.carrierCode', 'Delivery carrier is unavailable for this store.');
		}
		if ($carrierCode !== null && $carrier === null) {
			return $this->invalid('delivery.carrierCode', 'Delivery carrier is unavailable for this store.');
		}
		if ($carrier !== null && !in_array($type->value, $this->resolver->supportedTypes($carrier), true)) {
			return $this->invalid('delivery.type', 'Delivery type is not supported by this carrier.');
		}

		if ($type === DeliveryAddressType::MANUAL || $type === DeliveryAddressType::COURIER) {
			$address = $this->trimOrNull($delivery['address'] ?? null);
			if ($address === null) {
				return $this->invalid('delivery.address', 'Delivery address is required.');
			}

			return new StorefrontDeliveryValidationResult(new StorefrontDeliverySelection(
				$type,
				$carrier,
				cityRef: $this->trimOrNull($delivery['cityRef'] ?? null),
				address: $address,
			));
		}

		$cityRef = $this->trimOrNull($delivery['cityRef'] ?? null);
		$warehouseRef = $this->trimOrNull($delivery['warehouseRef'] ?? null);
		if ($cityRef === null || $warehouseRef === null) {
			return $this->invalid('delivery', 'City and warehouse references are required.');
		}

		$city = $this->cities->findOneForCarrierAndRef($carrier, $cityRef);
		$warehouse = $this->warehouses->findOneForCarrierAndRef($carrier, $warehouseRef);
		if ($city === null || $warehouse === null || $warehouse->getCityRef() !== $cityRef) {
			return $this->invalid('delivery', 'Delivery city or warehouse is unavailable.');
		}

		$expectedType = $type === DeliveryAddressType::POSTOMAT
			? CarrierReferenceWarehouse::TYPE_POSTOMAT
			: CarrierReferenceWarehouse::TYPE_BRANCH;
		if ($warehouse->getType() !== $expectedType) {
			return $this->invalid('delivery.warehouseRef', 'Delivery point type does not match the selection.');
		}

		if (!$this->dimensionFits($weightKg, $warehouse->getMaxWeightKg(), $weightComplete)
			|| !$this->dimensionFits($volumeLiters, $warehouse->getMaxVolumeLiters(), $volumeComplete)
		) {
			return $this->invalid('delivery.warehouseRef', 'Delivery point cannot accept this shipment.');
		}

		return new StorefrontDeliveryValidationResult(new StorefrontDeliverySelection(
			$type,
			$carrier,
			$cityRef,
			(string) $city->getName(),
			$warehouseRef,
			(string) $warehouse->getName(),
		));
	}

	private function invalid(string $path, string $message): StorefrontDeliveryValidationResult
	{
		return new StorefrontDeliveryValidationResult(null, [[
			'path' => $path,
			'message' => $message,
			'code' => 'delivery_invalid',
		]]);
	}

	private function trimOrNull(mixed $value): ?string
	{
		$value = trim((string) $value);

		return $value === '' ? null : $value;
	}

	/**
	 * Whether the order fits the point on a single dimension (weight or volume).
	 * A null limit means the point imposes no restriction. When the order measurement
	 * is incomplete we cannot guarantee the fit, so any limited point is rejected.
	 */
	private function dimensionFits(?string $value, ?string $limit, bool $complete): bool
	{
		if ($limit === null) {
			return true;
		}

		if (!$complete) {
			return false;
		}

		if ($value === null) {
			return true;
		}

		return (float) $value <= (float) $limit + 0.0001;
	}
}
