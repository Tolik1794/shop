<?php

namespace App\Controller\Api\Storefront;

use App\Dto\Storefront\CatalogSnapshotPageDto;
use App\Dto\Storefront\CategoryDto;
use App\Dto\Storefront\ProductDto;
use App\Entity\Store;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use App\Repository\StorefrontOutboxEventRepository;
use App\Security\Storefront\StorefrontApiUser;
use App\Service\Storefront\Catalog\CursorCodec;
use App\Service\Storefront\Catalog\StorefrontProductAssembler;
use App\Service\Storefront\Catalog\StorefrontStoreResolver;
use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Full catalog snapshot, paginated by keyset. One snapshot streams all active categories
 * first (ordered by id) and then all active sellable products. snapshotCursor is opaque and
 * identical across every page (the change-stream position the client passes to /catalog/changes
 * once that endpoint exists in stage 7).
 */
final class CatalogSnapshotController extends AbstractController
{
	private const DEFAULT_LIMIT = 50;
	private const MAX_LIMIT = 100;

	public function __construct(
		private readonly StorefrontStoreResolver $storeResolver,
		private readonly CategoryRepository $categories,
		private readonly ProductRepository $products,
		private readonly StorefrontProductAssembler $assembler,
		private readonly StorefrontOutboxEventRepository $outboxEvents,
		private readonly CursorCodec $cursorCodec,
		private readonly ProblemDetailsFactory $problems,
	) {
	}

	#[Route('/api/storefront/v1/catalog/snapshot', name: 'storefront_api_catalog_snapshot', methods: ['GET'])]
	public function snapshot(Request $request): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);

		$limit = max(1, min(self::MAX_LIMIT, $request->query->getInt('limit', self::DEFAULT_LIMIT)));

		$type = 'category';
		$lastId = 0;
		if (($cursor = $request->query->get('cursor')) !== null && $cursor !== '') {
			$decoded = $this->cursorCodec->decode((string) $cursor);
			if ($decoded === null || !in_array($decoded['type'] ?? null, ['category', 'product'], true)) {
				return $this->problems->validation(
					StorefrontApiRequest::requestId($request),
					[['path' => 'cursor', 'message' => 'Invalid cursor.', 'code' => 'invalid_cursor']],
				);
			}
			$type = (string) $decoded['type'];
			$lastId = (int) ($decoded['id'] ?? 0);
		}

		$items = [];
		$remaining = $limit;
		$nextCursor = null;

		if ($type === 'category') {
			$rows = $this->categories->createStorefrontListQB($store)
				->andWhere('category.id > :lastId')
				->setParameter('lastId', $lastId)
				->setMaxResults($remaining + 1)
				->getQuery()
				->getResult();

			$hasMore = count($rows) > $remaining;
			$rows = array_slice($rows, 0, $remaining);
			foreach ($rows as $category) {
				$items[] = ['resourceType' => 'category', 'data' => CategoryDto::fromCategory($category)];
			}

			if ($hasMore) {
				$nextCursor = $this->cursorCodec->encode(['type' => 'category', 'id' => (int) end($rows)->getId()]);
			} else {
				// Categories exhausted — continue with products from the start.
				$remaining -= count($rows);
				$nextCursor = $this->appendProducts($store, 0, $remaining, $items);
			}
		} else {
			$nextCursor = $this->appendProducts($store, $lastId, $remaining, $items);
		}

		return $this->json(new CatalogSnapshotPageDto(
			$items,
			$this->cursorCodec->encode(['seq' => $this->outboxEvents->maxSequenceForStore($store) ?? 0]),
			$nextCursor,
		));
	}

	/**
	 * Appends up to $remaining product resources after $startId and returns the next cursor.
	 *
	 * @param array<int, array{resourceType: string, data: CategoryDto|ProductDto}> $items
	 */
	private function appendProducts(Store $store, int $startId, int $remaining, array &$items): ?string
	{
		$rows = $this->products->createStorefrontListQB($store)
			->andWhere('product.id > :startId')
			->setParameter('startId', $startId)
			->setMaxResults(max(1, $remaining) + 1)
			->getQuery()
			->getResult();

		$visible = array_slice($rows, 0, $remaining);
		$hasMore = count($rows) > $remaining;

		foreach ($this->assembler->assemble($visible, $store) as $dto) {
			$items[] = ['resourceType' => 'product', 'data' => $dto];
		}

		if (!$hasMore) {
			return null;
		}

		$lastId = $visible !== [] ? (int) end($visible)->getId() : $startId;

		return $this->cursorCodec->encode(['type' => 'product', 'id' => $lastId]);
	}
}
