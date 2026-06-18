<?php

namespace App\Controller\Api\Storefront;

use App\Dto\Storefront\CategoryDto;
use App\Dto\Storefront\CategoryPageDto;
use App\Repository\CategoryRepository;
use App\Security\Storefront\StorefrontApiUser;
use App\Service\Storefront\Catalog\CursorCodec;
use App\Service\Storefront\Catalog\StorefrontStoreResolver;
use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class CategoryController extends AbstractController
{
	private const DEFAULT_LIMIT = 50;
	private const MAX_LIMIT = 100;

	public function __construct(
		private readonly StorefrontStoreResolver $storeResolver,
		private readonly CategoryRepository $categories,
		private readonly CursorCodec $cursorCodec,
		private readonly ProblemDetailsFactory $problems,
	) {
	}

	#[Route('/api/storefront/v1/categories', name: 'storefront_api_categories', methods: ['GET'])]
	public function list(Request $request): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);

		$limit = max(1, min(self::MAX_LIMIT, $request->query->getInt('limit', self::DEFAULT_LIMIT)));

		$lastId = 0;
		if (($cursor = $request->query->get('cursor')) !== null && $cursor !== '') {
			$decoded = $this->cursorCodec->decode((string) $cursor);
			if ($decoded === null) {
				return $this->invalidCursor($request);
			}
			$lastId = (int) ($decoded['id'] ?? 0);
		}

		$rows = $this->categories->createStorefrontListQB($store)
			->andWhere('category.id > :lastId')
			->setParameter('lastId', $lastId)
			->setMaxResults($limit + 1)
			->getQuery()
			->getResult();

		$hasMore = count($rows) > $limit;
		$rows = array_slice($rows, 0, $limit);

		$items = array_map(static fn ($category): CategoryDto => CategoryDto::fromCategory($category), $rows);
		$nextCursor = $hasMore && $rows !== []
			? $this->cursorCodec->encode(['id' => (int) end($rows)->getId()])
			: null;

		return $this->json(new CategoryPageDto($items, $nextCursor));
	}

	#[Route('/api/storefront/v1/categories/{publicId}', name: 'storefront_api_category', methods: ['GET'])]
	public function detail(string $publicId): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);

		$category = $this->categories->findOneStorefront($store, $publicId);
		if ($category === null) {
			throw $this->createNotFoundException();
		}

		return $this->json(CategoryDto::fromCategory($category));
	}

	private function invalidCursor(Request $request): JsonResponse
	{
		return $this->problems->validation(
			StorefrontApiRequest::requestId($request),
			[['path' => 'cursor', 'message' => 'Invalid cursor.', 'code' => 'invalid_cursor']],
		);
	}
}
