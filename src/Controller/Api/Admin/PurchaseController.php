<?php

namespace App\Controller\Api\Admin;

use App\Entity\Store;
use App\Enum\ProductSearchContext;
use App\Service\Product\ProductSearchService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/admin/store/{store_id}/purchase', name: 'app_api_admin_purchase_'), IsGranted('purchase.view')]
class PurchaseController extends AbstractController
{
	public function __construct(private readonly ProductSearchService $productSearchService)
	{
	}

	#[Route('/product-search', name: 'search_products_for_purchase_entry', methods: ['GET'])]
	public function searchProductsForPurchaseEntry(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
	): JsonResponse
	{
		$search = trim((string) $request->query->get('q', ''));
		$page = max(1, $request->query->getInt('page', 1));
		$limit = min(50, max(1, $request->query->getInt('limit', 20)));

		if (mb_strlen($search) < 3) {
			return $this->json(['results' => [], 'pagination' => ['more' => false]]);
		}

		$searchResult = $this->productSearchService->search($store, $search, ProductSearchContext::PURCHASE, $page, $limit);
		$results = array_map(
			static fn ($product): array => [
				'id' => $product->getId(),
				'text' => sprintf('%s (%s)', $product->getName(), $product->getCode()),
			],
			$searchResult['products'],
		);

		return $this->json([
			'results' => $results,
			'pagination' => ['more' => $searchResult['hasMore']],
		]);
	}
}
