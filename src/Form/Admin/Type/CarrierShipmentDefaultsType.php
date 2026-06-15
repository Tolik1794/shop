<?php

namespace App\Form\Admin\Type;

use App\Entity\Delivery\CarrierShipmentDefaults;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Account-scoped shipment defaults form. Values are opaque carrier vocabularies (e.g. Nova
 * Poshta ServiceType/PayerType strings) interpreted only by the driver, so they stay free
 * text here and never reach the core.
 */
class CarrierShipmentDefaultsType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('serviceType', TextType::class, [
				'required' => false,
				'label' => 'delivery.field.np_service_type',
				'help' => 'delivery.field.np_service_type_help',
			])
			->add('payerType', TextType::class, [
				'required' => false,
				'label' => 'delivery.field.np_payer_type',
			])
			->add('paymentMethod', TextType::class, [
				'required' => false,
				'label' => 'delivery.field.np_payment_method',
			])
			->add('cargoType', TextType::class, [
				'required' => false,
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
