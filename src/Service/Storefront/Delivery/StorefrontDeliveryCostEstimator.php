<?php

namespace App\Service\Storefront\Delivery;

use App\Entity\Store;
use App\Service\Delivery\Cost\DeliveryCostCalculator;
use App\Service\Delivery\Cost\DeliveryCostQuote;
use App\Service\Delivery\Cost\DeliveryCostRequest;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Bridges a validated storefront delivery selection and cart into the shared
 * {@see DeliveryCostCalculator}. The sending warehouse(s) come from the (deferred)
 * {@see StorefrontDeliveryOriginResolverInterface}; until that is implemented the estimate is
 * reported as unavailable so the storefront can show the cost cannot be calculated yet.
 *
 * Storefront orders are created cash-on-delivery (see StorefrontOrderCreateHandler), so the
 * estimate is computed with COD enabled.
 */
final readonly class StorefrontDeliveryCostEstimator
{
	public function __construct(
		private StorefrontDeliveryOriginResolverInterface $originResolver,
		private DeliveryCostCalculator $calculator,
		private TranslatorInterface $translator,
	) {
	}

	/**
	 * @param list<array{publicId: string, quantity: string}> $items
	 */
	public function estimate(Store $store, StorefrontDeliverySelection $selection, array $items): DeliveryCostQuote
	{
		$carrier = $selection->carrier;
		if ($carrier === null) {
			return $this->unavailable('delivery.cost.warning.no_carrier');
		}

		$packages = $this->originResolver->resolvePackages($store, $items);
		if ($packages === []) {
			return $this->unavailable('delivery.cost.warning.storefront_origin');
		}

		$request = new DeliveryCostRequest(
			store: $store,
			carrier: $carrier,
			packages: $packages,
			cityRef: $selection->cityRef,
			warehouseRef: $selection->warehouseRef,
			cityName: $selection->cityName,
			address: $selection->address,
			codEnabled: true,
			currencyCode: (string) $store->getBaseCurrency()?->getCode(),
		);

		return $this->calculator->calculate($request);
	}

	private function unavailable(string $messageKey): DeliveryCostQuote
	{
		return new DeliveryCostQuote(
			successful: false,
			totalCost: null,
			currencyCode: null,
			packages: [],
			warnings: [$this->translator->trans($messageKey)],
		);
	}
}
