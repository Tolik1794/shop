<?php

namespace App\Form\Admin\Type;

use App\Entity\Currency;
use App\Entity\OrderEntry;
use App\Entity\OrderEntryFulfillmentSource;
use App\Entity\Product;
use App\Entity\ProductDiscountRule;
use App\Entity\Store;
use App\Entity\Warehouse;
use App\Entity\WarehouseStockBatch;
use App\Enum\OrderDiscountModeEnum;
use App\Repository\ProductRepository;
use App\Repository\WarehouseStockBatchRepository;
use App\Repository\WarehouseRepository;
use App\Service\Discount\ProductDiscountResolver;
use App\Service\Quantity\QuantityFormatter;
use App\Validator\Constraints\OrderEntryForStore;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\GreaterThan;
use Symfony\Component\Validator\Constraints\GreaterThanOrEqual;
use Symfony\Component\Validator\Constraints\LessThanOrEqual;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Contracts\Translation\TranslatorInterface;

class OrderEntryType extends AbstractType
{
	public function __construct(
		private readonly ProductRepository $productRepository,
		private readonly WarehouseStockBatchRepository $warehouseStockBatchRepository,
		private readonly WarehouseRepository $warehouseRepository,
		private readonly QuantityFormatter $quantityFormatter,
		private readonly ProductDiscountResolver $productDiscountResolver,
		private readonly TranslatorInterface $translator,
	)
	{
	}

	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$currencyCode = $options['currency'] instanceof Currency ? $options['currency']->getCode() : '';

		$builder
			->add('fulfillmentSource', ChoiceType::class, [
				'choices' => [
					'admin.order.source.stock' => OrderEntryFulfillmentSource::STOCK,
					'admin.order.source.production' => OrderEntryFulfillmentSource::PRODUCTION,
					'admin.order.source.service' => OrderEntryFulfillmentSource::SERVICE,
				],
				'choice_value' => static fn (?OrderEntryFulfillmentSource $choice): string => $choice?->value ?? '',
				'required' => true,
				'attr' => [
					'data-order-entry-target' => 'source',
					'data-action' => 'change->order-entry#sourceChanged',
				],
			])
			->add('unitPrice', NumberType::class, [
				'required' => false,
				'empty_data' => '0.0000',
				'html5' => true,
				'scale' => 4,
				'help' => $currencyCode,
				'help_attr' => [
					'data-order-currency-label' => '',
				],
				'attr' => [
					'min' => 0,
					'step' => '0.0001',
				],
				'constraints' => [
					new GreaterThanOrEqual([
						'value' => 0,
						'message' => 'Unit price cannot be negative.',
					]),
				],
			])
			;

