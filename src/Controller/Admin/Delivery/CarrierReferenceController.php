<?php

namespace App\Controller\Admin\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Store;
use App\Repository\Delivery\CarrierReferenceCityRepository;
use App\Repository\Delivery\CarrierReferenceSyncRepository;
use App\Repository\Delivery\CarrierReferenceWarehouseRepository;
use App\Service\Delivery\CarrierReferenceSyncService;
use App\Tools\AbstractAdvancedController;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Carrier "References" settings tab: shows the city/warehouse cache state (last sync, row
 * counts, last error) and lets an operator trigger a manual resync. The directory cache is
 * carrier-wide (independent of account); normally it is refreshed by the cron command.
 */
#[Route('/admin/store/{store_id}/delivery/carrier/{carrier_id}/references', name: 'app_admin_delivery_reference_'), IsGranted('delivery.carrier.view')]
class CarrierReferenceController extends AbstractAdvancedController
{
	public function __construct(
		private readonly CarrierReferenceSyncService $syncService,
		private readonly CarrierReferenceSyncRepository $syncRepository,
		private readonly CarrierReferenceCityRepository $cityRepository,
		private readonly CarrierReferenceWarehouseRepository $warehouseRepository,
	)
	{
	}

	#[Route('', name: 'index', methods: ['GET'])]
	public function index(
		#[MapEntity(expr: 'repository.find(store_id)')] Store $store,
		#[MapEntity(id: 'carrier_id')] DeliveryCarrier $carrier,
	): Response
	{
		$syncByKind = [];
		foreach ($this->syncRepository->findForCarrier($carrier) as $sync) {
			$syncByKind[$sync->getKind()] = $sync;
		}

		return $this->render('admin/delivery/config/references.html.twig', [
			'store' => $store,
			'carrier' => $carrier,
			'sync_by_kind' => $syncByKind,
			'city_count' => $this->cityRepository->countForCarrier($carrier),
			'warehouse_count' => $this->warehouseRepository->countForCarrier($carrier),
		]);
	}

	#[Route('/sync', name: 'sync', methods: ['POST'])]
	#[IsGranted('delivery.carrier.manage')]
	public function sync(
		#[MapEntity(expr: 'repository.find(store_id)')] Store $store,
		#[MapEntity(id: 'carrier_id')] DeliveryCarrier $carrier,
	): Response
	{
		$summary = $this->syncService->sync($carrier);
		$this->addFlash('info', $summary);

		return $this->redirectToRoute('app_admin_delivery_reference_index', ['store_id' => $store->getId(), 'carrier_id' => $carrier->getId()]);
	}
}
