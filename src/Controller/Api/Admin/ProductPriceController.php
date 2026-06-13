<?php

namespace App\Controller\Api\Admin;

use App\Entity\Currency;
use App\Entity\Product;
use App\Entity\Store;
use App\Repository\CurrencyRepository;
use App\Repository\ProductRepository;
use App\Service\ExchangeRateResolver;
use App\Service\Pricing\RecipePriceCalculator;
use App\Service\Pricing\RecipePriceResult;
use RuntimeException;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/admin/store/{store_id}/product/price', name: 'app_api_admin_product_price_'), IsGranted('product_price.manage')]
class ProductPriceController extends AbstractController
{
	public function __construct(
		private readonly ProductRepository $productRepository,
		private readonly CurrencyRepository $currencyRepository,
		private readonly RecipePriceCalculator $recipePriceCalculator,
		private readonly ExchangeRateResolver $exchangeRateResolver,
	)
	{
	}

	#[Route('/recipe-calculation', name: 'recipe_calculation', methods: ['GET'])]
	public function recipeCalculation(
		Request $request,
		#[MapEntity(expr: 'repository.find(store_id)')]
		Store $store,
	): JsonResponse {
		$product = $this->productRepository->findOneBy([
			'id' => $request->query->getInt('product_id'),
			'store' => $store,
		]);

		if (!$product instanceof Product) {
			throw $this->createNotFoundException();
		}

		$currency = $this->resolveCurrency($request, $store);
		$result = $this->recipePriceCalculator->calculate($product);

		if (!$result->hasRecipe()) {
			return $this->json(['available' => false, 'reason' => 'no_recipe']);
		}

		try {
			$rateToBase = $this->rateToBase($currency, $store);
		} catch (RuntimeException) {
			return $this->json(['available' => false, 'reason' => 'missing_exchange_rate']);
		}

		return $this->json($this->buildPayload($result, $currency, $rateToBase));
	}

	private function resolveCurrency(Request $request, Store $store): Currency
	{
		$currencyId = $request->query->get('currency_id');

		if ($currencyId === null || $currencyId === '') {
			$currency = $store->getBaseCurrency();
		} else {
			$currency = $this->currencyRepository->find($currencyId);
		}

		if (!$currency instanceof Currency) {
			throw $this->createNotFoundException();
		}

		return $currency;
	}

	/**
	 * Rate used to convert base-currency amounts to the requested currency (amount = base / rate).
	 */
	private function rateToBase(Currency $currency, Store $store): float
	{
		$baseCurrency = $store->getBaseCurrency();

		if (!$baseCurrency instanceof Currency || $baseCurrency->getCode() === $currency->getCode()) {
			return 1.0;
		}

		$rate = (float) $this->exchangeRateResolver->resolve($currency, $baseCurrency, $store);

		return $rate > 0 ? $rate : 1.0;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function buildPayload(RecipePriceResult $result, Currency $currency, float $rateToBase): array
	{
		$components = [];

		foreach ($result->getComponents() as $component) {
			$components[] = [
				'name' => $component->getName(),
				'code' => $component->getCode(),
				'quantity' => $component->getQuantity(),
				'unitCost' => $this->convert($component->getUnitCost(), $rateToBase),
				'lineTotal' => $this->convert($component->getLineTotal(), $rateToBase),
				'costKnown' => $component->isCostKnown(),
			];
		}

		return [
			'available' => true,
			'recipeName' => $result->getRecipeName(),
			'currency' => $currency->getCode(),
			'components' => $components,
			'costBase' => $this->convert($result->getCostBase(), $rateToBase),
			'markupPercent' => $result->getMarkupPercent(),
			'price' => $this->convert($result->getPrice(), $rateToBase),
			'missingCosts' => $result->getMissingCostComponentNames(),
		];
	}

	private function convert(?string $baseAmount, float $rateToBase): ?string
	{
		if ($baseAmount === null) {
			return null;
		}

		return number_format((float) $baseAmount / $rateToBase, 4, '.', '');
	}
}
