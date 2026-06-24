<?php

namespace App\Form\Admin\Type;

use App\Entity\Currency;
use App\Entity\Customer;
use App\Entity\Delivery\DeliveryCarrier;
use App\Entity\Order;
use App\Entity\Store;
use App\Enum\DeliveryAddressType;
use App\Enum\DeliveryPayerType;
use App\Repository\CustomerRepository;
use App\Service\Delivery\CarrierAccountManager;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

class OrderType extends AbstractType
{
	public function __construct(private readonly CarrierAccountManager $carrierAccountManager)
	{
	}

	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		/** @var Store|null $store */
		$store = $options['store'];
		/** @var Order|null $order */
		$order = $builder->getData();

		$builder
			->add('version', HiddenType::class, [
				'mapped' => false,
				'data' => (string) ($order?->getVersion() ?? 1),
			])
			->add('customer', EntityType::class, [
				'class' => Customer::class,
				'query_builder' => fn(CustomerRepository $repository) => $store instanceof Store
					? $repository->findAvailableByStoreQB($store)->orderBy('customer.name', 'ASC')
					: $repository->createQueryBuilder('customer')->andWhere('1 = 0'),
				'choice_label' => 'fullName',
				'required' => false,
				'attr' => [
					'class' => 'd-none',
					'data-order-form-target' => 'customerSelect',
				],
			])
			->add('customerPhone', TelType::class, [
				'label' => 'Phone',
				'mapped' => false,
				'required' => true,
				'data' => $order?->getCustomer()?->getPhone(),
				'attr' => [
					'autocomplete' => 'off',
					'inputmode' => 'tel',
					'placeholder' => '+380 XX XXX XX XX',
					'pattern' => '(\\+?380|0)[\\s\\-\\(\\)]*\\d{2}[\\s\\-\\(\\)]*\\d{3}[\\s\\-\\(\\)]*\\d{2}[\\s\\-\\(\\)]*\\d{2}',
					'data-order-form-target' => 'customerPhone',
					'data-action' => 'input->order-form#customerChanged focus->order-form#customerPhoneFocused',
				],
				'constraints' => [
					new NotBlank(message: 'Enter customer phone.'),
					new Regex(pattern: '/^(?:\+?380|0)[\s\-\(\)]*\d{2}[\s\-\(\)]*\d{3}[\s\-\(\)]*\d{2}[\s\-\(\)]*\d{2}$/', message: 'Enter valid Ukrainian phone number.'),
				],
			])
			->add('customerName', TextType::class, [
				'label' => 'First name',
				'mapped' => false,
				'required' => true,
				'data' => $order?->getCustomer()?->getName(),
				'attr' => [
					'data-order-form-target' => 'customerName',
					'data-action' => 'input->order-form#customerDetailsChanged',
				],
				'constraints' => [
					new NotBlank(['message' => 'Enter customer first name.']),
				],
			])
			->add('customerLastName', TextType::class, [
				'label' => 'Last name',
				'mapped' => false,
				'required' => true,
				'data' => $order?->getCustomer()?->getLastName(),
				'attr' => [
					'data-order-form-target' => 'customerLastName',
					'data-action' => 'input->order-form#customerDetailsChanged',
				],
				'constraints' => [
					new NotBlank(message: 'Enter customer last name.'),
				],
			])
			->add('currency', EntityType::class, [
				'class' => Currency::class,
				'choice_label' => 'code',
				'required' => true,
				'attr' => ['class' => 'select2'],
			])
			->add('deliveryCarrier', EntityType::class, [
				'class' => DeliveryCarrier::class,
				'choices' => $this->enabledCarriers($store),
				'choice_label' => 'name',
				'required' => false,
				'placeholder' => 'delivery.address.none_carrier',
				'attr' => [
					'class' => 'select2',
					'data-delivery-address-target' => 'carrier',
					'data-action' => 'change->delivery-address#carrierChanged',
				],
			])
			->add('deliveryType', HiddenType::class, [
				'required' => false,
				'attr' => ['data-delivery-address-target' => 'type'],
			])
			->add('deliveryCityRef', HiddenType::class, [
				'required' => false,
				'attr' => ['data-delivery-address-target' => 'cityRef'],
			])
			->add('deliveryCityName', HiddenType::class, [
				'required' => false,
				'attr' => ['data-delivery-address-target' => 'cityName'],
			])
			->add('deliveryWarehouseRef', HiddenType::class, [
				'required' => false,
				'attr' => ['data-delivery-address-target' => 'warehouseRef'],
			])
			->add('deliveryWarehouseName', HiddenType::class, [
				'required' => false,
				'attr' => ['data-delivery-address-target' => 'warehouseName'],
			])
			->add('deliveryAddress', TextareaType::class, [
				'required' => false,
				'attr' => ['data-delivery-address-target' => 'address'],
			])
			->add('codEnabled', CheckboxType::class, [
				'required' => false,
				'label' => 'delivery.address.cod',
			])
			// Last recalculated carrier delivery cost; written by the order-form controller
			// after a successful estimate and persisted with the order.
			->add('deliveryCost', HiddenType::class, [
				'required' => false,
				'attr' => ['data-order-form-target' => 'deliveryCost'],
			])
			// COD service fee from the same recalculation; persisted separately from deliveryCost.
			->add('codFee', HiddenType::class, [
				'required' => false,
				'attr' => ['data-order-form-target' => 'codFee'],
			]);

