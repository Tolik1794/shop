<?php

namespace App\Controller\Api\Storefront;

use App\Dto\Storefront\ProductResolveResultDto;
use App\Entity\Product;
use App\Repository\ProductRepository;
use App\Security\Storefront\StorefrontApiUser;
use App\Service\Storefront\Catalog\StorefrontProductAssembler;
use App\Service\Storefront\Catalog\StorefrontStoreResolver;
use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class ProductResolveController extends AbstractController
{
	private const MAX_IDS = 100;

	public function __construct(
		private readonly StorefrontStoreResolver $storeResolver,
		private readonly ProductRepository $products,
		private readonly StorefrontProductAssembler $assembler,
		private readonly ProblemDetailsFactory $problems,
	) {
	}

	#[Route('/api/storefront/v1/products/resolve', name: 'storefront_api_products_resolve', methods: ['POST'])]
	public function resolve(Request $request): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);

		$payload = json_decode($request->getContent(), true);
		$ids = is_array($payload) ? ($payload['productIds'] ?? null) : null;

		$violations = $this->validate($ids);
		if ($violations !== []) {
			return $this->problems->validation(StorefrontApiRequest::requestId($request), $violations);
		}

		/** @var string[] $ids */
		$ids = array_values(array_unique(array_map('strval', $ids)));

		$products = $this->products->findStorefrontByPublicIds($store, $ids);
		$dtos = $this->assembler->assemble($products, $store);

		$foundIds = array_map(static fn (Product $product): string => (string) $product->getPublicId(), $products);
		$missing = array_values(array_diff($ids, $foundIds));

		return $this->json(new ProductResolveResultDto($dtos, $missing));
	}

	/**
	 * @return list<array{path: string, message: string, code: string}>
	 */
	private function validate(mixed $ids): array
	{
		if (!is_array($ids) || $ids === []) {
			return [['path' => 'productIds', 'message' => 'productIds must be a non-empty array.', 'code' => 'required']];
		}

		$unique = array_unique(array_map('strval', $ids));
		if (count($unique) > self::MAX_IDS) {
			return [['path' => 'productIds', 'message' => 'At most 100 product ids are allowed.', 'code' => 'too_many']];
		}

		foreach ($ids as $id) {
			if (!is_string($id) || preg_match('/^[A-Za-z0-9_-]{16,64}$/', $id) !== 1) {
				return [['path' => 'productIds', 'message' => 'Each product id must be a valid public id.', 'code' => 'invalid']];
			}
		}

		return [];
	}
}
