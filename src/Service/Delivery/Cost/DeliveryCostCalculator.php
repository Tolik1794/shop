<?php

namespace App\Service\Delivery\Cost;

use App\Service\Delivery\CarrierAccountManager;
use App\Service\Delivery\DeliveryShipmentRequestFactory;
use App\Service\Delivery\Dto\CarrierCredentials;
use App\Service\Delivery\Dto\PriceResult;
use App\Service\Delivery\Dto\SendingPointContext;
use App\Service\Delivery\Dto\ShipmentParcel;
use App\Service\Delivery\Dto\ShipmentParty;
use App\Service\Delivery\Exception\ShippingDeclarationException;
use App\Service\Delivery\SendingPointResolver;
use App\Service\Delivery\Measurement\ProductMeasurementCalculator;
use App\Service\Delivery\Provider\DeliveryPricingProviderInterface;
use App\Service\Delivery\Provider\DeliveryProviderRegistry;
use App\Service\ExternalApi\ExternalApiRequestContext;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * Shared, carrier-neutral delivery cost estimator used by both the admin order form and the
 * storefront checkout. Prices each package (one per sending warehouse) against the carrier
 * and sums the priced packages, accounting for cash on delivery per package.
 *
 * Read-only: no transactions, no persistence — mirrors the price-estimate path of
 * {@see \App\Service\Delivery\ShippingDeclarationService::estimatePrice()} but keyed off an
 * order/cart's grouped packages instead of a posted inventory document. Packages that cannot
 * be priced (missing product weight, no carrier sending point for the warehouse, carrier
 * without a pricing API, missing destination) become warnings so the caller can tell the user
 * the recalculation is impossible instead of failing the whole request.
 */
