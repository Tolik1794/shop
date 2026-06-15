<?php

namespace App\Form\Admin\Type;

use App\Entity\Delivery\CarrierServiceMapping;
use App\Enum\DeliveryAddressType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Maps an internal delivery method ({@see DeliveryAddressType}) to a carrier service code,
 * with an optional markup. The carrier service code is opaque (interpreted by the driver).
 */
class CarrierServiceMappingType extends AbstractType
{
	public function buildForm(FormBuilderInterface $builder, array $options): void
	{
		$builder
			->add('internalMethod', EnumType::class, [
				'class' => DeliveryAddressType::class,
				'choice_label' => static fn (DeliveryAddressType $type): string => 'delivery.address.type_' . $type->value,
				'label' => 'delivery.service_mapping.field.internal_method',
			])
			->add('carrierServiceCode', TextType::class, [
				'label' => 'delivery.service_mapping.field.carrier_service_code',
				'help' => 'delivery.field.np_service_type_help',
			])
			->add('markupPercent', TextType::class, [
				'required' => false,
				'label' => 'delivery.service_mapping.field.markup_percent',
			]);
	}

	public function configureOptions(OptionsResolver $resolver): void
	{
		$resolver->setDefaults([
			'data_class' => CarrierServiceMapping::class,
		]);
	}
}
