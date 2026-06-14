<?php

namespace App\Controller\Admin\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Store;
use App\Form\Admin\Type\StoreDeliveryCarrierType;
use App\Repository\Delivery\DeliveryCarrierRepository;
use App\Repository\Delivery\DispatchLocationRepository;
use App\Repository\Delivery\DispatchLocationCarrierRepository;
use App\Service\Delivery\DeliveryConfigurationInspector;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Service\Delivery\StoreDeliveryCarrierManager;
use App\Tools\AbstractAdvancedController;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Per-store delivery carrier configuration: which catalog carriers are enabled
 * for the store and their settings/credentials. Store scope is enforced by
 * AdminStoreAccessSubscriber via the {store_id} route parameter.
 */
#[Route('/admin/store/{store_id}/delivery/carrier', name: 'app_admin_delivery_carrier_'), IsGranted('delivery.carrier.view')]
class StoreDeliveryCarrierController extends AbstractAdvancedController
{
	public function __construct(
		private readonly StoreDeliveryCarrierManager $storeCarrierManager,
		private readonly DeliveryProviderRegistry $providerRegistry,
		private readonly DeliveryCarrierRepository $carrierRepository,
		private readonly DispatchLocationRepository $dispatchLocationRepository,
		private readonly DispatchLocationCarrierRepository $dispatchLocationCarrierRepository,
		private readonly DeliveryConfigurationInspector $configurationInspector,
	)
	{
	}

	#[Route('/', name: 'index', methods: ['GET'])]
	public function index(#[MapEntity(expr: 'repository.find(store_id)')] Store $store): Response
	{
		$rows = [];
		$storeCarriersByCarrier = [];
		foreach ($this->storeCarrierManager->getRepository()->findForStore($store) as $storeCarrier) {
			$storeCarriersByCarrier[$storeCarrier->getCarrier()?->getId()] = $storeCarrier;
		}
		$mappingsByStoreCarrier = [];
		foreach ($this->dispatchLocationCarrierRepository->findForStore($store) as $mapping) {
			$mappingsByStoreCarrier[$mapping->getStoreDeliveryCarrier()?->getId()][] = $mapping;
		}

		foreach ($this->carrierRepository->findActiveOrdered() as $carrier) {
			$storeCarrier = $storeCarriersByCarrier[$carrier->getId()] ?? null;
			$provider = $this->providerRegistry->getOrNull($carrier->getCode() ?? '');

			$rows[] = [
				'carrier' => $carrier,
				'storeCarrier' => $storeCarrier,
				'enabled' => $storeCarrier?->isEnabled() ?? false,
				'configured' => $storeCarrier !== null,
				'integration_available' => $provider !== null,
				'summary' => $this->configurationInspector->inspect($storeCarrier, $provider, $mappingsByStoreCarrier[$storeCarrier?->getId()] ?? []),
			];
		}

		return $this->render('admin/delivery/carrier/index.html.twig', [
			'store' => $store,
			'rows' => $rows,
		]);
	}

	#[Route('/{carrier_id}/configure', name: 'configure', methods: ['GET', 'POST'])]
	#[IsGranted('delivery.carrier.manage')]
	public function configure(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		#[MapEntity(id: 'carrier_id')]
		DeliveryCarrier $carrier,
	): Response
	{
		$storeCarrier = $this->storeCarrierManager->findOrCreate($store, $carrier);
		$provider = $this->providerRegistry->getOrNull($carrier->getCode() ?? '');
		$fields = array_values(array_filter(
			$provider?->getSettingFields() ?? [],
			static fn ($field): bool => $field->scope === \App\Service\Delivery\Provider\CarrierSettingField::SCOPE_ACCOUNT,
		));
		$connectionFields = array_values(array_filter($fields, static fn ($field): bool => $field->section === \App\Service\Delivery\Provider\CarrierSettingField::SECTION_CONNECTION));
		$defaultFields = array_values(array_filter($fields, static fn ($field): bool => $field->section !== \App\Service\Delivery\Provider\CarrierSettingField::SECTION_CONNECTION));

		$form = $this->createForm(StoreDeliveryCarrierType::class, $storeCarrier, [
			'method' => 'POST',
			'fields' => $fields,
		]);

		// Pre-fill non-sensitive fields; secrets are never echoed back.
		$values = $this->storeCarrierManager->formValues($storeCarrier, $fields);
		foreach ($fields as $field) {
			if (!$field->sensitive) {
				$form->get($field->key)->setData($values[$field->key] ?? null);
			}
		}

		$form->handleRequest($request);

		if ($form->isSubmitted() && $form->isValid()) {
			$submitted = [];
			foreach ($fields as $field) {
				$submitted[$field->key] = $form->get($field->key)->getData();
			}

			$this->storeCarrierManager->applyConfiguration($storeCarrier, $submitted, $fields);
			$this->storeCarrierManager->save($storeCarrier);

			$this->addFlash('success', 'delivery.flash.carrier_saved');

			return $this->redirectToRoute('app_admin_delivery_carrier_index', ['store_id' => $store->getId()]);
		}

		return $this->render('admin/delivery/carrier/configure.html.twig', [
			'store' => $store,
			'carrier' => $carrier,
			'form' => $form,
			'integration_available' => $provider !== null,
			'has_secret' => $values['__hasSecret'] ?? false,
			'storeCarrier' => $storeCarrier,
			'dispatchLocations' => $this->dispatchLocationRepository->findBy(['store' => $store], ['name' => 'ASC']),
			'connection_fields' => $connectionFields,
			'default_fields' => $defaultFields,
			'summary' => $this->configurationInspector->inspect(
				$storeCarrier,
				$provider,
				$storeCarrier->getId() !== null ? $this->dispatchLocationCarrierRepository->findForStoreCarrier($storeCarrier) : [],
			),
		]);
	}
}
