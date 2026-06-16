<?php

namespace App\Controller\Api\Admin\Delivery;

use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Store;
use App\Service\Delivery\CarrierAccountManager;
use App\Service\Delivery\CarrierAddressLookup;
use App\Service\Delivery\Dto\WarehouseQuery;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * Select2 lookups for carrier sending-point configuration. The order form has
 * its own endpoints; this controller keeps delivery settings behind delivery
 * management permissions while reusing the same cached carrier references.
 */
#[Route('/api/admin/store/{store_id}/delivery/carrier/{carrier_id}/sending-point', name: 'app_api_admin_delivery_sending_point_'), IsGranted('delivery.carrier.manage')]
class CarrierSendingPointLookupController extends AbstractController
{
	public function __construct(
		private readonly CarrierAccountManager $accountManager,
		private readonly CarrierAddressLookup $addressLookup,
		private readonly TranslatorInterface $translator,
		private readonly LoggerInterface $logger,
	)
	{
	}

	#[Route('/cities', name: 'cities', methods: ['GET'])]
	public function cities(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		#[MapEntity(id: 'carrier_id')]
		DeliveryCarrier $carrier,
	): JsonResponse
	{
		$query = trim((string) $request->query->get('q', ''));

		if (mb_strlen($query) < 2) {
			return $this->select2([]);
		}

		if (!$this->isEnabledForStore($store, $carrier)) {
			return $this->notConfigured($carrier);
		}

		try {
			$cities = $this->addressLookup->searchCities($carrier, $query);
		} catch (Throwable $exception) {
			return $this->lookupFailed($carrier, 'cities', $exception);
		}

		$results = array_map(static fn ($city): array => [
			'id' => $city->ref,
			'text' => $city->label(),
		], $cities);

		if ($results === [] && !$this->addressLookup->hasCityDirectory($carrier)) {
			return $this->select2([], $this->translator->trans('delivery.address.not_synced'));
		}

		return $this->select2($results);
	}

	#[Route('/warehouses', name: 'warehouses', methods: ['GET'])]
	public function warehouses(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
		#[MapEntity(id: 'carrier_id')]
		DeliveryCarrier $carrier,
	): JsonResponse
	{
		$cityRef = trim((string) $request->query->get('cityRef', ''));

		if ($cityRef === '') {
			return $this->select2([]);
		}

		if (!$this->isEnabledForStore($store, $carrier)) {
			return $this->notConfigured($carrier);
		}

		$query = new WarehouseQuery(
			query: trim((string) $request->query->get('q', '')) ?: null,
			type: (string) $request->query->get('type', WarehouseQuery::TYPE_BRANCH),
		);

		try {
			$warehouses = $this->addressLookup->listWarehouses($carrier, $cityRef, $query);
		} catch (Throwable $exception) {
			return $this->lookupFailed($carrier, 'warehouses', $exception);
		}

		$results = array_map(function ($warehouse): array {
			$text = $warehouse->name;
			if ($warehouse->isPostomat()) {
				$text .= ' · ' . $this->translator->trans('delivery.address.postomat');
			}

			return [
				'id' => $warehouse->ref,
				'text' => $text,
			];
		}, $warehouses);

		return $this->select2($results);
	}

	private function isEnabledForStore(Store $store, DeliveryCarrier $carrier): bool
	{
		return $this->accountManager->resolveForStore($store, $carrier) !== null;
	}

	/**
	 * @param array<int, array<string, mixed>> $results
	 */
	private function select2(array $results, ?string $notice = null): JsonResponse
	{
		$payload = ['results' => $results, 'pagination' => ['more' => false]];

		if ($notice !== null) {
			$payload['notice'] = $notice;
		}

		return $this->json($payload);
	}

	private function notConfigured(DeliveryCarrier $carrier): JsonResponse
	{
		$this->logger->warning('Delivery sending-point lookup unavailable: carrier not configured.', [
			'carrier' => $carrier->getCode(),
		]);

		return $this->select2([], $this->translator->trans('delivery.address.not_configured'));
	}

	private function lookupFailed(DeliveryCarrier $carrier, string $operation, Throwable $exception): JsonResponse
	{
		$this->logger->warning('Delivery sending-point lookup failed.', [
			'carrier' => $carrier->getCode(),
			'operation' => $operation,
			'error' => $exception->getMessage(),
		]);

		return $this->select2([], $this->translator->trans('delivery.address.lookup_failed'));
	}
}
