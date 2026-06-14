<?php

namespace App\Service\Delivery;

use App\Entity\Delivery\DispatchLocationCarrier;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Enum\ActiveStatusEnum;
use App\Service\Delivery\Provider\CarrierSettingField;
use App\Service\Delivery\Provider\DeliveryProviderInterface;

final readonly class DeliveryConfigurationInspector
{
	public function __construct(private StoreDeliveryCarrierManager $storeCarrierManager)
	{
	}

	/**
	 * @param DispatchLocationCarrier[] $mappings
	 *
	 * @return array{api_status: string, configured_locations: int, problems: string[]}
	 */
	public function inspect(?StoreDeliveryCarrier $storeCarrier, ?DeliveryProviderInterface $provider, array $mappings): array
	{
		if ($provider === null) {
			return [
				'api_status' => 'unavailable',
				'configured_locations' => 0,
				'problems' => ['delivery.problem.integration_unavailable'],
			];
		}

		if ($storeCarrier === null) {
			return [
				'api_status' => 'needs_configuration',
				'configured_locations' => 0,
				'problems' => ['delivery.problem.account_not_configured'],
			];
		}

		$fields = $provider->getSettingFields();
		$accountFields = array_values(array_filter($fields, static fn (CarrierSettingField $field): bool => $field->scope === CarrierSettingField::SCOPE_ACCOUNT));
		$dispatchFields = array_values(array_filter($fields, static fn (CarrierSettingField $field): bool => $field->scope === CarrierSettingField::SCOPE_DISPATCH));
		$values = $this->storeCarrierManager->formValues($storeCarrier, $accountFields);
		$missingAccount = $this->missingRequired($accountFields, $values, (bool) ($values['__hasSecret'] ?? false));
		$configuredLocations = 0;

		foreach ($mappings as $mapping) {
			$location = $mapping->getDispatchLocation();
			if (!$mapping->isEnabled()
				|| $location?->getStatus() !== ActiveStatusEnum::ACTIVE
				|| $location->getContactProfile()?->getStatus() !== ActiveStatusEnum::ACTIVE
				|| $this->missingRequired($dispatchFields, $mapping->getSettings() ?? []) !== []
			) {
				continue;
			}

			$configuredLocations++;
		}

		$problems = [];
		if ($missingAccount !== []) {
			$problems[] = 'delivery.problem.account_fields_missing';
		}
		if ($configuredLocations === 0) {
			$problems[] = 'delivery.problem.no_configured_locations';
		} elseif ($configuredLocations < count($mappings)) {
			$problems[] = 'delivery.problem.some_locations_incomplete';
		}

		return [
			'api_status' => $missingAccount === [] ? 'ready' : 'needs_configuration',
			'configured_locations' => $configuredLocations,
			'problems' => $problems,
		];
	}

	/**
	 * @param CarrierSettingField[]  $fields
	 * @param array<string, mixed>   $values
	 *
	 * @return string[]
	 */
	private function missingRequired(array $fields, array $values, bool $hasSecret = false): array
	{
		$missing = [];
		foreach ($fields as $field) {
			if (!$field->required) {
				continue;
			}

			$value = $values[$field->key] ?? null;
			if ($field->sensitive && $hasSecret) {
				continue;
			}
			if ($value === null || (is_string($value) && trim($value) === '')) {
				$missing[] = $field->key;
			}
		}

		return $missing;
	}
}
