<?php

namespace App\Form\Admin\Type;

use App\Entity\Delivery\CarrierShipmentDefaults;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Account-scoped shipment defaults form. Values are carrier vocabularies (e.g. Nova
 * Poshta ServiceType/PayerType strings) interpreted only by the driver and never by the core.
 */
class CarrierShipmentDefaultsType extends AbstractType
{
	private const array SERVICE_TYPES = [
		'delivery.defaults.option.service_type.warehouse_warehouse' => 'WarehouseWarehouse',
		'delivery.defaults.option.service_type.warehouse_doors' => 'WarehouseDoors',
		'delivery.defaults.option.service_type.doors_warehouse' => 'DoorsWarehouse',
		'delivery.defaults.option.service_type.doors_doors' => 'DoorsDoors',
	];

	private const array PAYER_TYPES = [
		'delivery.defaults.option.payer_type.recipient' => 'Recipient',
		'delivery.defaults.option.payer_type.sender' => 'Sender',
		'delivery.defaults.option.payer_type.third_person' => 'ThirdPerson',
	];

	private const array PAYMENT_METHODS = [
		'delivery.defaults.option.payment_method.cash' => 'Cash',
		'delivery.defaults.option.payment_method.non_cash' => 'NonCash',
	];

	private const array CARGO_TYPES = [
		'delivery.defaults.option.cargo_type.cargo' => 'Cargo',
		'delivery.defaults.option.cargo_type.documents' => 'Documents',
		'delivery.defaults.option.cargo_type.tires_wheels' => 'TiresWheels',
		'delivery.defaults.option.cargo_type.pallet' => 'Pallet',
	];

	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('serviceType', ChoiceType::class, [
				'required' => false,
				'placeholder' => 'delivery.defaults.option.use_provider_default',
				'choices' => self::SERVICE_TYPES,
				'label' => 'delivery.field.np_service_type',
				'help' => 'delivery.field.np_service_type_help',
			])
			->add('payerType', ChoiceType::class, [
				'required' => false,
				'placeholder' => 'delivery.defaults.option.use_provider_default',
				'choices' => self::PAYER_TYPES,
				'label' => 'delivery.field.np_payer_type',
			])
			->add('paymentMethod', ChoiceType::class, [
				'required' => false,
				'placeholder' => 'delivery.defaults.option.use_provider_default',
				'choices' => self::PAYMENT_METHODS,
				'label' => 'delivery.field.np_payment_method',
			])
			->add('cargoType', ChoiceType::class, [
				'required' => false,
				'placeholder' => 'delivery.defaults.option.use_provider_default',
				'choices' => self::CARGO_TYPES,
				'label' => 'delivery.field.np_cargo_type',
			])
			->add('weight', TextType::class, [
				'required' => false,
				'label' => 'delivery.field.np_default_weight',
			])
			->add('seats', IntegerType::class, [
				'required' => false,
				'label' => 'delivery.field.np_default_seats',
			])
			->add('description', TextType::class, [
				'required' => false,
				'label' => 'delivery.field.np_default_description',
			]);
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'data_class' => CarrierShipmentDefaults::class,
		]);
	}
}
