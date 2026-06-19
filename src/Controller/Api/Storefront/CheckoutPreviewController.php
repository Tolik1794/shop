<?php

namespace App\Controller\Api\Storefront;

use App\Dto\Storefront\CheckoutPreviewDto;
use App\Security\Storefront\StorefrontApiUser;
use App\Service\Storefront\Catalog\StorefrontCatalogFormatter;
use App\Service\Storefront\Catalog\StorefrontStoreResolver;
use App\Service\Storefront\Checkout\CheckoutPricingCalculator;
use App\Service\Storefront\ProblemDetailsFactory;
use App\Service\Storefront\StorefrontApiRequest;
use DateTimeImmutable;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Authoritative checkout preview: recomputes prices, discounts and availability for a cart and
 * returns a pricing fingerprint the order step re-validates. Read-only; never trusts client prices.
 */
final class CheckoutPreviewController extends AbstractController
{
	private const MAX_ITEMS = 100;
	private const TTL_SECONDS = 900;
	private const PUBLIC_ID_PATTERN = '/^[A-Za-z0-9_-]{16,64}$/';

	public function __construct(
		private readonly StorefrontStoreResolver $storeResolver,
		private readonly CheckoutPricingCalculator $calculator,
		private readonly ProblemDetailsFactory $problems,
	) {
	}

	#[Route('/api/storefront/v1/checkout/preview', name: 'storefront_api_checkout_preview', methods: ['POST'])]
	public function preview(Request $request): JsonResponse
	{
		/** @var StorefrontApiUser $user */
		$user = $this->getUser();
		$store = $this->storeResolver->resolve($user);
		$requestId = StorefrontApiRequest::requestId($request);

		$payload = json_decode($request->getContent(), true);
		$rawItems = is_array($payload) ? ($payload['items'] ?? null) : null;

		$violations = $this->validate($rawItems);
		if ($violations !== []) {
			return $this->problems->validation($requestId, $violations);
		}

		$items = [];
		foreach ($rawItems as $item) {
			$items[] = ['publicId' => (string) $item['productPublicId'], 'quantity' => (string) $item['quantity']];
		}

		// `delivery` is accepted but not validated in this stage (delivery endpoints are stage 11).

		$result = $this->calculator->preview($store, $items);

		return $this->json(new CheckoutPreviewDto(
			$result->canCreateOrder,
			$result->lines,
			$result->subtotal,
			$result->discountTotal,
			$result->total,
			$result->issues,
			$result->pricingFingerprint,
			StorefrontCatalogFormatter::utc(new DateTimeImmutable('+' . self::TTL_SECONDS . ' seconds')),
		));
	}

	/**
	 * @return list<array{path: string, message: string, code: string}>
	 */
	private function validate(mixed $items): array
	{
		if (!is_array($items) || $items === []) {
			return [['path' => 'items', 'message' => 'items must be a non-empty array.', 'code' => 'required']];
		}
		if (count($items) > self::MAX_ITEMS) {
			return [['path' => 'items', 'message' => 'At most 100 items are allowed.', 'code' => 'too_many']];
		}

		foreach ($items as $index => $item) {
			if (!is_array($item)
				|| !isset($item['productPublicId'])
				|| !is_string($item['productPublicId'])
				|| preg_match(self::PUBLIC_ID_PATTERN, $item['productPublicId']) !== 1
				|| !isset($item['quantity'])
				|| !is_scalar($item['quantity'])
			) {
				return [['path' => "items[$index]", 'message' => 'Each item needs a valid productPublicId and a quantity.', 'code' => 'invalid']];
			}
		}

		return [];
	}
}
