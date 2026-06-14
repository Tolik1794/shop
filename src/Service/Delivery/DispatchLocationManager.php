<?php

namespace App\Service\Delivery;

use App\Entity\Delivery\DispatchLocation;
use App\Entity\Delivery\DispatchLocationCarrier;
use App\Entity\Delivery\StoreDeliveryCarrier;
use App\Service\Delivery\Provider\CarrierSettingField;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DispatchLocationManager
{
	public function __construct(private EntityManagerInterface $entityManager)
	{
	}

	/**
	 * @param array<int, array{storeCarrier: StoreDeliveryCarrier, mapping: DispatchLocationCarrier, fields: CarrierSettingField[], values: array<string, mixed>, enabled: bool}> $carrierConfigurations
	 */
	public function save(DispatchLocation $location, array $carrierConfigurations): void
	{
		$this->entityManager->wrapInTransaction(function () use ($location, $carrierConfigurations): void {
			$location->setUpdatedAt(new DateTimeImmutable());
			$this->entityManager->persist($location);

			foreach ($carrierConfigurations as $configuration) {
				$mapping = $configuration['mapping']
					->setDispatchLocation($location)
					->setStoreDeliveryCarrier($configuration['storeCarrier'])
					->setEnabled($configuration['enabled'])
					->setUpdatedAt(new DateTimeImmutable());
				$settings = [];
				foreach ($configuration['fields'] as $field) {
					$value = trim((string) ($configuration['values'][$field->key] ?? ''));
					if ($value !== '') {
						$settings[$field->key] = $value;
					}
				}
				$mapping->setSettings($settings === [] ? null : $settings);
				$this->entityManager->persist($mapping);
			}

			$this->entityManager->flush();
		});
	}
}
