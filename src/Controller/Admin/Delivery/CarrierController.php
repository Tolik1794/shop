<?php

namespace App\Controller\Admin\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Store;
use App\Repository\Delivery\DeliveryCarrierRepository;
use App\Service\Delivery\CarrierAccountManager;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Tools\AbstractAdvancedController;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Delivery carrier list: catalog carriers and, for the current store, whether an enabled
 * account exists and whether the provider integration is available. Per-carrier settings
 * live behind the tabbed pages (Connection/Contacts/Sending points/…). Store scope is
 * enforced by AdminStoreAccessSubscriber via the {store_id} route parameter.
 */
#[Route('/admin/store/{store_id}/delivery/carrier', name: 'app_admin_delivery_carrier_'), IsGranted('delivery.carrier.view')]
class CarrierController extends AbstractAdvancedController
{
	public function __construct(
		private readonly CarrierAccountManager $accountManager,
		private readonly DeliveryProviderRegistry $providerRegistry,
		private readonly DeliveryCarrierRepository $carrierRepository,
	)
	{
	}

	#[Route('/', name: 'index', methods: ['GET'])]
	public function index(#[MapEntity(expr: 'repository.find(store_id)')] Store $store, Request $request): Response
	{
		$enabled = [];
		foreach ($this->accountManager->enabledCarriersForStore($store) as $carrier) {
			$enabled[$carrier->getId()] = true;
		}

		$rows = [];
		foreach ($this->carrierRepository->findActiveOrdered() as $carrier) {
			$rows[] = [
				'carrier' => $carrier,
				'enabled' => isset($enabled[$carrier->getId()]),
				'integration_available' => $this->providerRegistry->getOrNull($carrier->getCode() ?? '') !== null,
			];
		}

		$firstCarrier = null;
		if ($id = $request->query->get('id')) {
			$firstCarrier = $this->carrierRepository->find((int) $id);
		}
		if ($firstCarrier === null && count($rows) > 0) {
			$firstCarrier = $rows[0]['carrier'];
		}

		return $this->render('admin/delivery/carrier/index.html.twig', [
			'store' => $store,
			'rows' => $rows,
			'first_entity' => $firstCarrier,
		]);
	}

	#[Route('/{id}', name: 'show', methods: ['GET'])]
	public function show(
		#[MapEntity(expr: 'repository.find(store_id)')] Store $store,
		DeliveryCarrier $carrier,
	): Response {
		$enabledIds = array_map(
			fn(DeliveryCarrier $c) => $c->getId(),
			$this->accountManager->enabledCarriersForStore($store)
		);

		return $this->render('admin/delivery/carrier/show.html.twig', [
			'store' => $store,
			'carrier' => $carrier,
			'enabled' => in_array($carrier->getId(), $enabledIds, true),
			'integration_available' => $this->providerRegistry->getOrNull($carrier->getCode() ?? '') !== null,
		]);
	}
}
