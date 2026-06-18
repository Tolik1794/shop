<?php

namespace App\Controller\Api\Storefront;

use App\Dto\Storefront\ProductPageDto;
use App\Repository\ProductRepository;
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

final class ProductController extends AbstractController
{
	private const DEFAULT_LIMIT = 50;
	private const MAX_LIMIT = 100;

	public function __construct(
		private readonly StorefrontStoreResolver $storeResolver,
		private readonly ProductRepository $products,
		private readonly StorefrontProductAssembler $assembler,
		private readonly CursorCodec $cursorCodec,
		private readonly ProblemDetailsFactory $problems,
	) {
	}

	#[Route('/api/storefront/v1/products', name: 'storefront_api_products', methods: ['GET'])]
	public function list(Request $request): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);

		$limit = max(1, min(self::MAX_LIMIT, $request->query->getInt('limit', self::DEFAULT_LIMIT)));
		$categoryPublicId = $request->query->get('categoryId');
		$query = $request->query->get('query');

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

		$rows = $this->products->createStorefrontListQB($store, $categoryPublicId, $query)
			->andWhere('product.id > :lastId')
			->setParameter('lastId', $lastId)
			->setMaxResults($limit + 1)
			->getQuery()
			->getResult();

		$hasMore = count($rows) > $limit;
		$rows = array_slice($rows, 0, $limit);

		$items = $this->assembler->assemble($rows, $store);
		$nextCursor = $hasMore && $rows !== []
			? $this->cursorCodec->encode(['id' => (int) end($rows)->getId()])
			: null;

		return $this->json(new ProductPageDto($items, $nextCursor));
	}

	#[Route('/api/storefront/v1/products/{publicId}', name: 'storefront_api_product', methods: ['GET'])]
	public function detail(string $publicId): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);

		$product = $this->products->findOneStorefront($store, $publicId);
		if ($product === null) {
			throw $this->createNotFoundException();
		}

		return $this->json($this->assembler->assemble([$product], $store)[0]);
	}
}
