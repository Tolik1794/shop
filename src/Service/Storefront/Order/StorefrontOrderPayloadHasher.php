<?php

namespace App\Service\Storefront\Order;

final class StorefrontOrderPayloadHasher
{
	/**
	 * @param array<string, mixed> $payload
	 */
	public function hash(array $payload): string
	{
		$items = array_map(static fn (array $item): array => [
			'productPublicId' => trim((string) $item['productPublicId']),
			'quantity' => number_format((float) $item['quantity'], 4, '.', ''),
		], $payload['items']);
		usort($items, static fn (array $left, array $right): int => strcmp($left['productPublicId'], $right['productPublicId']));

		$customer = $payload['customer'];
		$delivery = $payload['delivery'] ?? null;
		$canonical = [
			'clientOrderId' => trim((string) $payload['clientOrderId']),
			'pricingFingerprint' => strtolower(trim((string) $payload['pricingFingerprint'])),
			'customer' => [
				'firstName' => trim((string) $customer['firstName']),
				'lastName' => trim((string) $customer['lastName']),
				'phone' => trim((string) $customer['phone']),
				'email' => isset($customer['email']) && $customer['email'] !== null
					? strtolower(trim((string) $customer['email']))
					: null,
			],
			'items' => $items,
			'delivery' => is_array($delivery) ? $this->canonicalDelivery($delivery) : null,
			'payment' => [
				'method' => trim((string) ($payload['payment']['method'] ?? '')),
			],
			'customerComment' => $this->trimOrNull($payload['customerComment'] ?? null),
		];

		return hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
	}

	/**
	 * @param array<string, mixed> $delivery
	 *
	 * @return array<string, mixed>
	 */
	private function canonicalDelivery(array $delivery): array
	{
		$result = [];
		foreach (['carrierCode', 'type', 'cityRef', 'warehouseRef', 'address'] as $field) {
			if (array_key_exists($field, $delivery)) {
				$result[$field] = $this->trimOrNull($delivery[$field]);
			}
		}

		return $result;
	}

	private function trimOrNull(mixed $value): ?string
	{
		$value = trim((string) $value);

		return $value === '' ? null : $value;
	}
}