		// Only operators with the dedicated permission may change the delivery payer.
		// Without it the field is omitted and the carrier default is shown read-only.
		if ($options['can_delivery_payer']) {
			$builder->add('deliveryPayerType', EnumType::class, [
				'class' => DeliveryPayerType::class,
				'required' => false,
				'placeholder' => 'delivery.address.payer_default',
				'choice_label' => static fn (DeliveryPayerType $type): string => $type->labelKey(),
				'label' => 'delivery.address.payer',
				// Pre-select the carrier default when the order has no explicit payer yet.
				'data' => $order?->getDeliveryPayerType() ?? $options['payer_default'],
			]);
		}

		if ($options['can_comment']) {
			$builder->add('deliveryComment', TextareaType::class, [
				'mapped' => false,
				'required' => false,
				'attr' => ['data-delivery-address-target' => 'comment'],
			]);
		}

		$builder
			->add('orderEntries', CollectionType::class, [
				'entry_type' => OrderEntryType::class,
				'entry_options' => [
					'label' => false,
					'store' => $store,
					'currency' => $order?->getCurrency(),
					'can_discount_override' => (bool) $options['can_discount_override'],
				],
				'allow_add' => true,
				'allow_delete' => true,
				'by_reference' => false,
				'label' => false,
			])
			->add('draftComments', CollectionType::class, [
				'entry_type' => OrderDraftCommentType::class,
				'allow_add' => true,
				'allow_delete' => true,
				'mapped' => false,
				'required' => false,
				'label' => false,
			]);

		// Store the delivery type enum through a plain hidden input set by JS.
		$builder->get('deliveryType')->addModelTransformer(new CallbackTransformer(
			static fn (?DeliveryAddressType $type): ?string => $type?->value,
			static fn (?string $value): ?DeliveryAddressType => $value !== null && $value !== '' ? DeliveryAddressType::tryFrom($value) : null,
		));

		$builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
			$data = $event->getData();

			if (!is_array($data)) {
				return;
			}

			$type = $data['deliveryType'] ?? null;
			if ($type === DeliveryAddressType::MANUAL->value) {
				$data['deliveryCityRef'] = null;
				$data['deliveryCityName'] = null;
			}
			if ($type === DeliveryAddressType::MANUAL->value || $type === DeliveryAddressType::COURIER->value) {
				$data['deliveryWarehouseRef'] = null;
				$data['deliveryWarehouseName'] = null;
			}

			// An empty hidden delivery cost must clear the column, not store an empty string.
			if (array_key_exists('deliveryCost', $data) && (string) $data['deliveryCost'] === '') {
				$data['deliveryCost'] = null;
			}
			if (array_key_exists('codFee', $data) && (string) $data['codFee'] === '') {
				$data['codFee'] = null;
			}

			$event->setData($data);
		});

		$builder->addEventListener(FormEvents::POST_SET_DATA, static function (FormEvent $event): void {
			$order = $event->getData();
			$form = $event->getForm();

			if ($order instanceof Order && $form->has('version')) {
				$form->get('version')->setData((string) $order->getVersion());
			}
		});
	}

	/**
	 * @return DeliveryCarrier[]
	 */
	private function enabledCarriers(?Store $store): array
	{
		return $store instanceof Store ? $this->carrierAccountManager->enabledCarriersForStore($store) : [];
	}

	public function buildView(FormView $view, FormInterface $form, array $options): void
	{
		$view->vars['can_delivery_payer'] = $options['can_delivery_payer'];
		$view->vars['payer_default'] = $options['payer_default'];
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'data_class' => Order::class,
			'store' => null,
			'can_discount_override' => false,
			'can_comment' => false,
			'can_delivery_payer' => false,
			'payer_default' => null,
		]);

		$resolver->setAllowedTypes('store', ['null', Store::class]);
		$resolver->setAllowedTypes('can_discount_override', ['bool']);
		$resolver->setAllowedTypes('can_comment', ['bool']);
		$resolver->setAllowedTypes('can_delivery_payer', ['bool']);
		$resolver->setAllowedTypes('payer_default', ['null', DeliveryPayerType::class]);
	}
}