		$builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event) use ($options): void {
			/** @var OrderEntry|null $orderEntry */
			$orderEntry = $event->getData();
			$product = $orderEntry?->getProduct();

			$this->addWarehouseStockBatchField($event->getForm(), $orderEntry);
			$this->addWarehouseField($event->getForm(), $options['store'], $product);
			$this->addProductField($event->getForm(), $product);
			$this->addQuantityField($event->getForm(), $product, $orderEntry);
			$this->addDiscountFields($event->getForm(), $product, $orderEntry, $options['store']);
		});

		$builder->addEventListener(FormEvents::PRE_SUBMIT, function (FormEvent $event) use ($options): void {
			$data = $event->getData();
			/** @var OrderEntry|null $orderEntry */
			$orderEntry = $event->getForm()->getData();

			if (!is_array($data) || !$options['store'] instanceof Store) {
				return;
			}

			if ($orderEntry?->getId() !== null) {
				$data['fulfillmentSource'] = $orderEntry->getFulfillmentSource()->value;
				if (
					$orderEntry->getFulfillmentSource() !== OrderEntryFulfillmentSource::PRODUCTION
					&& $orderEntry->getWarehouse() instanceof Warehouse
				) {
					$data['warehouse'] = $orderEntry->getWarehouse()?->getId();
				} elseif (
					$orderEntry->getFulfillmentSource() === OrderEntryFulfillmentSource::STOCK
					&& $orderEntry->getWarehouse() === null
					&& !empty($data['warehouse'])
				) {
					$data['warehouseStockBatchId'] = null;
				}
				$event->setData($data);
			} elseif (empty($data['fulfillmentSource'])) {
				$data['fulfillmentSource'] = empty($data['warehouse'])
					? OrderEntryFulfillmentSource::PRODUCTION->value
					: OrderEntryFulfillmentSource::STOCK->value;
				$event->setData($data);
			}

			if (empty($data['product']) && $orderEntry?->getProduct() instanceof Product) {
				$data['product'] = $orderEntry->getProduct()->getId();
				$event->setData($data);
			}

			if (empty($data['product'])) {
				return;
			}

			$product = $this->productRepository->findOneBy([
				'id' => $data['product'],
				'store' => $options['store'],
			]);

			if ($product instanceof Product) {
				if ($product->getProductKind() === \App\Enum\ProductKindEnum::SERVICE) {
					$data['fulfillmentSource'] = OrderEntryFulfillmentSource::SERVICE->value;
					$event->setData($data);
				}
				$this->addWarehouseField($event->getForm(), $options['store'], $product);
				$this->addProductField($event->getForm(), $product);
				$this->addQuantityField($event->getForm(), $product, $orderEntry);
				$this->addDiscountFields($event->getForm(), $product, $orderEntry, $options['store']);
			}
		});

		$builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event): void {
			/** @var OrderEntry|null $orderEntry */
			$orderEntry = $event->getData();
			$form = $event->getForm();

			if (!$orderEntry instanceof OrderEntry || !$form->has('quantity')) {
				return;
			}

			$orderEntry->setQuantity($this->quantityFormatter->formatForStorage($form->get('quantity')->getData()));

			$batchId = $form->has('warehouseStockBatchId') ? $form->get('warehouseStockBatchId')->getData() : null;
			$batch = $batchId ? $this->warehouseStockBatchRepository->find($batchId) : null;
			$orderEntry->setWarehouseStockBatch($batch instanceof WarehouseStockBatch ? $batch : null);
		});
	}

	private function addWarehouseField(FormBuilderInterface|FormInterface $form, ?Store $store, ?Product $product): void
	{
		$warehouses = $store instanceof Store
			? $this->warehouseRepository->findAvailableByStoreQB($store)->getQuery()->getResult()
			: [];
		$availableByWarehouse = [];

		if ($product instanceof Product && $store instanceof Store) {
			foreach ($product->getWarehouseStocks() as $warehouseStock) {
				$warehouse = $warehouseStock->getWarehouse();
				if (!$warehouse instanceof Warehouse || $warehouse->getStore()?->getId() !== $store->getId()) {
					continue;
				}

				$availableByWarehouse[(int) $warehouse->getId()] = max(
					0.0,
					(float) $warehouseStock->getQuantityOnHand() - (float) $warehouseStock->getReservedQuantity(),
				);
			}
		}

		usort($warehouses, static function (Warehouse $left, Warehouse $right) use ($availableByWarehouse): int {
			$availableComparison = ($availableByWarehouse[(int) $right->getId()] ?? 0.0)
				<=> ($availableByWarehouse[(int) $left->getId()] ?? 0.0);

			return $availableComparison !== 0
				? $availableComparison
				: strnatcasecmp((string) $left->getName(), (string) $right->getName());
		});

		$recommendedId = $warehouses !== [] && $product instanceof Product ? $warehouses[0]->getId() : null;
		$precision = $this->quantityFormatter->precisionForProduct($product);
		$unit = $product?->getUnit()?->getCode() ?? '';
		$availabilityLabel = $this->translator->trans('admin.order.fields.availability');
		$recommendedLabel = $this->translator->trans('admin.order.warehouse.recommended');

		$form->add('warehouse', EntityType::class, [
			'class' => Warehouse::class,
			'choices' => $warehouses,
			'choice_label' => static function (Warehouse $warehouse) use (
				$availableByWarehouse,
				$precision,
				$unit,
				$availabilityLabel,
				$recommendedLabel,
				$recommendedId,
			): string {
				$available = number_format($availableByWarehouse[(int) $warehouse->getId()] ?? 0.0, $precision, '.', '');

				return sprintf(
					'%s · %s: %s%s%s',
					$warehouse->getName(),
					$availabilityLabel,
					$available,
					$unit !== '' ? ' ' . $unit : '',
					$warehouse->getId() === $recommendedId ? ' · ' . $recommendedLabel : '',
				);
			},
			'choice_attr' => static fn (Warehouse $warehouse): array => [
				'data-available' => number_format($availableByWarehouse[(int) $warehouse->getId()] ?? 0.0, 4, '.', ''),
				'data-warehouse-name' => (string) $warehouse->getName(),
				'data-recommended' => $warehouse->getId() === $recommendedId ? '1' : '0',
			],
			'placeholder' => 'Select warehouse',
			'required' => false,
			'attr' => [
				'class' => 'select2',
				'data-order-entry-target' => 'warehouse',
			],
		]);
	}

	private function addWarehouseStockBatchField(FormBuilderInterface|FormInterface $form, ?OrderEntry $orderEntry = null): void
	{
		$form->add('warehouseStockBatchId', HiddenType::class, [
			'mapped' => false,
			'required' => false,
			'data' => $orderEntry?->getWarehouseStockBatch()?->getId(),
			'attr' => [
				'data-order-entry-target' => 'warehouseStockBatch',
			],
		]);
	}

	private function addQuantityField(FormBuilderInterface|FormInterface $form, ?Product $product = null, ?OrderEntry $orderEntry = null): void
	{
		$precision = $this->quantityFormatter->precisionForProduct($product);
		$isIntegerQuantity = $precision === 0;
		$step = $this->quantityFormatter->stepForPrecision($precision);

		$options = [
			'mapped' => false,
			'data' => $this->quantityFormatter->formatForForm($orderEntry?->getQuantity(), $product),
			'help' => $product?->getUnit()?->getCode() ?? ' ',
			'help_attr' => [
				'data-order-entry-target' => 'unitLabel',
			],
			'constraints' => [
				new GreaterThan([
					'value' => 0,
					'message' => 'Quantity must be greater than zero.',
				]),
			],
			'attr' => [
				'min' => $step,
				'step' => $step,
			],
		];

		if ($isIntegerQuantity) {
			$options['invalid_message'] = 'Quantity must be an integer.';
		} else {
			$options['html5'] = true;
			$options['scale'] = $precision;
		}

		$form->add('quantity', $isIntegerQuantity ? IntegerType::class : NumberType::class, $options);
	}

	private function addProductField(FormBuilderInterface|FormInterface $form, ?Product $selectedProduct = null): void
	{
		$form->add('product', EntityType::class, [
			'class' => Product::class,
			'choices' => $selectedProduct ? [$selectedProduct] : [],
			'choice_label' => fn(Product $product) => sprintf('%s (%s)', $product->getName(), $product->getCode()),
			'choice_attr' => fn(Product $product) => [
				'data-code' => $product->getCode(),
				'data-price' => $product->getBaseSalePrice(),
			],
			'placeholder' => 'Select product',
			'required' => false,
			'constraints' => [
				new NotBlank(['message' => 'Select product.']),
			],
			'attr' => [
				'class' => 'order-entry-product',
			],
		]);
	}

	private function addDiscountFields(FormBuilderInterface|FormInterface $form, ?Product $product = null, ?OrderEntry $orderEntry = null, ?Store $store = null): void
	{
		$rules = $this->discountRuleChoices($product, $orderEntry, $store);

		$form
			->add('discountMode', ChoiceType::class, [
				'choices' => [
					'No discount' => OrderDiscountModeEnum::NONE,
					'Allowed discount' => OrderDiscountModeEnum::RULE,
					'Manual override' => OrderDiscountModeEnum::MANUAL_OVERRIDE,
				],
				'choice_value' => static fn (?OrderDiscountModeEnum $choice): string => $choice?->value ?? '',
				'required' => false,
				'placeholder' => false,
			])
			->add('discountRule', EntityType::class, [
				'class' => ProductDiscountRule::class,
				'choices' => $rules,
				'choice_label' => static fn (ProductDiscountRule $rule): string => self::discountRuleLabel($rule),
				'choice_attr' => static fn (ProductDiscountRule $rule): array => [
					'data-percent' => $rule->getPercent(),
					'data-name' => $rule->getName(),
				],
				'placeholder' => 'No discount',
				'required' => false,
			])
			->add('discountPercent', NumberType::class, [
				'required' => false,
				'html5' => true,
				'scale' => 4,
				'attr' => [
					'min' => 0,
					'max' => 100,
					'step' => '0.0001',
				],
				'constraints' => [
					new GreaterThanOrEqual([
						'value' => 0,
						'message' => 'Discount cannot be negative.',
					]),
					new LessThanOrEqual([
						'value' => 100,
						'message' => 'Discount percent cannot exceed 100.',
					]),
				],
			]);
	}

	/**
	 * Trims trailing zeros from a stored percent for display ("10.0000" -> "10", "10.5000" -> "10.5").
	 */
	private static function formatPercent(?string $percent): string
	{
		$percent = (string) ($percent ?? '');

		if ($percent === '') {
			return '0';
		}

		return str_contains($percent, '.') ? rtrim(rtrim($percent, '0'), '.') : $percent;
	}

	/**
	 * Builds a compact rule label, avoiding "10 % (10%)" when the name already shows the percent.
	 */
	private static function discountRuleLabel(ProductDiscountRule $rule): string
	{
		$percent = self::formatPercent($rule->getPercent());
		$name = (string) $rule->getName();

		if (str_contains($name, $percent . '%') || str_contains($name, $percent . ' %')) {
			return $name;
		}

		return sprintf('%s (%s%%)', $name, $percent);
	}

	/**
	 * @return ProductDiscountRule[]
	 */
	private function discountRuleChoices(?Product $product, ?OrderEntry $orderEntry, ?Store $store = null): array
	{
		$store ??= $orderEntry?->getOrder()?->getStore();
		$rules = $product instanceof Product && $store instanceof Store
			? $this->productDiscountResolver->allowedRules($product, $store)
			: [];
		$currentRule = $orderEntry?->getDiscountRule();

		if ($currentRule instanceof ProductDiscountRule && !in_array($currentRule, $rules, true)) {
			array_unshift($rules, $currentRule);
		}

		return $rules;
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'data_class' => OrderEntry::class,
			'store' => null,
			'currency' => null,
			'can_discount_override' => false,
			'constraints' => static fn(Options $options): array => $options['store'] instanceof Store
				? [new OrderEntryForStore($options['store'])]
				: [],
		]);

		$resolver->setAllowedTypes('store', ['null', Store::class]);
		$resolver->setAllowedTypes('currency', ['null', Currency::class]);
		$resolver->setAllowedTypes('can_discount_override', ['bool']);
	}
}
