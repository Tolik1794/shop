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

#[Route('/api/admin/store/{store_id}/production', name: 'app_api_admin_production_'), IsGranted('production_recipe.view')]
class ProductionController extends AbstractController
{
	public function __construct(private readonly ProductSearchService $productSearchService)
	{
	}

	#[Route('/output-search', name: 'search_output_products', methods: ['GET'])]
	public function searchOutputProducts(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
	): JsonResponse
	{
		return $this->searchProducts($request, $store, ProductSearchContext::PRODUCTION_OUTPUT);
	}

	#[Route('/material-search', name: 'search_material_products', methods: ['GET'])]
	public function searchMaterialProducts(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
	): JsonResponse
	{
		return $this->searchProducts($request, $store, ProductSearchContext::PRODUCTION_MATERIAL);
	}

	private function searchProducts(Request $request, Store $store, ProductSearchContext $context): JsonResponse
	{
		$search = trim((string) $request->query->get('q', ''));
		$page = max(1, $request->query->getInt('page', 1));
		$limit = min(50, max(1, $request->query->getInt('limit', 20)));

		if (mb_strlen($search) < 3) {
			return $this->json(['results' => [], 'pagination' => ['more' => false]]);
		}

		$searchResult = $this->productSearchService->search($store, $search, $context, $page, $limit);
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
