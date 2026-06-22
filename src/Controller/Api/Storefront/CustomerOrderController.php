<?php

namespace App\Controller\Api\Storefront;

use App\Dto\Storefront\CustomerOrderPageDto;
use App\Repository\CustomerRepository;
use App\Repository\OrderRepository;
use App\Security\Storefront\StorefrontApiUser;
use App\Service\Storefront\Catalog\CursorCodec;
use App\Service\Storefront\Catalog\StorefrontStoreResolver;
use App\Service\Storefront\Order\StorefrontCustomerOrderAssembler;
use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Read-only storefront customer-account order endpoints. Orders are scoped to the integration's
 * store and to a single customer resolved by public id (FK only). Pagination mirrors the catalog
 * keyset pattern (see ProductController::list).
 */
final class CustomerOrderController extends AbstractController
{
	private const DEFAULT_LIMIT = 50;
	private const MAX_LIMIT = 100;
	private const PUBLIC_ID_PATTERN = '[A-Za-z0-9_-]{16,64}';

	public function __construct(
		private readonly StorefrontStoreResolver $storeResolver,
		private readonly CustomerRepository $customers,
		private readonly OrderRepository $orders,
		private readonly StorefrontCustomerOrderAssembler $assembler,
		private readonly CursorCodec $cursorCodec,
		private readonly ProblemDetailsFactory $problems,
	) {
	}

	#[Route(
		'/api/storefront/v1/customers/{publicId}/orders',
		name: 'storefront_api_customer_orders',
		methods: ['GET'],
		requirements: ['publicId' => self::PUBLIC_ID_PATTERN],
	)]
	public function list(string $publicId, Request $request): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);

		$customer = $this->customers->findOneAvailableByStoreAndPublicId($store, $publicId);
		if ($customer === null) {
			throw $this->createNotFoundException();
		}

		$limit = max(1, min(self::MAX_LIMIT, $request->query->getInt('limit', self::DEFAULT_LIMIT)));

		$lastId = 0;
		if (($cursor = $request->query->get('cursor')) !== null && $cursor !== '') {
			$decoded = $this->cursorCodec->decode((string) $cursor);
			if ($decoded === null) {
				return $this->problems->validation(
					StorefrontApiRequest::requestId($request),
					[['path' => 'cursor', 'message' => 'Invalid cursor.', 'code' => 'invalid_cursor']],
				);
			}
			$lastId = (int) ($decoded['id'] ?? 0);
		}

		$queryBuilder = $this->orders->createStorefrontCustomerOrdersQB($store, $customer)
			->setMaxResults($limit + 1);
		if ($lastId > 0) {
			$queryBuilder->andWhere('orders.id < :lastId')->setParameter('lastId', $lastId);
		}
		$rows = $queryBuilder->getQuery()->getResult();

		$hasMore = count($rows) > $limit;
		$rows = array_slice($rows, 0, $limit);

		$items = $this->assembler->assembleList($rows);
		$nextCursor = $hasMore && $rows !== []
			? $this->cursorCodec->encode(['id' => (int) end($rows)->getId()])
			: null;

		return $this->json(new CustomerOrderPageDto($items, $nextCursor));
	}

	#[Route(
		'/api/storefront/v1/customers/{publicId}/orders/{orderPublicId}',
		name: 'storefront_api_customer_order',
		methods: ['GET'],
		requirements: ['publicId' => self::PUBLIC_ID_PATTERN, 'orderPublicId' => self::PUBLIC_ID_PATTERN],
	)]
	public function detail(string $publicId, string $orderPublicId): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);

		$customer = $this->customers->findOneAvailableByStoreAndPublicId($store, $publicId);
		if ($customer === null) {
			throw $this->createNotFoundException();
		}

		$order = $this->orders->findOneStorefrontCustomerOrder($store, $customer, $orderPublicId);
		if ($order === null) {
			throw $this->createNotFoundException();
		}

		return $this->json($this->assembler->assembleDetail($order));
	}
}
