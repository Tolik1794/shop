<?php

namespace App\Controller\Api\Storefront;

use App\Dto\Storefront\DeliveryCarrierDto;
use App\Dto\Storefront\DeliveryCityDto;
use App\Dto\Storefront\DeliveryWarehouseDto;
use App\Security\Storefront\StorefrontApiUser;
use App\Service\Delivery\CarrierAddressLookup;
use App\Service\Delivery\Dto\WarehouseQuery;
use App\Service\Storefront\Catalog\StorefrontStoreResolver;
use App\Service\Storefront\Delivery\StorefrontDeliveryResolver;
use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Routing\Attribute\Route;

final class DeliveryController extends AbstractController
{
	private const DECIMAL_PATTERN = '/^(0|[1-9][0-9]*)(\.[0-9]{1,4})?$/';

	public function __construct(
		private readonly StorefrontStoreResolver $storeResolver,
		private readonly StorefrontDeliveryResolver $deliveryResolver,
		private readonly CarrierAddressLookup $addressLookup,
		private readonly ProblemDetailsFactory $problems,
	) {
	}

	#[Route('/api/storefront/v1/delivery/carriers', name: 'storefront_api_delivery_carriers', methods: ['GET'])]
	public function carriers(): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);

		return $this->json(['carriers' => array_map(
			fn ($carrier): DeliveryCarrierDto => new DeliveryCarrierDto(
				(string) $carrier->getCode(),
				(string) $carrier->getName(),
				$this->deliveryResolver->supportedTypes($carrier),
			),
			$this->deliveryResolver->enabledCarriers($store),
		)]);
	}

	#[Route(
		'/api/storefront/v1/delivery/carriers/{carrierCode}/cities',
		name: 'storefront_api_delivery_cities',
		methods: ['GET'],
		requirements: ['carrierCode' => '[a-z0-9_]{1,64}'],
	)]
	public function cities(Request $request, string $carrierCode): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);
		$carrier = $this->deliveryResolver->resolveEnabledCarrier($store, $carrierCode);
		if ($carrier === null) {
			throw new NotFoundHttpException('Delivery carrier not found.');
		}
		if (!in_array('warehouse', $this->deliveryResolver->supportedTypes($carrier), true)) {
			throw new NotFoundHttpException('Structured delivery lookup is unavailable.');
		}

		$query = trim((string) $request->query->get('query', ''));
		if (mb_strlen($query) < 2 || mb_strlen($query) > 255) {
			return $this->problems->validation(StorefrontApiRequest::requestId($request), [[
				'path' => 'query',
				'message' => 'query must contain 2 to 255 characters.',
				'code' => 'invalid_length',
			]]);
		}
		if (!$this->addressLookup->hasCityDirectory($carrier)) {
			throw new ServiceUnavailableHttpException(null, 'Delivery directory is not synchronized.');
		}

		return $this->json(['cities' => array_map(
			static fn ($city): DeliveryCityDto => new DeliveryCityDto($city),
			$this->addressLookup->searchCities($carrier, $query),
		)]);
	}

	#[Route(
		'/api/storefront/v1/delivery/carriers/{carrierCode}/warehouses',
		name: 'storefront_api_delivery_warehouses',
		methods: ['GET'],
		requirements: ['carrierCode' => '[a-z0-9_]{1,64}'],
	)]
	public function warehouses(Request $request, string $carrierCode): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);
		$carrier = $this->deliveryResolver->resolveEnabledCarrier($store, $carrierCode);
		if ($carrier === null) {
			throw new NotFoundHttpException('Delivery carrier not found.');
		}
		if (!in_array('warehouse', $this->deliveryResolver->supportedTypes($carrier), true)) {
			throw new NotFoundHttpException('Structured delivery lookup is unavailable.');
		}

		$cityRef = trim((string) $request->query->get('cityRef', ''));
		$rawType = $request->query->get('type');
		$type = $rawType === null || $rawType === '' ? 'any' : (string) $rawType;
		$query = trim((string) $request->query->get('query', ''));
		$weight = $this->decimal($request->query->get('weightKg'));
		$volume = $this->decimal($request->query->get('volumeLiters'));
		$violations = [];
		if ($cityRef === '' || mb_strlen($cityRef) > 255) {
			$violations[] = ['path' => 'cityRef', 'message' => 'cityRef is required and must not exceed 255 characters.', 'code' => 'invalid'];
		}
		if ($rawType !== null && $rawType !== '' && !in_array($type, ['warehouse', 'postomat'], true)) {
			$violations[] = ['path' => 'type', 'message' => 'type must be warehouse or postomat.', 'code' => 'invalid'];
		}
		if (mb_strlen($query) > 255) {
			$violations[] = ['path' => 'query', 'message' => 'query must not exceed 255 characters.', 'code' => 'invalid_length'];
		}
		foreach (['weightKg' => $request->query->get('weightKg'), 'volumeLiters' => $request->query->get('volumeLiters')] as $path => $raw) {
			if ($raw !== null && $raw !== '' && $this->decimal($raw) === null) {
				$violations[] = ['path' => $path, 'message' => $path . ' must be a non-negative decimal.', 'code' => 'invalid'];
			}
		}
		if ($violations !== []) {
			return $this->problems->validation(StorefrontApiRequest::requestId($request), $violations);
		}
		if (!$this->addressLookup->hasCityDirectory($carrier) || !$this->addressLookup->hasWarehouseDirectory($carrier)) {
			throw new ServiceUnavailableHttpException(null, 'Delivery directory is not synchronized.');
		}

		$internalType = match ($type) {
			'warehouse' => WarehouseQuery::TYPE_BRANCH,
			'postomat' => WarehouseQuery::TYPE_POSTOMAT,
			default => WarehouseQuery::TYPE_ANY,
		};
		$warehouses = $this->addressLookup->listWarehouses($carrier, $cityRef, new WarehouseQuery(
			$query !== '' ? $query : null,
			$internalType,
			$weight,
			$volume,
		));

		return $this->json(['warehouses' => array_map(
			static fn ($warehouse): DeliveryWarehouseDto => new DeliveryWarehouseDto($warehouse),
			$warehouses,
		)]);
	}

	private function decimal(mixed $value): ?string
	{
		if ($value === null || $value === '') {
			return null;
		}

		$value = (string) $value;

		return preg_match(self::DECIMAL_PATTERN, $value) === 1 ? $value : null;
	}
}
