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
 * AJAX address lookup for the order delivery picker: carrier cities and
 * warehouses/postomats filtered by the order's weight/volume. Returns Select2
 * payloads. Reads the locally cached carrier directory (kept fresh by the reference
 * sync command); only carriers enabled for the store offer a lookup.
 */
#[Route('/api/admin/store/{store_id}/delivery/carrier/{carrier_id}', name: 'app_api_admin_delivery_'), IsGranted('order.view')]
class DeliveryAddressController extends AbstractController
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
			type: (string) $request->query->get('type', WarehouseQuery::TYPE_ANY),
			weightKg: $this->numericOrNull($request->query->get('weight')),
			volumeLiters: $this->numericOrNull($request->query->get('volume')),
			weightComplete: (string) $request->query->get('weightComplete', '1') !== '0',
			volumeComplete: (string) $request->query->get('volumeComplete', '1') !== '0',
		);

		try {
			$warehouses = $this->addressLookup->listWarehouses($carrier, $cityRef, $query);
		} catch (Throwable $exception) {
			return $this->lookupFailed($carrier, 'warehouses', $exception);
		}

		// When the order measurement is incomplete a limited point is blocked because the fit
		// cannot be verified, not because it provably exceeds the limit: label it accordingly.
		$measurementIncomplete = !$query->weightComplete || !$query->volumeComplete;

		$results = array_map(function ($warehouse) use ($measurementIncomplete): array {
			$text = $warehouse->name;
			if ($warehouse->isPostomat()) {
				$text .= ' · ' . $this->translator->trans('delivery.address.postomat');
			}
			if (!$warehouse->fits) {
				$reason = $measurementIncomplete ? 'delivery.address.capacity_unknown' : 'delivery.address.over_capacity';
				$text .= ' — ' . $this->translator->trans($reason);
			}

			return [
				'id' => $warehouse->ref,
				'text' => $text,
				'fits' => $warehouse->fits,
				// Prevent selecting points that cannot accept the order.
				'disabled' => !$warehouse->fits,
			];
		}, $warehouses);

		return $this->select2($results);
	}

	private function isEnabledForStore(Store $store, DeliveryCarrier $carrier): bool
	{
		return $this->accountManager->resolveForStore($store, $carrier) !== null;
	}

	private function numericOrNull(mixed $value): ?string
	{
		return is_numeric($value) ? (string) $value : null;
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

	/**
	 * The carrier is enabled but offers no address lookup (no adapter or no API key):
	 * surface a hint so the user knows to configure it instead of seeing a blank list.
	 */
	private function notConfigured(DeliveryCarrier $carrier): JsonResponse
	{
		$this->logger->warning('Delivery address lookup unavailable: carrier not configured.', [
			'carrier' => $carrier->getCode(),
		]);

		return $this->select2([], $this->translator->trans('delivery.address.not_configured'));
	}

	private function lookupFailed(DeliveryCarrier $carrier, string $operation, Throwable $exception): JsonResponse
	{
		$this->logger->warning('Delivery address lookup failed.', [
			'carrier' => $carrier->getCode(),
			'operation' => $operation,
			'error' => $exception->getMessage(),
		]);

		return $this->select2([], $this->translator->trans('delivery.address.lookup_failed'));
	}
}