final readonly class DeliveryCostCalculator
{
	public function __construct(
		private DeliveryProviderRegistry $providerRegistry,
		private CarrierAccountManager $carrierAccountManager,
		private SendingPointResolver $sendingPointResolver,
		private DeliveryShipmentRequestFactory $requestFactory,
		private ProductMeasurementCalculator $productMeasurement,
		private TranslatorInterface $translator,
	)
	{
	}

	public function calculate(DeliveryCostRequest $request): DeliveryCostQuote
	{
		$carrier = $request->carrier;
		$store = $request->store;

		$provider = $this->providerRegistry->getOrNull($carrier->getCode() ?? '');
		if (!$provider instanceof DeliveryPricingProviderInterface) {
			return $this->unavailable('delivery.cost.warning.carrier_no_pricing');
		}

		$account = $this->carrierAccountManager->resolveForStore($store, $carrier);
		if ($account === null) {
			return $this->unavailable('delivery.cost.warning.carrier_not_enabled');
		}

		if ($request->cityRef === null || $request->cityRef === '') {
			return $this->unavailable('delivery.cost.warning.no_destination');
		}

		if ($request->packages === []) {
			return $this->unavailable('delivery.cost.warning.no_packages');
		}

		$credentials = $this->carrierAccountManager->decryptCredentials($account);
		$recipient = $this->buildRecipient($request);

		$packages = [];
		$warnings = [];
		$total = 0.0;
		$codFeeTotal = 0.0;
		$hasCodFee = false;
		$priced = 0;
		$currency = null;

		// Items without a warehouse cannot form a package and so cannot be priced.
		if ($request->unassignedProductNames !== []) {
			$warnings[] = $this->translator->trans('delivery.cost.warning.no_warehouse', [
				'%products%' => implode(', ', $request->unassignedProductNames),
			]);
		}

		foreach ($request->packages as $package) {
			$warehouseName = $package->warehouse->getName() ?? '—';

			$missing = $this->missingProductNames($package);
			if ($missing !== []) {
				$warnings[] = $this->translator->trans('delivery.cost.warning.missing_params', [
					'%warehouse%' => $warehouseName,
					'%products%' => implode(', ', $missing),
				]);
				$packages[] = new PackageQuote($warehouseName, errorMessage: $this->translator->trans('delivery.cost.package.missing_params'));
				continue;
			}

			try {
				$context = $this->sendingPointResolver->resolveForWarehouse($package->warehouse, $account, $store);
			} catch (ShippingDeclarationException $exception) {
				$warnings[] = $this->translator->trans('delivery.cost.warning.package_error', [
					'%warehouse%' => $warehouseName,
					'%message%' => $exception->getMessage(),
				]);
				$packages[] = new PackageQuote($warehouseName, errorMessage: $exception->getMessage());
				continue;
			}

			$price = $this->pricePackage($provider, $request, $package, $context, $recipient, $credentials);

			if (!$price->successful) {
				$message = $price->errorMessage ?? $this->translator->trans('delivery.cost.package.failed');
				$warnings[] = $this->translator->trans('delivery.cost.warning.package_error', [
					'%warehouse%' => $warehouseName,
					'%message%' => $message,
				]);
				$packages[] = new PackageQuote($warehouseName, errorMessage: $message);
				continue;
			}

			$total += (float) ($price->cost ?? '0');
			if ($price->codFee !== null) {
				$codFeeTotal += (float) $price->codFee;
				$hasCodFee = true;
			}
			$priced++;
			$currency ??= $price->currencyCode;
			$packages[] = new PackageQuote(
				$warehouseName,
				$price->cost,
				$price->currencyCode,
				$price->codFee,
				$price->estimatedDeliveryDate,
			);
		}

		return new DeliveryCostQuote(
			successful: $warnings === [] && $priced === count($request->packages),
			totalCost: $priced > 0 ? number_format($total, 2, '.', '') : null,
			currencyCode: $currency,
			codFee: $hasCodFee ? number_format($codFeeTotal, 2, '.', '') : null,
			packages: $packages,
			warnings: $warnings,
		);
	}

	private function pricePackage(
		DeliveryPricingProviderInterface $provider,
		DeliveryCostRequest $request,
		DeliveryCostPackage $package,
		SendingPointContext $context,
		ShipmentParty $recipient,
		CarrierCredentials $credentials,
	): PriceResult
	{
		$settings = $context->settings;

		if ($request->payerType !== null) {
			$settings['payerType'] = $request->payerType->value;
		}

		$packageTotal = $this->packageTotal($package);

		// COD is collected per parcel set, so each per-warehouse package carries its own amount.
		if ($request->codEnabled) {
			$settings['codAmount'] = $packageTotal;
		}

		$parcels = [];
		foreach ($package->lines as $line) {
			$unitWeight = $this->productMeasurement->weightKg($line->product);

			$parcels[] = new ShipmentParcel(
				description: $line->product->getName() ?? 'Item',
				quantity: $line->quantity,
				weight: $unitWeight !== null
					? number_format((float) $unitWeight * (float) $line->quantity, 3, '.', '')
					: null,
				declaredValue: $line->lineTotal,
			);
		}

		$shipmentRequest = $this->requestFactory->buildRequest(
			store: $request->store,
			recipient: $recipient,
			settings: $settings,
			parcels: $parcels,
			declaredValue: $packageTotal,
			currencyCode: $request->currencyCode,
			reference: $request->reference,
		);

		$apiContext = new ExternalApiRequestContext(
			store: $request->store,
			relatedEntityType: 'order',
			relatedEntityLabel: 'Delivery cost estimate',
			metadata: [
				'carrier_id' => $request->carrier->getId(),
				'warehouse_id' => $package->warehouse->getId(),
				'reference' => $request->reference,
			],
		);

		try {
			return $provider->getPrice($shipmentRequest, $credentials, $apiContext);
		} catch (Throwable $exception) {
			return PriceResult::failure($exception->getMessage());
		}
	}

	private function buildRecipient(DeliveryCostRequest $request): ShipmentParty
	{
		$attributes = array_filter([
			'cityRef' => $request->cityRef,
			'warehouseRef' => $request->warehouseRef,
		], static fn (?string $value): bool => $value !== null && $value !== '');

		return new ShipmentParty(
			name: $request->recipientName,
			phone: $request->recipientPhone,
			email: $request->recipientEmail,
			city: $request->cityName,
			address: $request->address,
			attributes: $attributes,
		);
	}

	/**
	 * @return list<string> names of products in the package that lack the weight needed to price it
	 */
	private function missingProductNames(DeliveryCostPackage $package): array
	{
		$names = [];

		foreach ($package->lines as $line) {
			if ($this->productMeasurement->weightKg($line->product) === null) {
				$name = (string) $line->product->getName();
				if (!in_array($name, $names, true)) {
					$names[] = $name;
				}
			}
		}

		return $names;
	}

	private function packageTotal(DeliveryCostPackage $package): string
	{
		$total = 0.0;

		foreach ($package->lines as $line) {
			$total += (float) ($line->lineTotal ?? '0');
		}

		return number_format($total, 2, '.', '');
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
